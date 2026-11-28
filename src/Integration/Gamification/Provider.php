<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration\Gamification;

use ErnestDefoe\Rosette\Integration\PointsPrize;
use Flarum\Foundation\AbstractServiceProvider;

/** Registered only while fof/gamification is enabled. */
class Provider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(PointsPrize::class, PodiumPoints::class);
    }
}
