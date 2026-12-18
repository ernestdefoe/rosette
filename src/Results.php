<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Carbon\Carbon;
use ErnestDefoe\Rosette\Enum\Phase;
use ErnestDefoe\Rosette\Event\ContestFinalized;
use ErnestDefoe\Rosette\Event\ResultsPublished;
use ErnestDefoe\Rosette\Job\NotifyJudging;
use ErnestDefoe\Rosette\Job\Redecide;
use ErnestDefoe\Rosette\Scoring\Placer;
use ErnestDefoe\Rosette\Scoring\Scorer;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Queue\Queue;

/**
 * Writes results when judging closes, again when staff change something while they are provisional,
 * and makes them final (prizes, alerts) when the provisional window ends.
 *
 * Each step is claimed with a conditional UPDATE, so the scheduler and a visitor opening the contest
 * at the same moment can't both do it. Without the scheduler, the first person to open the contest
 * after a step is due takes it (catchUp()).
 *
 * The whole contest is scored in a handful of queries whatever its size: entries, ratings (streamed),
 * votes grouped, then one upsert for every entry's place and one insert for the category awards.
 */
class Results
{
    public function __construct(
        private readonly Scorer $scorer,
        private readonly Placer $placer,
        private readonly Dispatcher $events,
        private readonly Queue $queue,
    ) {
    }

    /** Whether a step is due that hasn't run (for the contest page, which queues it). */
    public function due(Contest $contest): bool
    {
        $phase = $contest->phase();

        return ($phase === Phase::Judging && $contest->judging_notified_at === null)
            || ($phase->hasResults() && $contest->results_at === null)
            || ($phase === Phase::Final && $contest->final_at === null);
    }

    public function catchUp(Contest $contest): void
    {
        $phase = $contest->phase();
        if ($phase === Phase::Judging && $contest->judging_notified_at === null) {
            $this->openJudging($contest);
        }
        if ($phase->hasResults() && $contest->results_at === null) {
            $this->decide($contest);
        }
        if ($phase === Phase::Final && $contest->final_at === null && $contest->results_at !== null) {
            $this->finalize($contest);
        }
    }

    public function decide(Contest $contest): void
    {
        $now = Carbon::now();
        $claimed = Contest::query()->whereKey($contest->id)->whereNull('results_at')
            ->where(fn ($q) => $q->whereNull('deciding_at')->orWhere('deciding_at', '<', $now->copy()->subMinutes(10)))
            ->update(['deciding_at' => $now]);
        if ($claimed !== 1) {
            return;
        }

        try {
            $this->write($contest);
        } finally {
            Contest::query()->whereKey($contest->id)->update(['deciding_at' => null]);
        }
        $contest->results_at = $now;
        Contest::query()->whereKey($contest->id)->update(['results_at' => $now]);
        $this->events->dispatch(new ResultsPublished($contest));
    }

    private function openJudging(Contest $contest): void
    {
        $now = Carbon::now();
        $claimed = Contest::query()->whereKey($contest->id)->whereNull('judging_notified_at')->update(['judging_notified_at' => $now]);
        $contest->judging_notified_at = $now;
        if ($claimed === 1) {
            $this->queue->push(new NotifyJudging($contest->id));
        }
    }

    /** Staff voided a rating or disqualified an entry: results out but not final are worked out again, in the queue. */
    public function redecide(Contest $contest): void
    {
        if ($contest->results_at !== null && $contest->final_at === null) {
            $this->queue->push(new Redecide($contest->id));
        }
    }

    /**
     * Writes places again while results are under review. Claimed like decide(), so two rescores never write
     * over each other. One that finds the claim taken leaves a "rescore wanted" mark instead, and the claimer
     * writes again before letting go, so the last change always lands.
     */
    public function rescore(Contest $contest): void
    {
        if ($contest->results_at === null || $contest->final_at !== null) {
            return;
        }
        $now = Carbon::now();
        $claimed = Contest::query()->whereKey($contest->id)->whereNull('final_at')
            ->where(fn ($q) => $q->whereNull('deciding_at')->orWhere('deciding_at', '<', $now->copy()->subMinutes(10)))
            ->update(['deciding_at' => $now, 'rescore_wanted_at' => null]);
        if ($claimed !== 1) {
            Contest::query()->whereKey($contest->id)->update(['rescore_wanted_at' => $now]);

            return;
        }

        try {
            do {
                $this->write($contest);
                $again = Contest::query()->whereKey($contest->id)->whereNotNull('rescore_wanted_at')->update(['rescore_wanted_at' => null]) === 1;
            } while ($again);
        } finally {
            Contest::query()->whereKey($contest->id)->update(['deciding_at' => null]);
        }
    }

