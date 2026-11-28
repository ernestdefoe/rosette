<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Api;

use ErnestDefoe\Rosette\Access\Gate;
use ErnestDefoe\Rosette\Ballot;
use ErnestDefoe\Rosette\Covers;
use ErnestDefoe\Rosette\Entry;
use ErnestDefoe\Rosette\EntryWriter;
use ErnestDefoe\Rosette\Event\EntryApproved;
use ErnestDefoe\Rosette\Event\EntryDisqualified;
use ErnestDefoe\Rosette\Event\EntrySubmitted;
use ErnestDefoe\Rosette\ContestWriter;
use ErnestDefoe\Rosette\Ids;
use ErnestDefoe\Rosette\MemberLock;
use ErnestDefoe\Rosette\Network;
use ErnestDefoe\Rosette\Results;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Sort\SortColumn;
use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Tobyz\JsonApiServer\Context as BaseContext;

/**
 * The `rosette-entries` JSON:API type. Lists go through Search\EntrySearcher
 * (filter[contest], filter[user], filter[order]=shuffle|results).
 *
 * POST   /api/rosette-entries/{id}/open     the viewer opened it (a contest can require it before rating)
 * POST   /api/rosette-entries/{id}/rating   {"values": {"<criterion id>": 4, …}, "note": "…"}   DELETE takes it back
 * POST   /api/rosette-entries/{id}/vote     DELETE takes it back
 * POST   /api/rosette-entries/{id}/cover    multipart `cover`: the entry's picture (its owner while entries are open, or the organiser)
 * POST   /api/rosette-entries/{id}/void     staff: {"userId": 7, "restore": false, "reason": "…"}
 *
 * @extends AbstractDatabaseResource<Entry>
 */
class EntryResource extends AbstractDatabaseResource
{
    use EntryFields;

    /** Built on every API request: these construct without touching the database. */
    public function __construct(
        private readonly Gate $gate,
        private readonly EntryWriter $writer,
        private readonly Ballot $ballot,
        private readonly Covers $covers,
        private readonly Network $network,
        private readonly Results $results,
        private readonly EntryCards $cards,
        private readonly Dispatcher $bus,
        private readonly TranslatorInterface $translator,
        private readonly MemberLock $lock,
        private readonly ContestWriter $contests,
    ) {
    }

    public function type(): string
    {
        return 'rosette-entries';
    }

    public function model(): string
    {
        return Entry::class;
    }

