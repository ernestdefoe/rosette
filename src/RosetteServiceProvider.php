<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use ErnestDefoe\Rosette\Access\Gate;
use ErnestDefoe\Rosette\Access\TrustLevel;
use ErnestDefoe\Rosette\Integration\BuildSource;
use ErnestDefoe\Rosette\Integration\FileSource;
use Flarum\Foundation\AbstractServiceProvider;

/**
 * One instance each per process: Features is switched on by Extend\Feature callbacks, ContestWriter holds
 * the criteria and judges sent with a contest until it is saved, and Gate remembers judges per contest.
 * The optional sources default to "none"; Extend\Conditional replaces them while their extension is enabled.
 */
class RosetteServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(Features::class);
        $this->container->singleton(ContestWriter::class);
        $this->container->singleton(Gate::class);
        $this->container->singletonIf(TrustLevel::class);
        $this->container->singletonIf(BuildSource::class);
        $this->container->singletonIf(FileSource::class);
        $this->container->singletonIf(Integration\BadgePrize::class);
        $this->container->singletonIf(Integration\PointsPrize::class);
    }
}