    public function finalize(Contest $contest): void
    {
        // Not while a rescore runs or is owed: prizes are paid on the places as they finally stand.
        $claimed = Contest::query()->whereKey($contest->id)->whereNull('final_at')->whereNull('deciding_at')->whereNull('rescore_wanted_at')
            ->update(['final_at' => Carbon::now()]);
        if ($claimed !== 1) {
            return;
        }
        $contest->final_at = Carbon::now();
        $this->events->dispatch(new ContestFinalized($contest));
    }

    private function write(Contest $contest): void
    {
        $contest->load('criteria');
        $entries = $contest->entries()->withCount(['votes' => fn (\Illuminate\Database\Eloquent\Builder $q) => $q->whereNull('rosette_votes.voided_at')])
            ->get(['id', 'contest_id', 'type', 'title', 'approved_at', 'disqualified_at', 'rater_count']);
        $live = $entries->filter(fn (Entry $e): bool => $e->isLive());

        $ratings = Rating::query()->where('contest_id', $contest->id)->whereNull('voided_at')
            ->select(['id', 'entry_id', 'criterion_id', 'user_id', 'value', 'is_judge'])->lazyById(2000)
            ->map(fn (Rating $r): array => ['entry' => $r->entry_id, 'criterion' => $r->criterion_id, 'user' => $r->user_id, 'value' => $r->value, 'judge' => $r->is_judge]);
        $votes = Ids::map($entries->pluck('votes_count', 'id'));

        $standings = $this->scorer->score($contest->sheet(), Ids::list($live->modelKeys()), $ratings, $votes);
        $places = $this->placer->places($standings);

        $rows = $entries->map(fn (Entry $e): array => [
            'id' => $e->id, 'contest_id' => $e->contest_id, 'type' => $e->type->value, 'title' => $e->title,
            'placement' => $places[$e->id] ?? null,
            'score' => isset($standings[$e->id]) ? $standings[$e->id]->score : null,
            'judge_score' => isset($standings[$e->id]) ? $standings[$e->id]->judge : null,
            'community_score' => isset($standings[$e->id]) ? $standings[$e->id]->community : null,
            'criteria_scores' => isset($standings[$e->id]) ? json_encode(array_map(fn (float $v): float => round($v, 2), $standings[$e->id]->criteria)) : null,
        ])->values()->all();
        $awards = $this->awards($contest, $standings);
        // Places and awards change together or not at all.
        Entry::query()->getConnection()->transaction(function () use ($rows, $awards, $contest): void {
            // Only entries still there: an upsert would bring back one withdrawn while the contest was scored.
            $still = array_flip(Ids::list(Entry::query()->whereIn('id', array_column($rows, 'id'))->pluck('id')));
            $rows = array_values(array_filter($rows, fn (array $row): bool => isset($still[$row['id']])));
            $awards = array_values(array_filter($awards, fn (array $award): bool => isset($still[$award['entry_id']])));
            if ($rows !== []) {
                Entry::query()->upsert($rows, ['id'], ['placement', 'score', 'judge_score', 'community_score', 'criteria_scores']);
            }
            Award::query()->where('contest_id', $contest->id)->whereNotNull('criterion_id')->delete();
            Award::query()->insert($awards);
        });
    }

    /**
     * @param array<int, \ErnestDefoe\Rosette\Scoring\Standing> $standings
     * @return list<array{contest_id: int, entry_id: int, criterion_id: int, created_at: Carbon}>
     */
    private function awards(Contest $contest, array $standings): array
    {
        if ($contest->category_awards) {
            $awards = [];
            foreach ($this->placer->awards($standings, Ids::list($contest->criteria->modelKeys())) as $criterion => $entryIds) {
                foreach ($entryIds as $entryId) {
                    $awards[] = ['contest_id' => $contest->id, 'entry_id' => $entryId, 'criterion_id' => $criterion, 'created_at' => Carbon::now()];
                }
            }

            return $awards;
        }

        return [];
    }
}
