<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Carbon\Carbon;
use ErnestDefoe\Rosette\Enum\EntryType;
use ErnestDefoe\Rosette\Enum\Phase;
use Flarum\Discussion\Discussion;
use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;

/**
 * Creates contests with sensible defaults and keeps them consistent: the schedule in order, weights
 * that add up to 100, judges when judges score, entry types whose extension is enabled. Criteria and
 * judges arrive as lists (setCriteria(), setJudges()), are held for the contest being saved, and are written after it.
 *
 * Scoring can't change once judging has begun, except by a manager, and that is written to the audit log.
 */
class ContestWriter
{
    /** The fields that say when things happen. */
    public const SCHEDULE = ['opens_at', 'submissions_close_at', 'grace_minutes', 'judging_close_at', 'provisional_hours'];

    /** The fields that decide the result. */
    public const SCORING = ['format', 'community_style', 'scale', 'judge_weight', 'normalize', 'min_ratings', 'trim_outliers'];

    /** @var \WeakMap<Contest, list<array{id?: int, name: string, description?: string|null, weight: int}>> */
    private \WeakMap $criteria;

    /** @var \WeakMap<Contest, list<int>> */
    private \WeakMap $judges;

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly TranslatorInterface $translator,
        private readonly Features $features,
    ) {
        $this->criteria = new \WeakMap();
        $this->judges = new \WeakMap();
    }

    /** A draft on a discussion, with the defaults for its kind. */
    public function draft(Discussion $discussion, User $actor, string $kind): Contest
    {
        $contest = new Contest();
        $contest->discussion_id = (int) $discussion->id;
        $contest->kind = $kind === 'jam' ? 'jam' : 'contest';
        $this->fillDefaults($contest, $actor);

        return $contest;
    }

    /**
     * Whatever the organiser didn't set: a schedule starting tomorrow, and the usual entries, format and
     * criteria for the kind (a jam: links, teams of three, judges and community, Fun/Theme/Polish).
     */
    public function fillDefaults(Contest $contest, User $actor): void
    {
        $jam = $contest->kind === 'jam';
        $opens = Carbon::now()->addDay()->startOfHour();
        $defaults = [
            'user_id' => $actor->id,
            'opens_at' => $opens,
            'submissions_close_at' => $opens->copy()->addDays($jam ? 2 : 7),
            'judging_close_at' => $opens->copy()->addDays($jam ? 7 : 14),
            'entry_types' => $jam ? 'link' : 'discussion',
            'team_size' => $jam ? 3 : 1,
            'format' => $jam ? 'mixed' : 'community',
            'provisional_hours' => $jam ? 48 : 0,
            // A contest takes discussions by default, and a discussion shows its author: nothing to hide.
            'hide_entrants' => $jam,
        ];
        foreach ($defaults as $key => $value) {
            if ($contest->getAttribute($key) === null) {
                $contest->setAttribute($key, $value);
            }
        }
        if (! isset($this->criteria[$contest])) {
            $this->setCriteria($contest, $jam
                ? [['name' => $this->translator->trans('ernestdefoe-rosette.api.jam_criteria.fun'), 'weight' => 40], ['name' => $this->translator->trans('ernestdefoe-rosette.api.jam_criteria.theme'), 'weight' => 30], ['name' => $this->translator->trans('ernestdefoe-rosette.api.jam_criteria.polish'), 'weight' => 30]]
                : [['name' => $this->translator->trans('ernestdefoe-rosette.api.default_criterion'), 'weight' => 100]]);
        }
    }

    /** @param list<array{id?: int, name: string, description?: string|null, weight: int}> $criteria */
    public function setCriteria(Contest $contest, array $criteria): void
    {
        $this->criteria[$contest] = $criteria;
    }

    /** @param list<int> $userIds */
    public function setJudges(Contest $contest, array $userIds): void
    {
        // Only members who exist, so "no judges" can't hide behind ids that will never be saved.
        $this->judges[$contest] = Ids::list(User::query()->whereIn('id', array_values(array_unique($userIds)))->pluck('id'));
    }

    /** Before saving: the whole contest must make sense, not just each field. */
    public function validate(Contest $contest, User $actor): void
    {
        $this->guardScoring($contest, $actor);

        $errors = array_filter([
            'schedule' => $this->scheduleError($contest),
            'criteria' => $this->criteriaError($contest),
            'judges' => $this->judgesError($contest),
            'entryTypes' => $this->typesError($contest),
            'hideEntrants' => $this->hidingError($contest),
        ], fn (?string $e): bool => $e !== null);

        if ($errors !== []) {
            throw new ValidationException(array_map(fn (string $key): string => $this->translator->trans('ernestdefoe-rosette.api.invalid.'.$key), $errors));
        }
    }

    /** After saving: criteria and judges, in one transaction with nothing else. */
    public function saveLists(Contest $contest): void
    {
        $criteria = $this->criteria[$contest] ?? null;
        $judges = $this->judges[$contest] ?? null;
        if ($criteria === null && $judges === null) {
            return;
        }

        $this->db->transaction(function () use ($contest, $criteria, $judges) {
            if ($criteria !== null) {
                $this->writeCriteria($contest, $criteria);
            }
            if ($judges !== null) {
                $contest->judges()->sync($judges);
            }
        });
        unset($this->criteria[$contest], $this->judges[$contest]);
        $contest->unsetRelation('criteria');
        $contest->unsetRelation('judges');
    }

    public function audit(Contest $contest, User $actor, string $action, ?int $entryId = null, ?int $targetUserId = null, ?string $reason = null): void
    {
        $row = new AuditEntry();
        $row->contest_id = $contest->id;
        $row->user_id = $actor->id;
        $row->action = $action;
        $row->entry_id = $entryId;
        $row->target_user_id = $targetUserId;
        $row->reason = $reason !== null ? mb_substr($reason, 0, 200) : null;
        $row->created_at = Carbon::now();
        $row->save();
    }

    /** @param list<array{id?: int, name: string, description?: string|null, weight: int}> $criteria */
    private function writeCriteria(Contest $contest, array $criteria): void
    {
        $kept = [];
        foreach ($criteria as $position => $item) {
            $criterion = isset($item['id']) ? Criterion::query()->where('contest_id', $contest->id)->find($item['id']) : null;
            $criterion ??= new Criterion();
            $criterion->contest_id = $contest->id;
            $criterion->name = $item['name'];
            $criterion->description = $item['description'] ?? null;
            $criterion->weight = $item['weight'];
            $criterion->position = $position;
            $criterion->save();
            $kept[] = $criterion->id;
        }
        Criterion::query()->where('contest_id', $contest->id)->whereNotIn('id', $kept)->delete();
    }

    /**
     * Once judging has begun (or anyone has rated), the scoring rules stay as they were, except for a
     * manager, whose change is audited.
     */
    private function guardScoring(Contest $contest, User $actor): void
    {
        // Judges decide results too: changing them once judging has begun is locked and audited like the criteria.
        $changed = $contest->isDirty(self::SCORING) || isset($this->criteria[$contest]) || $this->judgesChanged($contest);
        $started = $this->started($contest);
        if (! $started || ! $changed) {
            return;
        }
        if (! $actor->hasPermission('rosette.manage')) {
            throw new ValidationException(['criteria' => $this->translator->trans('ernestdefoe-rosette.api.invalid.locked')]);
        }
        $this->audit($contest, $actor, 'scoring_changed');
    }

    private function judgesChanged(Contest $contest): bool
    {
        if (! isset($this->judges[$contest])) {
            return false;
        }
        $now = Ids::list($contest->judges()->pluck('users.id'));
        $next = $this->judges[$contest];
        sort($now);
        sort($next);

        return $now !== $next;
    }

    /**
     * Whether judging had started before this save, read from the stored values: a PATCH that also
     * unpublishes the contest or moves its dates can't talk its way past the lock.
     */
    private function started(Contest $contest): bool
    {
        if (! $contest->exists) {
            return false;
        }
        $stored = new Contest();
        $stored->setRawAttributes($contest->getRawOriginal());

        return $stored->results_at !== null || $stored->judging_notified_at !== null
            || in_array($stored->phase(), [Phase::Judging, Phase::Provisional, Phase::Final], true);
    }

    private function scheduleError(Contest $contest): ?string
    {
        // Once results exist, the schedule stays: reopening judging would leave the placings (and prizes) stale.
        if ($contest->exists && $contest->getRawOriginal('results_at') !== null && $contest->isDirty(self::SCHEDULE)) {
            return 'schedule_locked';
        }

        $ordered = $contest->opens_at->lt($contest->submissions_close_at)
            && $contest->graceEndsAt()->lte($contest->judging_close_at);

        return $ordered ? null : 'schedule';
    }

    private function criteriaError(Contest $contest): ?string
    {
        $criteria = $this->criteria[$contest] ?? $contest->criteria->map(fn (Criterion $c): array => ['name' => $c->name, 'weight' => $c->weight])->all();
        $total = array_sum(array_column($criteria, 'weight'));

        return count($criteria) >= 1 && count($criteria) <= 8 && $total === 100 ? null : 'criteria';
    }

    private function judgesError(Contest $contest): ?string
    {
        if ($contest->format === 'community' || $contest->published_at === null) {
            return null;
        }
        $count = isset($this->judges[$contest]) ? count($this->judges[$contest]) : $contest->judges()->count();

        return $count > 0 ? null : 'judges';
    }

    /** A discussion or a Garage build always shows who made it, so a contest that takes them can't promise to hide entrants. */
    private function hidingError(Contest $contest): ?string
    {
        $shows = array_filter($contest->entryTypes(), fn (EntryType $t): bool => $t === EntryType::Discussion || $t === EntryType::Build);

        return $contest->hide_entrants && $shows !== [] ? 'hide_entrants' : null;
    }

    private function typesError(Contest $contest): ?string
    {
        $types = $contest->entryTypes();
        foreach ($types as $type) {
            if (($type === EntryType::File && ! $this->features->upload) || ($type === EntryType::Build && ! $this->features->garage)) {
                return 'entryTypes';
            }
        }

        return $types === [] ? 'entryTypes' : null;
    }
}
