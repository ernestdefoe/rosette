<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Job;

use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Results;
use Flarum\Queue\AbstractJob;

/**
 * A step was due when someone opened the contest and the scheduler hadn't run it yet (judging alerts,
 * results, final results). Queued: with a queue worker the visitor's request never scores the contest; on Flarum's
 * default sync queue it runs at once, as before, but only the first time a step is due (ContestResource throttles it).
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
