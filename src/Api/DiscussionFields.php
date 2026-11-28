<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Api;

use Closure;
use ErnestDefoe\Rosette\Access\Gate;
use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\ContestWriter;
use Flarum\Api\Context;
use Flarum\Api\Schema;
use Flarum\Discussion\Discussion;
use Psr\Http\Message\ServerRequestInterface;
use WeakMap;

/**
 * The `rosetteContest` attribute on discussions: `{id, kind, phase}` or null, for the card under the
 * first post. Writable when a discussion is started, by someone who may run contests: `{"kind": "jam"}`
 * makes the new discussion a contest, as a draft to finish on the contest page.
 *
 * 🚨 Batched: each discussion queues its id and returns a deferred value; the first one resolved loads
 * every queued contest in one query. On a forum with no contests not even that: the count is a setting
 * every request has loaded already.
 */
class DiscussionFields
{
    /** @var WeakMap<ServerRequestInterface, array{queued: array<int, true>, loaded: array<int, array{id: int, kind: string, phase: string, userId: int|null}|null>}> */
    private WeakMap $state;

    public function __construct(private readonly ContestCount $count, private readonly ContestWriter $writer, private readonly Gate $gate)
    {
        $this->state = new WeakMap();
    }

    /** @return list<Schema\Attribute> */
    public function __invoke(): array
    {
        return [
            Schema\Arr::make('rosetteContest')
                ->nullable()
                ->get(fn (Discussion $discussion, Context $context) => $this->get($discussion, $context))
                ->writable(fn (Discussion $discussion, Context $context): bool => $context->creating() && $this->gate->canRun($context->getActor()))
                ->set(fn () => null)
                ->save(function (Discussion $discussion, mixed $value, Context $context): void {
                    if (is_array($value)) {
                        $contest = $this->writer->draft($discussion, $context->getActor(), is_string($value['kind'] ?? null) ? $value['kind'] : 'contest');
                        $contest->save();
                        $this->writer->saveLists($contest);
                        $this->count->refresh();
                    }
                }),
        ];
    }

    private function get(Discussion $discussion, Context $context): ?Closure
    {
        $request = $context->request;
        $actor = $context->getActor();
        // No contests, or the actor may not see contests at all: nothing to say about this discussion.
        if ($this->count->all() === 0 || ! $context->getActor()->hasPermission('rosette.view')) {
            return null;
        }
        $state = $this->state[$request] ?? ['queued' => [], 'loaded' => []];
        $state['queued'][(int) $discussion->id] = true;
        $this->state[$request] = $state;

        return function () use ($request, $discussion, $actor): ?array {
            $contest = $this->contestOf($request, (int) $discussion->id);
            // A draft is only the organiser's (and managers') business.
            $hidden = $contest !== null && $contest['phase'] === 'draft' && $contest['userId'] !== $actor->id && ! $actor->hasPermission('rosette.manage');

            return $contest === null || $hidden ? null : ['id' => $contest['id'], 'kind' => $contest['kind'], 'phase' => $contest['phase']];
        };
    }

    /** @return array{id: int, kind: string, phase: string, userId: int|null}|null */
    private function contestOf(ServerRequestInterface $request, int $id): ?array
    {
        $state = $this->state[$request];
        $missing = array_keys(array_diff_key($state['queued'], $state['loaded']));
        if ($missing !== []) {
            $found = Contest::query()->whereIn('discussion_id', $missing)
                ->get(['id', 'discussion_id', 'user_id', 'kind', 'published_at', 'opens_at', 'submissions_close_at', 'grace_minutes', 'judging_close_at', 'provisional_hours'])
                ->keyBy('discussion_id');
            foreach ($missing as $discussionId) {
                $contest = $found->get($discussionId);
                $state['loaded'][$discussionId] = $contest !== null ? ['id' => $contest->id, 'kind' => $contest->kind, 'phase' => $contest->phase()->value, 'userId' => $contest->user_id] : null;
            }
            $this->state[$request] = $state;
        }

        return $state['loaded'][$id] ?? null;
    }
}
