<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration;

use Flarum\User\User;

/**
 * Garage builds as entries. Without Garage there are none; Garage\Builds replaces this while it is enabled.
 */
class BuildSource
{
    /** Whether the member owns the build or is on its team. */
    public function features(User $user, int $buildId): bool
    {
        return false;
    }

    /**
     * Cards for the builds the viewer may see, in one query.
     *
     * @param list<int> $ids
     * @return array<int, array{title: string, url: string, cover: string|null, stage: string}>
     */
    public function cards(User $viewer, array $ids): array
    {
        return [];
    }
}
