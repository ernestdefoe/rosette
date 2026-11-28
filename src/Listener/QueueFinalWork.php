<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Listener;

use ErnestDefoe\Rosette\Event\ContestFinalized;
use ErnestDefoe\Rosette\Job\NotifyResults;
use ErnestDefoe\Rosette\Job\PayPrizes;
use Illuminate\Contracts\Queue\Queue;

/** Results are final: alerts and prizes go to the queue, never into the request that finalized them. */
class QueueFinalWork
{
    public function __construct(private readonly Queue $queue)
    {
    }

    public function handle(ContestFinalized $event): void
    {
        $this->queue->push(new NotifyResults($event->contest->id));
        if ($event->contest->reward_badge_id !== null || $event->contest->rewardPoints() !== []) {
            $this->queue->push(new PayPrizes($event->contest->id));
        }
    }
}
