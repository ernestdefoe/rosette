<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Access;

use ErnestDefoe\Rosette\Entry;
use ErnestDefoe\Rosette\EntryMember;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/** Team rows are as visible as their entry. */
class ScopeMemberVisibility
{
    /** @param Builder<EntryMember> $query */
    public function __invoke(User $actor, Builder $query): void
    {
        $query->whereIn('rosette_entry_members.entry_id', Entry::query()->whereVisibleTo($actor)->select('rosette_entries.id'));
    }
}
