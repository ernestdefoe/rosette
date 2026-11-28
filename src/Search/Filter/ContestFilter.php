<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Search\Filter;

use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

/**
 * `filter[contest]=<id>`: one contest's entries.
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class ContestFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'contest';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $state->getQuery()->whereIn('rosette_entries.contest_id', $this->asIntArray($value), 'and', $negate);
    }
}
