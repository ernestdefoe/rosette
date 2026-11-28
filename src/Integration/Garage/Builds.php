<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration\Garage;

use ErnestDefoe\Garage\Build;
use ErnestDefoe\Garage\Storage\Photos;
use ErnestDefoe\Rosette\Integration\BuildSource;
use Flarum\Http\UrlGenerator;
use Flarum\User\User;

/** Bound only while ernestdefoe/garage is enabled (Extend\Conditional in extend.php). */
class Builds extends BuildSource
{
    public function __construct(private readonly Photos $photos, private readonly UrlGenerator $url)
    {
    }

    public function features(User $user, int $buildId): bool
    {
        return Build::query()->whereVisibleTo($user)->featuring($user)->whereKey($buildId)->exists();
    }

    public function cards(User $viewer, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $cards = [];
        foreach (Build::query()->whereVisibleTo($viewer)->whereIn('garage_builds.id', $ids)->get(['garage_builds.id', 'title', 'slug', 'stage', 'photos']) as $build) {
            $cover = $this->photos->present(($build->photos ?? [])[0] ?? null);
            $cards[(int) $build->id] = [
                'title' => (string) $build->title,
                'url' => $this->url->to('forum')->route('garage.build', ['id' => $build->id, 'slug' => $build->slug]),
                'cover' => $cover['small'] ?? null,
                'stage' => (string) $build->stage,
            ];
        }

        return $cards;
    }
}