    /** @param Builder<Entry> $query */
    public function scope(Builder $query, BaseContext $context): void
    {
        $query->whereVisibleTo($context->getActor())->select('rosette_entries.*');
        Entry::withViewer($query, $context->getActor());
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()->defaultSort('-createdAt')->paginate(24, 100),
            Endpoint\Show::make()->eagerLoad(['discussion']),
            Endpoint\Create::make()->authenticated()->can('rosette.enter'),
            Endpoint\Update::make()->authenticated()->can('update'),
            Endpoint\Delete::make()->authenticated()->can('delete'),
            $this->action('open', 'POST', '/open', fn (Context $c, Entry $e) => $this->ballot->open($c->getActor(), $e)),
            $this->action('rate', 'POST', '/rating', fn (Context $c, Entry $e) => $this->ballot->rate(
                $c->getActor(), $e, (array) ($c->body()['values'] ?? []), is_string($c->body()['note'] ?? null) ? $c->body()['note'] : null, $this->ip($c)
            )),
            $this->action('unrate', 'DELETE', '/rating', fn (Context $c, Entry $e) => $this->ballot->unrate($c->getActor(), $e)),
            $this->action('vote', 'POST', '/vote', fn (Context $c, Entry $e) => $this->ballot->vote($c->getActor(), $e, $this->ip($c))),
            $this->action('unvote', 'DELETE', '/vote', fn (Context $c, Entry $e) => $this->ballot->unvote($c->getActor(), $e)),
            $this->action('cover', 'POST', '/cover', fn (Context $c, Entry $e) => $this->setCover($c, $e))->can('update'),
            $this->action('void', 'POST', '/void', fn (Context $c, Entry $e) => $this->ballot->void(
                $c->getActor(), $e, Ids::one($c->body()['userId'] ?? 0), (bool) ($c->body()['restore'] ?? false), is_string($c->body()['reason'] ?? null) ? $c->body()['reason'] : null
            ))->can('moderate'),
        ];
    }

    /** @return list<SortColumn> */
    public function sorts(): array
    {
        return [SortColumn::make('createdAt'), SortColumn::make('placement')];
    }

    /** @return list<\Tobyz\JsonApiServer\Schema\Field\Field> */
    public function fields(): array
    {
        return [...$this->inputs(), ...$this->moderation(), ...$this->resultFields(), ...$this->forViewer(), ...$this->relationships()];
    }

    /** @param Entry $model */
    public function creating(object $model, BaseContext $context): ?object
    {
        /** @var Context $context */
        $this->writer->prepare($model, $context->getActor(), $this->ip($context));

        return $model;
    }

    /** @param Entry $model */
    public function updating(object $model, BaseContext $context): ?object
    {
        /** @var Context $context */
        if ($model->isDirty(['title', 'description', 'url', 'source_url', 'type', 'discussion_id', 'upload_id', 'build_id'])) {
            $this->writer->edit($model, $context->getActor());
        }

        return $model;
    }

    /** @param Entry $model */
    public function saved(object $model, BaseContext $context): ?object
    {
        /** @var Context $context */
        $actor = $context->getActor();
        $live = $model->wasChanged(['approved_at', 'disqualified_at']);
        if ($model->wasRecentlyCreated) {
            $this->bus->dispatch(new EntrySubmitted($model, $actor));
        } elseif ($live && $model->disqualified_at !== null) {
            $this->contests->audit($model->contest, $actor, 'disqualified', $model->id, $model->user_id, $model->disqualify_reason);
            $this->bus->dispatch(new EntryDisqualified($model, $actor));
        } elseif ($live && $model->isLive()) {
            $this->contests->audit($model->contest, $actor, 'approved', $model->id, $model->user_id);
            $this->bus->dispatch(new EntryApproved($model, $actor));
        }
        if ($model->wasRecentlyCreated || $live) {
            $this->writer->recount($model->contest);
            $this->results->redecide($model->contest);
        }

        return $model;
    }

    /** @param Entry $model */
    public function deleted(object $model, BaseContext $context): void
    {
        $this->covers->forget($model->cover);
        $this->writer->recount($model->contest);
    }

    /**
     * Two racing entries for the same last slot: the database refused the second.
     *
     * @param object $model
     * @param BaseContext $context
     */
    public function create(object $model, BaseContext $context): object
    {
        if (! $model instanceof Entry || ! $context instanceof Context) {
            return $model;
        }
        try {
            // Under the member's lock, like accepting an invitation: both count toward entries per member.
            return $this->lock->run('team', $context->getActor()->id, fn (): object => parent::create($model, $context));
        } catch (UniqueConstraintViolationException) {
            throw new ValidationException(['contest' => $this->translator->trans('ernestdefoe-rosette.api.refused.limit')]);
        }
    }

    /** @param \Closure(Context, Entry): mixed $run */
    private function action(string $name, string $method, string $path, \Closure $run): Endpoint\Endpoint
    {
        return Endpoint\Endpoint::make($name)
            ->route($method, '/{id}'.$path)
            ->authenticated()
            ->action(function (Context $context) use ($run): ?Entry {
                $entry = $context->model;
                if (! $entry instanceof Entry) {
                    return null;
                }
                $run($context, $entry);

                return $this->fresh($entry, $context);
            });
    }

    private function setCover(Context $context, Entry $entry): void
    {
        // The team changes its picture only while entries are open, like the rest of the entry.
        if (! $this->writer->canModerate($context->getActor(), $entry)) {
            $this->writer->edit($entry, $context->getActor());
        }
        $old = $entry->cover;
        $entry->cover = $this->covers->store($context->request->getUploadedFiles()['cover'] ?? null);
        $entry->save();
        if ($old !== $entry->cover) {
            $this->covers->forget($old);
        }
    }

    private function ip(Context $context): ?string
    {
        return $this->network->hash($context->request->getAttribute('ipAddress'));
    }

    /** The entry again, with the viewer's own rows, after an action changed them. */
    private function fresh(Entry $entry, Context $context): ?Entry
    {
        $query = Entry::query()->whereKey($entry->id)->whereVisibleTo($context->getActor())->select('rosette_entries.*');
        Entry::withViewer($query, $context->getActor());

        return $query->first();
    }
}
