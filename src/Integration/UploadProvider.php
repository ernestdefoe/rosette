<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration;

use Flarum\Foundation\AbstractServiceProvider;

/** File entries through FoF Upload: registered only while fof/upload is enabled. */
class UploadProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(FileSource::class, Upload\Files::class);
    }
}
