<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Api;

use Carbon\Carbon;
use ErnestDefoe\Rosette\Access\Gate;
use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\ContestWriter;
use ErnestDefoe\Rosette\Covers;
use ErnestDefoe\Rosette\Enum\EntryType;
use ErnestDefoe\Rosette\Enum\Phase;
use ErnestDefoe\Rosette\Integrity;
use ErnestDefoe\Rosette\Picker;
use ErnestDefoe\Rosette\Results;
use ErnestDefoe\Rosette\Rewards;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Sort\SortColumn;
use Flarum\Discussion\Discussion;
use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Queue\Queue;
use ErnestDefoe\Rosette\Job\CatchUp;
use Illuminate\Database\Eloquent\Builder;
use Laminas\Diactoros\Response\JsonResponse;
use Tobyz\JsonApiServer\Context as BaseContext;

/**
 * The `rosette-contests` JSON:API type.
 *
 * GET  /api/rosette-contests                 GET    /api/rosette-contests/{id}
 * POST /api/rosette-contests                 PATCH  /api/rosette-contests/{id}   DELETE /api/rosette-contests/{id}
 * GET  /api/rosette-contests/{id}/next       the entry to rate next: {"entryId": 12|null}
 * GET  /api/rosette-contests/{id}/integrity  staff: ratings and votes worth a second look
 *
 * Opening a contest queues any step that is due (judging alerts, results, final results) when the scheduler hasn't run it.
 *
 * @extends AbstractDatabaseResource<Contest>
 */
class ContestResource extends AbstractDatabaseResource
{
    use ContestFields;

    /** Built on every API request: these construct without touching the database. */
    public function __construct(
        private readonly Gate $gate,
        private readonly ContestWriter $writer,
        private readonly Results $results,
        private readonly Queue $queue,
        private readonly Repository $cache,
        private readonly Picker $picker,
        private readonly Integrity $integrity,
        private readonly ContestViewer $viewer,
        private readonly ContestCount $count,
        private readonly TranslatorInterface $translator,
        private readonly Covers $covers,
        private readonly Rewards $rewards,
    ) {
    }

    public function type(): string
    {
        return 'rosette-contests';
    }

    public function model(): string
    {
        return Contest::class;
    }

    /** @param Builder<Contest> $query */
    public function scope(Builder $query, BaseContext $context): void
    {
        $query->whereVisibleTo($context->getActor())->with('criteria');
    }

    /** @param BaseContext $context */
    public function find(string $id, BaseContext $context): ?object
    {
        $contest = $context instanceof Context ? parent::find($id, $context) : null;
        // The scheduler is behind: queue the step (once a minute at most, however many people open the page).
        if ($contest instanceof Contest && $this->results->due($contest) && $this->cache->add("ernestdefoe-rosette.catch-up.$contest->id", 1, 60)) {
            $this->queue->push(new CatchUp($contest->id));
            // On a sync queue the step has run already: show it.
            $contest->refresh();
        }

        return $contest;
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()
                ->defaultInclude(['discussion'])
                ->defaultSort('-createdAt')
                ->paginate(20, 50),
            Endpoint\Show::make()
                ->defaultInclude(['discussion', 'user', 'criteria', 'judges']),
            Endpoint\Create::make()
                ->authenticated()
                ->can('rosette.run')
                ->defaultInclude(['discussion', 'criteria']),
            Endpoint\Update::make()
                ->authenticated()
                ->can('edit')
                ->defaultInclude(['criteria', 'judges']),
            Endpoint\Delete::make()
                ->authenticated()
                ->can('edit'),
            Endpoint\Endpoint::make('next')
                ->route('GET', '/{id}/next')
                ->authenticated()
                ->action(fn (Context $context): ?int => $context->model instanceof Contest ? $this->picker->next($context->getActor(), $context->model) : null)
                ->response(fn (Context $context, ?int $id) => new JsonResponse(['entryId' => $id])),
            Endpoint\Endpoint::make('integrity')
                ->route('GET', '/{id}/integrity')
                ->authenticated()
                ->can('edit')
                ->action(fn (Context $context): array => $context->model instanceof Contest ? $this->integrity->review($context->model) : [])
                ->response(fn (Context $context, array $flagged) => new JsonResponse(['entries' => $flagged])),
        ];
    }

    /** @return list<SortColumn> */
    public function sorts(): array
    {
        return [SortColumn::make('createdAt')];
    }

    /** @return list<\Tobyz\JsonApiServer\Schema\Field\Field> */
    public function fields(): array
    {
        return [
            ...$this->scheduleFields(),
            ...$this->entryFields(),
            ...$this->scoringFields(),
            ...$this->fairPlayFields(),
            ...$this->prizeFields(),
            ...$this->stateFields(),
            ...$this->viewerFields(),
            ...$this->relationships(),
        ];
    }

    /**
     * Who may write the contest's settings.
     *
     * @return \Closure(Contest, Context): bool
     */
    private function editable(): \Closure
    {
        return fn (Contest $contest, Context $context): bool => $context->creating() || $this->gate->canEdit($context->getActor(), $contest);
    }

    /** @param Contest $model */
    public function creating(object $model, BaseContext $context): ?object
    {
        /** @var Context $context */
        $discussion = $model->discussion;
        $actor = $context->getActor();
        if (! $discussion instanceof Discussion || ((int) $discussion->user_id !== $actor->id && ! $actor->hasPermission('rosette.manage'))
            || Contest::query()->where('discussion_id', $discussion->id)->exists()) {
            throw new ValidationException(['discussion' => $this->translator->trans('ernestdefoe-rosette.api.invalid.discussion_taken')]);
        }
        $this->writer->fillDefaults($model, $actor);

        return $model;
    }

    /** @param Contest $model */
    public function saving(object $model, BaseContext $context): ?object
    {
        /** @var Context $context */
        $this->writer->validate($model, $context->getActor());

        return $model;
    }

    /** @param Contest $model */
    public function saved(object $model, BaseContext $context): ?object
    {
        $this->writer->saveLists($model);
        $this->count->refresh();
        // A manager may change scoring while results are under review: they're worked out again (queued).
        $this->results->redecide($model);

        return $model;
    }

    /** @param Contest $model */
    public function deleting(object $model, BaseContext $context): void
    {
        $this->covers->forgetContest($model->id);
    }

    /** @param Contest $model */
    public function deleted(object $model, BaseContext $context): void
    {
        $this->count->refresh();
    }

    /** @return list<string> */
    private static function types(): array
    {
        return array_column(EntryType::cases(), 'value');
    }

    private static function phaseAtLeast(Contest $contest, Phase $phase): bool
    {
        $order = array_column(Phase::cases(), 'value');

        return array_search($contest->phase()->value, $order, true) >= array_search($phase->value, $order, true);
    }

    private static function iso(?Carbon $at): ?string
    {
        return $at?->toIso8601String();
    }
}
