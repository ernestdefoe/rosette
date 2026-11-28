<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration;

use Flarum\User\User;

/**
 * FoF Upload files as entries. Without FoF Upload there are none; Upload\Files replaces this while it is enabled.
 */
class FileSource
{
    /** Why the member can't enter this upload ('not_yours', 'too_big'), or null. */
    public function refusal(User $user, int $uploadId, int $maxMb): ?string
    {
        return 'not_yours';
    }

    /**
     * @param list<int> $ids
     * @return array<int, array{name: string, url: string, size: int, type: string}>
     */
    public function cards(array $ids): array
    {
        return [];
    }
}
