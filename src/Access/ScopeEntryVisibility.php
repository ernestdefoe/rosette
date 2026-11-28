<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Access;

use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Entry;
use Flarum\Discussion\Discussion;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Entries of contests the actor can see. Others see an entry once it is approved and while it is not
 * disqualified; its team and the contest's organiser always see it, and managers see everything.
 * A discussion entry also needs its discussion to be visible to the actor.
 */
class ScopeEntryVisibility
{
    /** @param Builder<Entry> $query */
    public function __invoke(User $actor, Builder $query): void
    {
        $query->whereIn('rosette_entries.contest_id', Contest::query()->whereVisibleTo($actor)->select('rosette_contests.id'));

        if ($actor->hasPermission('rosette.manage')) {
            return;
        }

        $query->where(function (Builder $q) use ($actor) {
            $q->where(fn (Builder $live) => $live->whereNotNull('rosette_entries.approved_at')->whereNull('rosette_entries.disqualified_at'));
            if (! $actor->isGuest()) {
                $q->orWhere('rosette_entries.user_id', $actor->id)
                    ->orWhereExists(fn (QueryBuilder $m) => $m->select('rosette_entry_members.id')->from('rosette_entry_members')
                        ->whereColumn('rosette_entry_members.entry_id', 'rosette_entries.id')
                        ->where('rosette_entry_members.user_id', $actor->id))
                    ->orWhereIn('rosette_entries.contest_id', Contest::query()->where('rosette_contests.user_id', $actor->id)->select('rosette_contests.id'));
            }
        });

        $query->where(function (Builder $q) use ($actor) {
            $q->where('rosette_entries.type', '!=', 'discussion')
                ->orWhereIn('rosette_entries.discussion_id', Discussion::query()->whereVisibleTo($actor)->select('discussions.id'));
        });
    }
}
