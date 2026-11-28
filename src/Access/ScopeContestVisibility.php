<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Access;

use ErnestDefoe\Rosette\Contest;
use Flarum\Discussion\Discussion;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * A contest is exactly as visible as its discussion (tags, private discussions, hidden ones), and a
 * draft only to the person running it and to managers.
 */
class ScopeContestVisibility
{
    /** @param Builder<Contest> $query */
    public function __invoke(User $actor, Builder $query): void
    {
        if (! $actor->hasPermission('rosette.view')) {
            $query->whereIn('rosette_contests.id', []);

            return;
        }

        $query->whereIn('rosette_contests.discussion_id', Discussion::query()->whereVisibleTo($actor)->select('discussions.id'));

        if (! $actor->hasPermission('rosette.manage')) {
            $query->where(function (Builder $q) use ($actor) {
                $q->whereNotNull('rosette_contests.published_at');
                if (! $actor->isGuest()) {
                    $q->orWhere('rosette_contests.user_id', $actor->id);
                }
            });
        }
    }
}
