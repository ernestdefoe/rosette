<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Access;

use ErnestDefoe\Rosette\Contest;
use Flarum\User\Access\AbstractPolicy;
use Flarum\User\User;

class ContestPolicy extends AbstractPolicy
{
    public function __construct(private readonly Gate $gate)
    {
    }

    public function edit(User $actor, Contest $contest): ?string
    {
        return $this->gate->canEdit($actor, $contest) ? $this->allow() : $this->deny();
    }
}
