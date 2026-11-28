<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Carbon\Carbon;
use ErnestDefoe\Rosette\Access\Gate;
use ErnestDefoe\Rosette\Ids;
use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Flarum\User\User;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Ratings, judges' scores, votes and "opened" marks.
 *
 * - A rating gives every criterion a value on the contest's scale, in one go; rating again replaces it.
 *   A judge's rating is a judge's score.
 * - Votes take numbered slots (unique per member and contest) and are unique per member and entry, so
 *   the vote limit holds under racing requests on every database, without a lock. Each insert runs in its
 *   own transaction: on PostgreSQL a refused insert would otherwise poison the request's transaction.
 * - Staff can void one person's rating or vote on an entry (and restore it). It's kept, not deleted, and
 *   the change is audited. Results already out are worked out again.
 */
class Ballot
{
    public function __construct(
        private readonly Gate $gate,
        private readonly TranslatorInterface $translator,
        private readonly ContestWriter $contests,
        private readonly Results $results,
    ) {
    }

    /** @param array<array-key, mixed> $values criterion id => value */
    public function rate(User $actor, Entry $entry, array $values, ?string $note, ?string $ipHash): void
    {
        $this->allowed($actor, $entry);
        $contest = $entry->contest;
        $judge = $this->gate->isJudge($actor, $contest);
        if (! $judge && $contest->community_style === 'votes') {
            $this->fail('refused.use_votes');
        }

        $now = Carbon::now();
        $rows = [];
        foreach ($contest->criteria as $criterion) {
            $value = $values[$criterion->id] ?? null;
            if (! is_numeric($value) || (int) $value < 1 || (int) $value > $contest->scale) {
                $this->fail('invalid.rating');
            }
            $rows[] = [
                'contest_id' => $contest->id, 'entry_id' => $entry->id, 'criterion_id' => $criterion->id, 'user_id' => $actor->id,
                'value' => (int) $value, 'is_judge' => $judge, 'ip_hash' => $ipHash, 'created_at' => $now, 'updated_at' => $now,
            ];
        }

        // The ratings, the note and the entry's count change together.
        $entry->getConnection()->transaction(function () use ($rows, $actor, $entry, $note, $judge): void {
            Rating::query()->upsert($rows, ['entry_id', 'criterion_id', 'user_id'], ['value', 'is_judge', 'ip_hash', 'updated_at']);
            $this->saveNote($actor, $entry, $note, $judge);
            $this->recount($entry);
        });
    }

    public function unrate(User $actor, Entry $entry): void
    {
        $this->allowed($actor, $entry);
        $entry->getConnection()->transaction(function () use ($actor, $entry): void {
            // A voided rating stays: taking it back and rating again must not undo staff's decision.
            Rating::query()->where('entry_id', $entry->id)->where('user_id', $actor->id)->whereNull('voided_at')->delete();
            Note::query()->where('entry_id', $entry->id)->where('user_id', $actor->id)->delete();
            $this->recount($entry);
        });
    }

    public function vote(User $actor, Entry $entry, ?string $ipHash): void
    {
        $this->allowed($actor, $entry);
        $contest = $entry->contest;
        if ($contest->community_style !== 'votes' || $this->gate->isJudge($actor, $contest)) {
            $this->fail('refused.use_ratings');
        }

        if (Vote::query()->where('entry_id', $entry->id)->where('user_id', $actor->id)->exists()) {
            return;
        }
        $used = Ids::list(Vote::query()->where('contest_id', $contest->id)->where('user_id', $actor->id)->pluck('slot'));
        $slot = null;
        for ($i = 1; $i <= $contest->votes_per_member && $slot === null; $i++) {
            $slot = in_array($i, $used, true) ? null : $i;
        }
        if ($slot === null) {
            $this->fail('refused.no_votes_left');
        }

        $vote = new Vote();
        $vote->contest_id = $contest->id;
        $vote->entry_id = $entry->id;
        $vote->user_id = $actor->id;
        $vote->slot = $slot;
        $vote->ip_hash = $ipHash;
        $vote->created_at = Carbon::now();
        try {
            $vote->getConnection()->transaction(fn () => $vote->save());
        } catch (UniqueConstraintViolationException) {
            // Voted for it already (a double click): done. Otherwise a second request took that slot first.
            if (Vote::query()->where('entry_id', $entry->id)->where('user_id', $actor->id)->count() === 0) {
                $this->fail('refused.no_votes_left');
            }

            return;
        }
        $this->recount($entry);
    }

    public function unvote(User $actor, Entry $entry): void
    {
        $this->allowed($actor, $entry);
        // A voided vote stays (see unrate()).
        Vote::query()->where('entry_id', $entry->id)->where('user_id', $actor->id)->whereNull('voided_at')->delete();
        $this->recount($entry);
    }

    /** The member opened the entry (a contest can require it before rating). */
    public function open(User $actor, Entry $entry): void
    {
        if (! $actor->isGuest()) {
            View::query()->insertOrIgnore(['entry_id' => $entry->id, 'user_id' => $actor->id, 'created_at' => Carbon::now()]);
        }
    }

    /** Staff void (or restore) one person's ratings and vote on an entry. */
    public function void(User $actor, Entry $entry, int $userId, bool $restore, ?string $reason): void
    {
        $contest = $entry->contest;
        $at = $restore ? null : Carbon::now();
        $entry->getConnection()->transaction(function () use ($actor, $entry, $contest, $userId, $restore, $reason, $at): void {
            Rating::query()->where('entry_id', $entry->id)->where('user_id', $userId)->update(['voided_at' => $at]);
            Vote::query()->where('entry_id', $entry->id)->where('user_id', $userId)->update(['voided_at' => $at]);
            $this->contests->audit($contest, $actor, $restore ? 'restored' : 'voided', $entry->id, $userId, $reason);
            $this->recount($entry);
        });
        $this->results->redecide($contest);
    }

    private function allowed(User $actor, Entry $entry): void
    {
        $refusal = $this->gate->entryRefusal($actor, $entry);
        if ($refusal !== null) {
            $this->fail('refused.'.$refusal);
        }
    }

    private function saveNote(User $actor, Entry $entry, ?string $note, bool $judge): void
    {
        $body = trim((string) $note);
        if ($body === '') {
            Note::query()->where('entry_id', $entry->id)->where('user_id', $actor->id)->delete();

            return;
        }
        $row = Note::query()->where('entry_id', $entry->id)->where('user_id', $actor->id)->first() ?? new Note();
        $row->entry_id = $entry->id;
        $row->user_id = $actor->id;
        $row->body = mb_substr($body, 0, 1000);
        $row->is_judge = $judge;
        $row->save();
    }

    /** How many people (not judges, not voided) rated or voted for the entry. */
    private function recount(Entry $entry): void
    {
        $entry->rater_count = $entry->contest->community_style === 'votes'
            ? Vote::query()->where('entry_id', $entry->id)->whereNull('voided_at')->count()
            : Rating::query()->where('entry_id', $entry->id)->where('is_judge', false)->whereNull('voided_at')->distinct()->count('user_id');
        $entry->save();
    }

    private function fail(string $key): never
    {
        throw new ValidationException(['entry' => $this->translator->trans('ernestdefoe-rosette.api.'.$key)]);
    }
}
