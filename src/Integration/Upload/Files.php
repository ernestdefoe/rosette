<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration\Upload;

use ErnestDefoe\Rosette\Integration\FileSource;
use FoF\Upload\File;
use Flarum\User\User;

/** Bound only while fof/upload is enabled (Extend\Conditional in extend.php). */
class Files extends FileSource
{
    public function refusal(User $user, int $uploadId, int $maxMb): ?string
    {
        $file = File::query()->whereKey($uploadId)->first(['id', 'actor_id', 'size']);

        return match (true) {
            $file === null || (int) $file->actor_id !== $user->id => 'not_yours',
            (int) $file->size > $maxMb * 1024 * 1024 => 'too_big',
            default => null,
        };
    }

    public function cards(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $cards = [];
        foreach (File::query()->whereIn('id', $ids)->get(['id', 'base_name', 'url', 'size', 'type']) as $file) {
            $cards[(int) $file->id] = ['name' => (string) $file->base_name, 'url' => (string) $file->url, 'size' => (int) $file->size, 'type' => (string) $file->type];
        }

        return $cards;
    }
}
