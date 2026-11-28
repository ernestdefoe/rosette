<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration\Badges;

use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Event\ContestFinalized;
use Flarum\Queue\AbstractJob;
use Flarum\User\User;
use FoF\Badges\BadgeAwarder;
use FoF\Badges\Trigger\TriggerEvaluator;

/**
 * Results are final: ask FoF Badges about everyone who entered. Queued: FoF's evaluator runs a couple of
 * queries per member, which doesn't belong in the request that made the results final.
 */
class EvaluateBadges extends AbstractJob
{
    public function __construct(public readonly int $contestId)
    {
        parent::__construct();
    }

    public function handle(TriggerEvaluator $evaluator, BadgeAwarder $awarder): void
    {
        $contest = Contest::query()->find($this->contestId);
        if ($contest === null) {
            return;
        }

        User::query()->whereIn('id', (new ContestFinalized($contest))->entrants())->chunkById(100, function ($users) use ($evaluator, $awarder): void {
            foreach ($users as $user) {
                foreach ($evaluator->evaluateForEvent($user, ContestFinalized::class) as $badge) {
                    $awarder->award($user, $badge);
                }
            }
        });
    }
}
