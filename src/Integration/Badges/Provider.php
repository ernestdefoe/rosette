<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration\Badges;

use Flarum\Foundation\AbstractServiceProvider;
use ErnestDefoe\Rosette\Integration\BadgePrize;
use FoF\Badges\Trigger\MetricManager;

/**
 * Rosette's three FoF Badges triggers. QueueBadges evaluates them when results are final.
 * Registered only while fof/badges is enabled.
 */
class Provider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(BadgePrize::class, WinnerBadge::class);
        $this->container->extend(MetricManager::class, function (MetricManager $manager): MetricManager {
            foreach (['wins', 'podiums', 'entries'] as $kind) {
                $manager->register(new Metric($kind));
            }

            return $manager;
        });
    }
}
