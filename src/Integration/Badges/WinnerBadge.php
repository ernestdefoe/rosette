<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration\Badges;

use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Integration\BadgePrize;
use FoF\Badges\Badge;
use FoF\Badges\BadgeAwarder;
use FoF\Badges\UserBadge;

/** The contest's badge for everyone on a winning entry. FoF Badges holds a badge once, so paying twice is harmless. */
class WinnerBadge extends BadgePrize
{
    public function __construct(private readonly BadgeAwarder $awarder)
    {
    }

    public function available(): bool
    {
        return true;
    }

    public function pay(Contest $contest, array $byPlace): void
    {
        $badge = $contest->reward_badge_id === null ? null : Badge::query()->find($contest->reward_badge_id);
        if (! $badge instanceof Badge) {
            return;
        }
        foreach ($byPlace[1] ?? [] as $user) {
            $this->awarder->award($user, $badge, UserBadge::GRANTED_BY_SYSTEM);
        }
    }
}
