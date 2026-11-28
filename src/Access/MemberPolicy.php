<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Access;

use ErnestDefoe\Rosette\EntryMember;
use ErnestDefoe\Rosette\Teams;
use Flarum\User\Access\AbstractPolicy;
use Flarum\User\User;

class MemberPolicy extends AbstractPolicy
{
    public function __construct(private readonly Teams $teams)
    {
    }

    public function remove(User $actor, EntryMember $member): ?string
    {
        return $this->teams->canRemove($actor, $member) ? $this->allow() : $this->deny();
    }
}
