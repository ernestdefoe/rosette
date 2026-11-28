<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Flarum\User\User;

/**
 * "Rate next": the entry this member should look at next.
 *
 * With least-rated-first on, entries with the fewest ratings come first, and an entry whose team has
 * rated many others comes sooner (half a rating per entry they rated), so taking part pays and every
 * entry gets seen. Otherwise, the member's own shuffled order. Entries the member is on, has rated or
 * voted for, or can't see are skipped. Two queries, the contest's size bounds both.
 */
class Picker
{
    public function next(User $actor, Contest $contest): ?int
    {
        $done = Ids::list(Rating::query()->where('contest_id', $contest->id)->where('user_id', $actor->id)->distinct()->pluck('entry_id')
            ->merge(Vote::query()->where('contest_id', $contest->id)->where('user_id', $actor->id)->pluck('entry_id')));

        $candidates = Entry::query()->whereVisibleTo($actor)->where('rosette_entries.contest_id', $contest->id)
            ->whereNotNull('rosette_entries.approved_at')->whereNull('rosette_entries.disqualified_at')
            ->whereNotIn('rosette_entries.id', $done)
            ->with(['members' => fn ($q) => $q->where('status', EntryMember::ACCEPTED)])
            ->get(['rosette_entries.id', 'rosette_entries.user_id', 'rosette_entries.rater_count'])
            ->reject(fn (Entry $e): bool => in_array($actor->id, $e->teamIds(), true));
        if ($candidates->isEmpty()) {
            return null;
        }

        $given = $contest->least_rated_first
            // How many entries each entrant rated: an aggregate the builder can't express without raw SQL; no user input in it.
            ? Ids::map(Rating::query()->where('contest_id', $contest->id)->where('is_judge', false)->whereNull('voided_at')
                ->whereIn('user_id', $candidates->pluck('user_id')->filter()->unique()->values()->all())
                ->groupBy('user_id')->selectRaw('user_id, count(distinct entry_id) as n')->pluck('n', 'user_id'))
            : [];

        $best = $candidates->sortBy(fn (Entry $e): array => [
            $contest->least_rated_first ? $e->rater_count - 0.5 * ($given[$e->user_id] ?? 0) : 0,
            self::shuffle($e->id, $actor->id),
        ])->first();

        return $best?->id;
    }

    /** A member's own stable order: the same entries in a different order for each member. */
    public static function shuffle(int $entryId, int $userId): int
    {
        return ($entryId * self::seed($userId)) % 10007;
    }

    public static function seed(int $userId): int
    {
        return 1000 + (crc32('rosette'.$userId) % 9000);
    }
}
