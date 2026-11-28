<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use ErnestDefoe\Rosette\Integration\BadgePrize;
use ErnestDefoe\Rosette\Integration\PointsPrize;
use Flarum\User\User;

/**
 * Prizes, paid once results are final to every member of a placed entry: the winner's badge and podium
 * points. Each is a no-op unless its extension is enabled (Extend\Conditional binds the real one).
 */
class Rewards
{
    public function __construct(private readonly BadgePrize $badge, private readonly PointsPrize $points)
    {
    }

    public function pointsAvailable(): bool
    {
        return $this->points->available();
    }

    /** @param array<int, list<User>> $byPlace place => members */
    public function pay(Contest $contest, array $byPlace): void
    {
        $this->points->pay($contest, $byPlace);
        $this->badge->pay($contest, $byPlace);
    }
}
