<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Listener;

use ErnestDefoe\Rosette\Api\ContestCount;
use Flarum\Discussion\Event\Deleted;

/** A deleted discussion takes its contest with it (foreign key): the counts the sidebar link reads follow. */
class RefreshCounts
{
    public function __construct(private readonly ContestCount $count)
    {
    }

    public function handle(Deleted $event): void
    {
        if ($this->count->all() > 0) {
            $this->count->refresh();
        }
    }
}
