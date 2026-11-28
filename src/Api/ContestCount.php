<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Api;

use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Ids;
use Flarum\Settings\SettingsRepositoryInterface;

/**
 * How many contests exist, and how many are published, kept in settings: every request has loaded the
 * settings already, so the sidebar link (published ones) and the discussion field (any, drafts too: the
 * organiser's card under a new draft) cost no query on a forum without contests.
 */
class ContestCount
{
    public const ALL = 'ernestdefoe-rosette.contest_count';

    public const PUBLISHED = 'ernestdefoe-rosette.published_count';

    public function __construct(private readonly SettingsRepositoryInterface $settings)
    {
    }

    public function all(): int
    {
        return Ids::one($this->settings->get(self::ALL));
    }

    public function published(): int
    {
        return Ids::one($this->settings->get(self::PUBLISHED));
    }

    public function refresh(): void
    {
        $this->settings->set(self::ALL, Contest::query()->count());
        $this->settings->set(self::PUBLISHED, Contest::query()->whereNotNull('published_at')->count());
    }
}
