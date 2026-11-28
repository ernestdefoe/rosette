<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Job;

use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Event\ContestFinalized;
use ErnestDefoe\Rosette\Notification\ResultsBlueprint;
use Flarum\Notification\NotificationSyncer;
use Flarum\Queue\AbstractJob;
use Flarum\User\User;

/** Results are final: each placed member hears their place, everyone else who entered that results are in. */
class NotifyResults extends AbstractJob
{
    public function __construct(public readonly int $contestId)
    {
        parent::__construct();
    }

    public function handle(NotificationSyncer $notifications): void
    {
        $contest = Contest::query()->with('discussion')->find($this->contestId);
        if ($contest === null || $contest->discussion === null) {
            return;
        }

        $event = new ContestFinalized($contest);
        $placed = $event->placed();
        $users = User::query()->whereIn('id', $event->entrants())->get();
        $byPlace = [];
        foreach (Audience::filter($contest->discussion, $users) as $user) {
            $byPlace[$placed[$user->id] ?? 0][] = $user;
        }

        // One sync per place: sync() replaces the recipients of the same blueprint, and the place is in its data.
        foreach ($byPlace as $place => $recipients) {
            $notifications->sync(new ResultsBlueprint($contest->discussion, $contest->id, $place > 0 ? $place : null), $recipients);
        }
    }
}
