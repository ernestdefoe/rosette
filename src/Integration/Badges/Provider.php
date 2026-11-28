<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration\Badges;

use ErnestDefoe\Rosette\Event\ContestFinalized;
use Flarum\Foundation\AbstractServiceProvider;
use FoF\Badges\Trigger\MetricManager;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Queue\Queue;

/**
 * Rosette's three FoF Badges triggers, evaluated (queued) when results are final.
 * 🚨 FoF Badges has no listener of its own for other extensions' events, so Rosette asks the evaluator itself.
 * Registered only while fof/badges is enabled.
 */
class Provider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->extend(MetricManager::class, function (MetricManager $manager): MetricManager {
            foreach (['wins', 'podiums', 'entries'] as $kind) {
                $manager->register(new Metric($kind));
            }

            return $manager;
        });
    }

    public function boot(Dispatcher $events, Queue $queue): void
    {
        $events->listen(ContestFinalized::class, fn (ContestFinalized $event) => $queue->push(new EvaluateBadges($event->contest->id)));
    }
}
