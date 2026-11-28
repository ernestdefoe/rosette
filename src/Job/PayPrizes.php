<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Job;

use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Event\ContestFinalized;
use ErnestDefoe\Rosette\Rewards;
use Flarum\Queue\AbstractJob;
use Flarum\User\User;

/** The winner's badge and podium points, once results are final. */
class PayPrizes extends AbstractJob
{
    public function __construct(public readonly int $contestId)
    {
        parent::__construct();
    }

    public function handle(Rewards $rewards): void
    {
        $contest = Contest::query()->find($this->contestId);
        if ($contest === null) {
            return;
        }

        $placed = (new ContestFinalized($contest))->placed();
        $users = User::query()->whereIn('id', array_keys($placed))->get()->keyBy('id');
        $byPlace = [];
        foreach ($placed as $userId => $place) {
            $user = $users->get($userId);
            if ($user instanceof User) {
                $byPlace[$place][] = $user;
            }
        }
        $rewards->pay($contest, $byPlace);
    }
}
