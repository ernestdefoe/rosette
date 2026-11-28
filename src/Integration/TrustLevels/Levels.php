<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration\TrustLevels;

use ErnestDefoe\Rosette\Access\TrustLevel;
use Flarum\User\User;

/** Trust Levels releases that keep the level on the users table. Bound by the Provider. */
class Levels extends TrustLevel
{
    public function of(User $user): ?int
    {
        $level = $user->getAttribute('trust_level');

        return is_numeric($level) ? (int) $level : 0;
    }
}
