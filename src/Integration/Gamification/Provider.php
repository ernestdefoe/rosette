<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration\Gamification;

use ErnestDefoe\Rosette\Integration\PointsPrize;
use Flarum\Foundation\AbstractServiceProvider;
use Illuminate\Contracts\Container\Container;

/**
 * Registered only while fof/gamification is enabled. FoF Gamification recounts points from votes, so granted
 * points need its point-grants seam: releases without it keep the no-op prize (and the points fields stay hidden).
 */
class Provider extends AbstractServiceProvider
{
    private const POINT_GRANTS = 'FoF\\Gamification\\PointGrants';

    public function register(): void
    {
        if (class_exists(self::POINT_GRANTS)) {
            $this->container->singleton(PointsPrize::class, function (Container $c): PointsPrize {
                $grants = $c->make(self::POINT_GRANTS);

                return is_object($grants) ? new PodiumPoints($grants) : new PointsPrize();
            });
        }
    }
}
