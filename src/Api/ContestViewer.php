<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Api;

use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Entry;
use ErnestDefoe\Rosette\EntryMember;
use ErnestDefoe\Rosette\Ids;
use ErnestDefoe\Rosette\Rating;
use ErnestDefoe\Rosette\Vote;
use Flarum\User\User;

/** The parts of a contest page that depend on who is looking. Contest page only, a query or two each. */
class ContestViewer
{
    /**
     * The viewer's entries (owned or on the team), how many entries they rated and votes they have left.
     *
     * @return array{entryIds: list<int>, invites: list<int>, rated: int, votesLeft: int}
     */
    public function mine(Contest $contest, User $actor): array
    {
        if ($actor->isGuest()) {
            return ['entryIds' => [], 'invites' => [], 'rated' => 0, 'votesLeft' => 0];
        }

        $owned = Ids::list(Entry::query()->where('contest_id', $contest->id)->where('user_id', $actor->id)->pluck('id'));
        $memberships = EntryMember::query()->where('user_id', $actor->id)
            ->whereIn('entry_id', Entry::query()->where('contest_id', $contest->id)->select('id'))->get(['entry_id', 'status']);
        $rated = Rating::query()->where('contest_id', $contest->id)->where('user_id', $actor->id)->distinct()->count('entry_id');
        $votes = $contest->community_style === 'votes' ? Vote::query()->where('contest_id', $contest->id)->where('user_id', $actor->id)->count() : 0;

        return [
            'entryIds' => [...$owned, ...Ids::list($memberships->where('status', EntryMember::ACCEPTED)->pluck('entry_id'))],
            'invites' => Ids::list($memberships->where('status', EntryMember::INVITED)->pluck('entry_id')),
            'rated' => $rated,
            'votesLeft' => max(0, $contest->votes_per_member - $votes),
        ];
    }

    /**
     * For organisers: how far each judge has got.
     *
     * @return list<array{userId: int, username: string, scored: int}>
     */
    public function judgeProgress(Contest $contest): array
    {
        if ($contest->format === 'community') {
            return [];
        }
        // Entries each judge scored: an aggregate (no user input in it), one query for every judge.
        $scored = Ids::map(Rating::query()->where('contest_id', $contest->id)->where('is_judge', true)
            ->groupBy('user_id')->selectRaw('user_id, count(distinct entry_id) as n')->pluck('n', 'user_id'));

        return array_values($contest->judges->map(fn (User $judge): array => [
            'userId' => $judge->id,
            'username' => (string) $judge->display_name,
            'scored' => $scored[$judge->id] ?? 0,
        ])->all());
    }
}
