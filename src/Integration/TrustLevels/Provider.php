<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration\TrustLevels;

use ErnestDefoe\Rosette\Access\TrustLevel;
use Flarum\Foundation\AbstractServiceProvider;

/**
 * Registered only while ernestdefoe/trust-levels is enabled. Which of its releases is installed is checked once,
 * here: newer ones keep the level in their own table, older ones on the users table.
 */
class Provider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(TrustLevel::class, class_exists('ErnestDefoe\\TrustLevels\\TrustState') ? StateLevels::class : Levels::class);
    }
}
