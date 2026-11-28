<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration\Badges;

use ErnestDefoe\Rosette\Event\ContestFinalized;
use Illuminate\Contracts\Queue\Queue;

/** Results are final: FoF Badges' triggers are evaluated in the queue (EvaluateBadges). */
class QueueBadges
{
    public function __construct(private readonly Queue $queue)
    {
    }

    public function handle(ContestFinalized $event): void
    {
        $this->queue->push(new EvaluateBadges($event->contest->id));
    }
}
