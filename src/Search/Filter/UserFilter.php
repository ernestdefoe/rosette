<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Search\Filter;

use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * `filter[user]=<id>`: entries a member is on (owner or accepted team mate), for their profile. Entries
 * still hiding who made them are left out unless the viewer runs the contest (or it is their own profile), so a
 * profile can't unmask an anonymous entry.
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class UserFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'user';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $userId = $this->asInt($value);
        $actor = $state->getActor();
        $state->getQuery()->where(function (Builder $q) use ($userId) {
            $q->where('rosette_entries.user_id', $userId)
                ->orWhereExists(fn (QueryBuilder $m) => $m->select('rosette_entry_members.id')->from('rosette_entry_members')
                    ->whereColumn('rosette_entry_members.entry_id', 'rosette_entries.id')
                    ->where('rosette_entry_members.user_id', $userId)->where('rosette_entry_members.status', 'accepted'));
        }, null, null, $negate ? 'and not' : 'and');

        if ($actor->id !== $userId && ! $actor->hasPermission('rosette.manage')) {
            // Contests that don't hide who entered, contests with results out, or contests the viewer runs.
            $state->getQuery()->whereHas('contest', fn (Builder $c) => $c->where(fn (Builder $w) => $w
                ->where('rosette_contests.hide_entrants', false)
                ->orWhereNotNull('rosette_contests.results_at')
                ->orWhere('rosette_contests.user_id', $actor->id)));
        }
    }
}
