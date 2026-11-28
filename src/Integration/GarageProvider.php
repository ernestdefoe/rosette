<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration;

use Flarum\Foundation\AbstractServiceProvider;

/** Garage builds as entries: registered only while ernestdefoe/garage is enabled. */
class GarageProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(BuildSource::class, Garage\Builds::class);
    }
}
