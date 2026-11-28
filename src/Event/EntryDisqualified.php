<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Event;

use ErnestDefoe\Rosette\Entry;
use Flarum\User\User;

/** The organiser disqualified an entry (reason in `$entry->disqualify_reason`). Take back what it earned. */
class EntryDisqualified
{
    public function __construct(public readonly Entry $entry, public readonly User $actor)
    {
    }
}
