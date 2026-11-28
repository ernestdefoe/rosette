<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Event;

use ErnestDefoe\Rosette\Contest;

/**
 * Judging closed and places were written. They are provisional while the contest's review window is
 * open (`$contest->provisional_hours`); ContestFinalized follows when they are final.
 */
class ResultsPublished
{
    public function __construct(public readonly Contest $contest)
    {
    }
}
