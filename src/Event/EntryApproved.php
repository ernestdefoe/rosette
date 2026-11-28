<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Event;

use ErnestDefoe\Rosette\Entry;
use Flarum\User\User;

/** The organiser approved an entry, or restored a disqualified one: it is live. */
class EntryApproved
{
    public function __construct(public readonly Entry $entry, public readonly User $actor)
    {
    }
}
