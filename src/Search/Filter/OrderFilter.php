<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Search\Filter;

use ErnestDefoe\Rosette\Picker;
use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;

/**
 * `filter[order]=shuffle`: the viewer's own stable order, so no entry wins by being first in the grid.
 * `filter[order]=results`: by place, then score; unranked last.
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class OrderFilter implements FilterInterface
{
    public function getFilterKey(): string
    {
        return 'order';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $query = $state->getQuery();
        $grammar = $query->getQuery()->getGrammar();

        if ($value === 'shuffle') {
            // (id mod p) × seed stays below 2^31 whatever the id: no integer overflow on PostgreSQL. The column is
            // wrapped by the grammar, so the table prefix applies (raw SQL takes no prefix).
            $id = $grammar->wrap('rosette_entries.id');
            $query->orderByRaw("(($id % 10007) * ?) % 10007", [Picker::seed($state->getActor()->id)]); // @phpstan-ignore argument.type (wrap() output is grammar-quoted)
        } elseif ($value === 'results') {
            $query->orderByRaw('CASE WHEN '.$grammar->wrap('rosette_entries.placement').' IS NULL THEN 1 ELSE 0 END') // @phpstan-ignore argument.type (wrap() output is grammar-quoted)
                ->orderBy('rosette_entries.placement')->orderByDesc('rosette_entries.score');
        }
    }
}
