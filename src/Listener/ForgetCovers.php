<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Listener;

use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Covers;
use ErnestDefoe\Rosette\Ids;
use Flarum\Discussion\Event\Deleting;

/**
 * A contest's discussion is being deleted: the contest's rows go with it (foreign keys), so its cover
 * files are deleted here first. 🚨 On Deleting, not Deleted: by then the cascade has run.
 */
class ForgetCovers
{
    public function __construct(private readonly Covers $covers)
    {
    }

    public function handle(Deleting $event): void
    {
        $contestId = Contest::query()->where('discussion_id', $event->discussion->id)->value('id');
        if ($contestId !== null) {
            $this->covers->forgetContest(Ids::one($contestId));
        }
    }
}
