<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Enum;

/** Where a contest is, read from its schedule and never stored. */
enum Phase: string
{
    case Draft = 'draft';
    case Upcoming = 'upcoming';
    case Submissions = 'submissions';
    case Grace = 'grace';
    case Judging = 'judging';
    case Provisional = 'provisional';
    case Final = 'final';

    public function takesEntries(): bool
    {
        return $this === self::Submissions || $this === self::Grace;
    }

    public function hasResults(): bool
    {
        return $this === self::Provisional || $this === self::Final;
    }

    /** Entries are open to everyone who may see the contest from judging on. */
    public function showsEntries(): bool
    {
        return $this === self::Judging || $this->hasResults();
    }
}
