<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration\Badges;

use ErnestDefoe\Rosette\Event\ContestFinalized;
use Flarum\Foundation\AbstractServiceProvider;
use Flarum\User\User;
use FoF\Badges\BadgeAwarder;
use FoF\Badges\Trigger\MetricManager;
use FoF\Badges\Trigger\TriggerEvaluator;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * Rosette's three FoF Badges triggers, and the listener that evaluates them when results are final.
 * 🚨 FoF Badges' own listener only knows the events it knows, so Rosette asks the evaluator itself.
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

    public function boot(Dispatcher $events, TriggerEvaluator $evaluator, BadgeAwarder $awarder): void
    {
        $events->listen(ContestFinalized::class, function (ContestFinalized $event) use ($evaluator, $awarder): void {
            User::query()->whereIn('id', $event->entrants())->chunkById(100, function ($users) use ($evaluator, $awarder): void {
                foreach ($users as $user) {
                    foreach ($evaluator->evaluateForEvent($user, ContestFinalized::class) as $badge) {
                        $awarder->award($user, $badge);
                    }
                }
            });
        });
    }
}
