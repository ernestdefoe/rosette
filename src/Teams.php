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
        $size = 1 + EntryMember::query()->where('entry_id', $entry->id)->count();
        if ($size >= $contest->team_size) {
            $this->fail('refused.team_full');
        }
        if ($invitee->id === $entry->user_id || $invitee->isGuest() || $this->gate->isJudge($invitee, $contest)) {
            $this->fail('refused.invitee');
        }

        $member->user_id = $invitee->id;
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
        $owned = Entry::query()->where('contest_id', $contest->id)->where('user_id', $actor->id)->count();
        $joined = EntryMember::query()->where('user_id', $actor->id)->where('status', EntryMember::ACCEPTED)
            ->whereIn('entry_id', Entry::query()->where('contest_id', $contest->id)->select('id'))->count();
        if ($owned + $joined >= $contest->entries_per_member) {
            $this->fail('refused.limit');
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
