<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Event;

use ErnestDefoe\Rosette\Award;
use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Entry;
use ErnestDefoe\Rosette\EntryMember;
use ErnestDefoe\Rosette\Ids;

/**
 * Results are final: pay prizes and celebrate. Dispatched once per contest.
 *
 * For other extensions (Renown XP, Fanfare, Giveaways): `placed()` gives every member who placed and
 * their best place (team mates share their entry's place), `entrants()` everyone on a live entry, and
 * `awards()` the category awards and honorable mentions per member. A contest whose discussion guests
 * can't see is still finalized; check `$contest->discussion` visibility before showing it publicly.
 */
class ContestFinalized
{
    /** @var array<int, list<int>>|null entry id => team user ids */
    private ?array $teams = null;

    public function __construct(public readonly Contest $contest)
    {
    }

    /** @return array<int, int> user id => best place */
    public function placed(): array
    {
        $placed = [];
        $places = Entry::query()->where('contest_id', $this->contest->id)->whereNotNull('placement')->pluck('placement', 'id');
        foreach ($places as $entryId => $place) {
            foreach ($this->teams()[(int) $entryId] ?? [] as $userId) {
                $placed[$userId] = min($placed[$userId] ?? PHP_INT_MAX, Ids::one($place));
            }
        }

        return $placed;
    }

    /** @return list<int> user ids on a live entry */
    public function entrants(): array
    {
        return array_values(array_unique(array_merge([], ...array_values($this->teams()))));
    }

    /** @return array<int, list<int>> user id => award ids */
    public function awards(): array
    {
        $out = [];
        foreach (Award::query()->where('contest_id', $this->contest->id)->get(['id', 'entry_id']) as $award) {
            foreach ($this->teams()[$award->entry_id] ?? [] as $userId) {
                $out[$userId][] = $award->id;
            }
        }

        return $out;
    }

    /** @return array<int, list<int>> */
    private function teams(): array
    {
        if ($this->teams === null) {
            $this->teams = [];
            $entries = Entry::query()->where('contest_id', $this->contest->id)->whereNotNull('approved_at')->whereNull('disqualified_at')
                ->whereNotNull('user_id')->with(['members' => fn ($q) => $q->where('status', EntryMember::ACCEPTED)])->get(['id', 'user_id']);
            foreach ($entries as $entry) {
                $this->teams[$entry->id] = $entry->teamIds();
            }
        }

        return $this->teams;
    }
}
