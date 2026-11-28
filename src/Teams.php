<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Carbon\Carbon;
use ErnestDefoe\Rosette\Access\Gate;
use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Flarum\User\User;

/**
 * Team mates on an entry. The owner invites, the member accepts or declines, either can part ways.
 * Teams change only until submissions close. A team never grows past the contest's team size, and
 * joining a team counts toward the member's entries in that contest. Judges can't join.
 */
class Teams
{
    public function __construct(private readonly Gate $gate, private readonly TranslatorInterface $translator)
    {
    }

    public function invite(User $actor, EntryMember $member, User $invitee): void
    {
        $entry = $member->entry;
        $contest = $entry->contest;
        $this->open($contest);
        if ($entry->user_id !== $actor->id) {
            $this->fail('refused.permission');
        }
        if (EntryMember::query()->where('entry_id', $entry->id)->where('user_id', $invitee->id)->exists()) {
            $this->fail('refused.already_invited');
        }
        $taken = Ids::list(EntryMember::query()->where('entry_id', $entry->id)->pluck('seat'));
        $seat = null;
        for ($i = 1; $i < $contest->team_size && $seat === null; $i++) {
            $seat = in_array($i, $taken, true) ? null : $i;
        }
        if ($seat === null) {
            $this->fail('refused.team_full');
        }
        // The invitee must be someone who could enter: permission, groups, not a judge.
        if ($invitee->id === $entry->user_id || $this->gate->enterRefusal($invitee, $contest) !== null) {
            $this->fail('refused.invitee');
        }

        $member->user_id = $invitee->id;
        $member->seat = $seat;
        $member->status = EntryMember::INVITED;
        $member->created_at = Carbon::now();
    }

    public function accept(User $actor, EntryMember $member): void
    {
        $entry = $member->entry;
        $contest = $entry->contest;
        $this->open($contest);
        if ($member->user_id !== $actor->id) {
            $this->fail('refused.permission');
        }
        // Accepting is entering: the same rules apply (a member may have been made a judge since).
        $refusal = $this->gate->enterRefusal($actor, $contest);
        if ($refusal !== null) {
            $this->fail('refused.'.$refusal);
        }
        if (Entries::taken($contest, $actor->id) >= $contest->entries_per_member) {
            $this->fail('refused.limit');
        }

        if ($member->getOriginal('status') !== EntryMember::INVITED) {
            $this->fail('refused.permission');
        }
        $member->status = EntryMember::ACCEPTED;
        $member->accepted_at = Carbon::now();
    }

    /** The owner removes someone, or a member leaves or declines. */
    public function canRemove(User $actor, EntryMember $member): bool
    {
        return $member->entry->contest->phase()->takesEntries() || $member->status === EntryMember::INVITED
            ? $actor->id === $member->user_id || $actor->id === $member->entry->user_id
            : false;
    }

    private function open(Contest $contest): void
    {
        if (! $contest->phase()->takesEntries()) {
            $this->fail('refused.frozen');
        }
    }

    private function fail(string $key): never
    {
        throw new ValidationException(['team' => $this->translator->trans('ernestdefoe-rosette.api.'.$key)]);
    }
}
