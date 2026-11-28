<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

/**
 * Which optional extensions Rosette works with on this forum. Every flag is off until extend.php
 * switches it on inside Extend\Conditional, while that extension is enabled (Extend\Feature): code that
 * branches on another extension reads a flag instead of asking the extension manager.
 */
class Features
{
    /** FoF Upload: file entries. */
    public bool $upload = false;

    /** Garage: build entries. */
    public bool $garage = false;

    /** Shutter: photo contests are "Contests", so Rosette's sidebar link reads "Challenges". */
    public bool $shutter = false;

    /** Tags: discussion entries can be limited to one tag. */
    public bool $tags = false;

    /** FoF Badges: a winner's badge. */
    public bool $badges = false;

    /** FoF Gamification: points for the podium. */
    public bool $gamification = false;
}
