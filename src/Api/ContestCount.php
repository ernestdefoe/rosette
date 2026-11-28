<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Api;

use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Ids;
use Flarum\Settings\SettingsRepositoryInterface;

/**
 * How many contests are published, kept in a setting: every request has loaded the settings already, so
 * the sidebar link and the discussion field cost no query on a forum with no contests.
 */
class ContestCount
{
    public const KEY = 'ernestdefoe-rosette.contest_count';

    public function __construct(private readonly SettingsRepositoryInterface $settings)
    {
    }

    public function get(): int
    {
        return Ids::one($this->settings->get(self::KEY));
    }

    public function refresh(): void
    {
        $this->settings->set(self::KEY, Contest::query()->count());
    }
}
