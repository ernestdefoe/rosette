<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Api;

use ErnestDefoe\Rosette\Criterion;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;

/**
 * The `rosette-criteria` type: read through a contest's `criteria` relationship. Written by the contest
 * (its `criteriaInput`), so there are no endpoints of its own.
 *
 * @extends AbstractDatabaseResource<Criterion>
 */
class CriterionResource extends AbstractDatabaseResource
{
    public function type(): string
    {
        return 'rosette-criteria';
    }

    public function model(): string
    {
        return Criterion::class;
    }

    public function endpoints(): array
    {
        return [];
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('name'),
            Schema\Str::make('description')->nullable(),
            Schema\Integer::make('weight'),
            Schema\Integer::make('position'),
        ];
    }
}
