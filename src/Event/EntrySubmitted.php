<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Event;

use ErnestDefoe\Rosette\Entry;
use Flarum\User\User;

/** A member entered. `$entry->approved_at` is null when the contest approves entries first. */
class EntrySubmitted
{
    public function __construct(public readonly Entry $entry, public readonly User $actor)
    {
    }
}
