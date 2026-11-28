<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Job;

use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Results;
use Flarum\Queue\AbstractJob;

/**
 * Staff changed something while results are under review (a void, a disqualification, a scoring change):
 * score the contest again, off the staff member's request. A rescore already running picks this one up
 * before it lets go (Results::rescore()).
 */
class Redecide extends AbstractJob
{
    public function __construct(public readonly int $contestId)
    {
        parent::__construct();
    }

    public function handle(Results $results): void
    {
        $contest = Contest::query()->find($this->contestId);
        if ($contest !== null) {
            $results->rescore($contest);
        }
    }
}
