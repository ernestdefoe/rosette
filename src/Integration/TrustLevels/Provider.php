<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration\TrustLevels;

use ErnestDefoe\Rosette\Access\TrustLevel;
use Flarum\Foundation\AbstractServiceProvider;

/** Registered only while ernestdefoe/trust-levels is enabled. */
class Provider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(TrustLevel::class, Levels::class);
    }
}
