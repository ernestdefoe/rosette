<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Access;

use Flarum\User\User;

/**
 * A member's trust level. Without ernestdefoe/trust-levels there is none, and a contest's minimum
 * trust level is not applied. Integration\TrustLevels\Levels replaces this while it is enabled.
 */
class TrustLevel
{
    public function of(User $user): ?int
    {
        return null;
    }
}
