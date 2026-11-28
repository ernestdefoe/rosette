<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Flarum\User\User;
use Illuminate\Contracts\Container\Container;

/**
 * Prizes from FoF Badges (a badge for the winners) and FoF Gamification (points for first, second and
 * third), paid to every member of a placed entry. Both are idempotent on their side: a badge is held once,
 * a point grant is keyed by contest and place.
 *
 * 🚨 Both are reached by class name and only while their extension is enabled (Features, switched on in
 * extend.php's Extend\Conditional), so Rosette loads the same with either, both or neither.
 */
class Rewards
{
    public const POINT_GRANTS = 'FoF\\Gamification\\PointGrants';

    public function __construct(private readonly Features $features, private readonly Container $container)
    {
    }

    public function pointsAvailable(): bool
    {
        return $this->features->gamification && class_exists(self::POINT_GRANTS);
    }

    /** @param array<int, list<User>> $byPlace place => members */
    public function pay(Contest $contest, array $byPlace): void
    {
        $points = $contest->rewardPoints();
        if ($points !== [] && $this->pointsAvailable()) {
            $grants = $this->container->make(self::POINT_GRANTS);
            foreach ([1, 2, 3] as $place) {
                $amount = $points[$place - 1] ?? 0;
                foreach ($amount > 0 ? $byPlace[$place] ?? [] : [] as $user) {
                    $grants->grant($user, 'rosette', 'contest:'.$contest->id.':'.$place, $amount); // @phpstan-ignore method.nonObject (FoF Gamification is optional: reached by name)
                }
            }
        }

        if ($contest->reward_badge_id !== null && $this->features->badges && ($byPlace[1] ?? []) !== []) {
            $badge = \FoF\Badges\Badge::query()->find($contest->reward_badge_id);
            if ($badge !== null) {
                $awarder = $this->container->make(\FoF\Badges\BadgeAwarder::class);
                foreach ($byPlace[1] as $user) {
                    $awarder->award($user, $badge, \FoF\Badges\UserBadge::GRANTED_BY_SYSTEM);
                }
            }
        }
    }
}
