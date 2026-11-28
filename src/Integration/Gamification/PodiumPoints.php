<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration\Gamification;

use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Integration\PointsPrize;

/**
 * Points for first, second and third, through FoF Gamification's point grants (keyed by contest and place, so
 * paying twice is harmless). Bound by the Provider only when this FoF Gamification has its point-grants seam.
 */
class PodiumPoints extends PointsPrize
{
    /** @param object $grants FoF\Gamification\PointGrants */
    public function __construct(private readonly object $grants)
    {
    }

    public function available(): bool
    {
        return true;
    }

    public function pay(Contest $contest, array $byPlace): void
    {
        $points = $contest->rewardPoints();
        foreach ([1, 2, 3] as $place) {
            $amount = $points[$place - 1] ?? 0;
            foreach ($amount > 0 ? $byPlace[$place] ?? [] : [] as $user) {
                $this->grants->grant($user, 'rosette', 'contest:'.$contest->id.':'.$place, $amount); // @phpstan-ignore method.notFound (FoF Gamification's seam)
            }
        }
    }
}
