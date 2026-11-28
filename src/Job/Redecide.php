<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Job;

use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Results;
use Flarum\Queue\AbstractJob;
use Illuminate\Contracts\Queue\Queue;

/**
 * Staff changed something while results are under review (a void, a disqualification): score the contest
 * again, off the staff member's request. When another rescore holds the claim, try again shortly, so the
 * last change always lands before results are final.
 */
class Redecide extends AbstractJob
{
    private const TRIES = 5;

    public function __construct(public readonly int $contestId, public readonly int $attempt = 1)
    {
        parent::__construct();
    }

    public function handle(Results $results, Queue $queue): void
    {
        $contest = Contest::query()->find($this->contestId);
        if ($contest === null || $results->rescore($contest) || $this->attempt >= self::TRIES) {
            return;
        }
        $queue->later(15, new self($this->contestId, $this->attempt + 1));
    }
}
