<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Job;

use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Results;
use Flarum\Queue\AbstractJob;

/**
 * A step was due when someone opened the contest and the scheduler hadn't run it yet (judging alerts,
 * results, final results). Queued, so scoring a whole contest never happens inside a visitor's request.
 */
class CatchUp extends AbstractJob
{
    public function __construct(public readonly int $contestId)
    {
        parent::__construct();
    }

    public function handle(Results $results): void
    {
        $contest = Contest::query()->find($this->contestId);
        if ($contest !== null) {
            $results->catchUp($contest);
        }
    }
}
