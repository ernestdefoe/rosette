<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration\TrustLevels;

use ErnestDefoe\Rosette\Access\TrustLevel;
use Flarum\User\User;

/**
 * The member's trust level, read the way the installed Trust Levels stores it: newer releases keep it
 * in their own table (no row = level 0), older ones in users.trust_level. Bound only while
 * ernestdefoe/trust-levels is enabled (Extend\Conditional in extend.php).
 */
class Levels extends TrustLevel
{
    private const STATE = 'ErnestDefoe\\TrustLevels\\TrustState';

    public function of(User $user): ?int
    {
        $state = self::STATE;
        if (class_exists($state)) {
            $row = $state::of($user);

            return is_object($row) && isset($row->level) && is_numeric($row->level) ? (int) $row->level : 0;
        }

        $level = $user->getAttribute('trust_level');

        return is_numeric($level) ? (int) $level : 0;
    }
}
