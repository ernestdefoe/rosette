<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration\Gamification;

use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Integration\PointsPrize;
use Illuminate\Contracts\Container\Container;

/**
 * Points for first, second and third, through FoF Gamification's point grants (keyed by contest and place,
 * so paying twice is harmless). FoF Gamification recounts points from votes; releases without its
 * point-grants seam can't keep granted points, so then points aren't offered at all.
 */
class PodiumPoints extends PointsPrize
{
    private const POINT_GRANTS = 'FoF\\Gamification\\PointGrants';

    public function __construct(private readonly Container $container)
    {
    }

    public function available(): bool
    {
        return class_exists(self::POINT_GRANTS);
    }

    public function pay(Contest $contest, array $byPlace): void
    {
        $points = $contest->rewardPoints();
        if ($points === [] || ! $this->available()) {
            return;
        }
        $grants = $this->container->make(self::POINT_GRANTS);
        foreach ([1, 2, 3] as $place) {
            $amount = $points[$place - 1] ?? 0;
            foreach ($amount > 0 ? $byPlace[$place] ?? [] : [] as $user) {
                $grants->grant($user, 'rosette', 'contest:'.$contest->id.':'.$place, $amount); // @phpstan-ignore method.nonObject (FoF Gamification's seam, reached by name)
            }
        }
    }
}
