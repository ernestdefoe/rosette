<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Search;

use ErnestDefoe\Rosette\Entry;
use Flarum\Search\Database\AbstractSearcher;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * `GET /api/rosette-entries`: the entries the actor may see, with everything a page of them shows loaded
 * once (Entry::withViewer), so a page costs the same few queries whatever its length.
 * Filters: contest, user, order.
 */
class EntrySearcher extends AbstractSearcher
{
    /** @return Builder<Entry> */
    public function getQuery(User $actor): Builder
    {
        $query = Entry::query()->whereVisibleTo($actor)->select('rosette_entries.*');
        Entry::withViewer($query, $actor);

        return $query;
    }
}
