<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration;

use ErnestDefoe\Rosette\Contest;
use Flarum\User\User;

/**
 * One kind of prize. The defaults pay nothing: Badges\WinnerBadge and Gamification\PodiumPoints replace them
 * while FoF Badges or FoF Gamification is enabled (Extend\Conditional in extend.php).
 */
class Prize
{
    public function available(): bool
    {
        return false;
    }

    /** @param array<int, list<User>> $byPlace place => members */
    public function pay(Contest $contest, array $byPlace): void
    {
    }
}
