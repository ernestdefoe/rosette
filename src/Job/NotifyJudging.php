<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Job;

use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Entry;
use ErnestDefoe\Rosette\EntryMember;
use ErnestDefoe\Rosette\Ids;
use ErnestDefoe\Rosette\Notification\JudgingBlueprint;
use Flarum\Notification\NotificationSyncer;
use Flarum\Queue\AbstractJob;
use Flarum\User\User;

/** Judging opened: tell everyone on a live entry, and the judges. */
class NotifyJudging extends AbstractJob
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

        $entries = Entry::query()->where('contest_id', $contest->id)->whereNotNull('approved_at')->whereNull('disqualified_at')
            ->with(['members' => fn ($q) => $q->where('status', EntryMember::ACCEPTED)])->get(['id', 'user_id']);
        $entrantIds = array_values(array_unique(array_merge([], ...$entries->map(fn (Entry $e): array => $e->teamIds())->all())));
        $judgeIds = $contest->format === 'community' ? [] : Ids::list($contest->judges()->pluck('users.id'));

        foreach ([[$entrantIds, false], [$judgeIds, true]] as [$ids, $judge]) {
            $users = User::query()->whereIn('id', $ids)->get();
            $notifications->sync(new JudgingBlueprint($contest->discussion, $contest->id, $judge), Audience::filter($contest->discussion, $users));
        }
    }
}
