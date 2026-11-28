<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration\TrustLevels;

use ErnestDefoe\Rosette\Access\TrustLevel;
use Flarum\User\User;

/** Trust Levels releases that keep the level in their own table (no row = level 0). Bound by the Provider. */
class StateLevels extends TrustLevel
{
    public function of(User $user): ?int
    {
        $row = \ErnestDefoe\TrustLevels\TrustState::of($user);

        return is_object($row) && isset($row->level) && is_numeric($row->level) ? (int) $row->level : 0;
    }
}
