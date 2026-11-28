<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Access;

use ErnestDefoe\Rosette\Entry;
use Flarum\User\Access\AbstractPolicy;
use Flarum\User\User;

/**
 * The owner edits their entry while entries are open (EntryWriter checks the phase per field); the
 * organiser moderates it. The owner can withdraw it only while entries are open.
 */
class EntryPolicy extends AbstractPolicy
{
    public function __construct(private readonly Gate $gate)
    {
    }

    public function update(User $actor, Entry $entry): ?string
    {
        return $this->owns($actor, $entry) || $this->organises($actor, $entry) ? $this->allow() : $this->deny();
    }

    public function delete(User $actor, Entry $entry): ?string
    {
        $withdraw = $this->owns($actor, $entry) && $entry->contest->phase()->takesEntries();

        return $withdraw || $this->organises($actor, $entry) ? $this->allow() : $this->deny();
    }

    public function moderate(User $actor, Entry $entry): ?string
    {
        return $this->organises($actor, $entry) ? $this->allow() : $this->deny();
    }

    private function organises(User $actor, Entry $entry): bool
    {
        return $this->gate->canEdit($actor, $entry->contest);
    }

    private function owns(User $actor, Entry $entry): bool
    {
        return ! $actor->isGuest() && $entry->user_id === $actor->id;
    }
}
