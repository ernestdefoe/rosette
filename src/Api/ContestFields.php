<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Api;

use Carbon\Carbon;
use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Enum\Phase;
use ErnestDefoe\Rosette\Ids;
use Flarum\Api\Context;
use Flarum\Api\Schema;

/**
 * ContestResource's fields, in groups: the schedule, entries, scoring, fair play, prizes, the contest's
 * state, what it means to the viewer, and relationships. Settings are writable by whoever runs the
 * contest; prizes only with the separate prizes permission.
 */
trait ContestFields
{
    /** @return list<Schema\Attribute> */
    private function scheduleFields(): array
    {
        return [
            // Chosen when the contest is made; changeable while it is still a draft.
            Schema\Str::make('kind')->in(['contest', 'jam'])
                ->writable(fn (Contest $c, Context $context): bool => $context->creating() || ($c->published_at === null && $this->gate->canEdit($context->getActor(), $c))),
            Schema\Boolean::make('published')
                ->get(fn (Contest $c): bool => $c->published_at !== null)
                ->writable($this->editable())
                ->set(fn (Contest $c, bool $value) => $c->published_at = $value ? ($c->published_at ?? Carbon::now()) : null),
            // The theme stays secret until submissions open, except to the people running it.
            Schema\Str::make('theme')->nullable()->maxLength(120)->writable($this->editable())
                ->visible(fn (Contest $c, Context $context): bool => self::phaseAtLeast($c, Phase::Submissions) || $this->gate->canEdit($context->getActor(), $c)),
            Schema\DateTime::make('opensAt')->property('opens_at')->writable($this->editable()),
            Schema\DateTime::make('submissionsCloseAt')->property('submissions_close_at')->writable($this->editable()),
            Schema\Integer::make('graceMinutes')->min(0)->max(1440)->writable($this->editable()),
            Schema\DateTime::make('judgingCloseAt')->property('judging_close_at')->writable($this->editable()),
            Schema\Integer::make('provisionalHours')->min(0)->max(336)->writable($this->editable()),
            Schema\Str::make('graceEndsAt')->get(fn (Contest $c): ?string => self::iso($c->graceEndsAt())),
            Schema\Str::make('finalAt')->get(fn (Contest $c): ?string => self::iso($c->finalAt())),
        ];
    }

    /** @return list<Schema\Attribute> */
    private function entryFields(): array
    {
        return [
            Schema\Arr::make('entryTypes')->writable($this->editable())
                ->get(fn (Contest $c): array => array_map(fn ($t) => $t->value, $c->entryTypes()))
                ->set(fn (Contest $c, array $value) => $c->entry_types = implode(',', array_values(array_intersect(self::types(), array_map(Ids::text(...), $value))))),
            Schema\Integer::make('teamSize')->min(1)->max(20)->writable($this->editable()),
            Schema\Integer::make('entriesPerMember')->min(1)->max(10)->writable($this->editable()),
            Schema\Str::make('linkHosts')->nullable()->maxLength(1000)->writable($this->editable()),
            Schema\Integer::make('entryTagId')->nullable()->writable($this->editable()),
            Schema\Integer::make('fileMaxMb')->min(1)->max(2048)->writable($this->editable()),
            Schema\Boolean::make('moderateEntries')->writable($this->editable()),
        ];
    }

    /** @return list<Schema\Attribute> */
    private function scoringFields(): array
    {
        return [
            Schema\Str::make('format')->in(['judges', 'community', 'mixed'])->writable($this->editable()),
            Schema\Str::make('communityStyle')->in(['ratings', 'votes'])->writable($this->editable()),
            Schema\Integer::make('votesPerMember')->min(1)->max(20)->writable($this->editable()),
            Schema\Integer::make('judgeWeight')->min(10)->max(90)->writable($this->editable()),
            Schema\Integer::make('scale')->in([5, 10])->writable($this->editable()),
            Schema\Boolean::make('normalize')->writable($this->editable()),
            Schema\Integer::make('minRatings')->min(0)->max(100)->writable($this->editable()),
            Schema\Boolean::make('trimOutliers')->writable($this->editable()),
            Schema\Boolean::make('categoryAwards')->writable($this->editable()),
            // Written as a list, read through the `criteria` relationship.
            Schema\Arr::make('criteriaInput')->visible(false)->writable($this->editable())
                ->set(fn (Contest $c, array $value) => $this->writer->setCriteria($c, self::cleanCriteria($value))),
            Schema\Arr::make('judgeIds')->visible(false)->writable($this->editable())
                ->set(fn (Contest $c, array $value) => $this->writer->setJudges($c, Ids::list($value))),
        ];
    }

    /** @return list<Schema\Attribute> */
    private function fairPlayFields(): array
    {
        $ids = fn (array $v): string => implode(',', Ids::list($v));

        return [
            Schema\Boolean::make('hideEntrants')->writable($this->editable()),
            Schema\Boolean::make('requireOpen')->writable($this->editable()),
            Schema\Boolean::make('leastRatedFirst')->writable($this->editable()),
            Schema\Boolean::make('liveCounts')->writable($this->editable()),
            Schema\Integer::make('voterMinDays')->min(0)->max(3650)->writable($this->editable()),
            Schema\Integer::make('voterMinPosts')->min(0)->max(100000)->writable($this->editable()),
            Schema\Integer::make('voterMinTrust')->nullable()->min(0)->max(10)->writable($this->editable()),
            Schema\Arr::make('enterGroupIds')->writable($this->editable())
                ->get(fn (Contest $c): array => $c->enterGroupIds())->set(fn (Contest $c, array $v) => $c->enter_group_ids = $ids($v)),
            Schema\Arr::make('voteGroupIds')->writable($this->editable())
                ->get(fn (Contest $c): array => $c->voteGroupIds())->set(fn (Contest $c, array $v) => $c->vote_group_ids = $ids($v)),
        ];
    }

    /**
     * Prizes need their own permission: an organiser can't set up a contest for a second account and pay themselves.
     *
     * @return list<Schema\Attribute>
     */
    private function prizeFields(): array
    {
        $prizes = fn (Contest $c, Context $context): bool => $context->getActor()->hasPermission('rosette.prizes');
        // Points need FoF Gamification's point-grants seam; without it they can't be paid, so they can't be set.
        $points = fn (Contest $c, Context $context): bool => $prizes($c, $context) && $this->rewards->pointsAvailable();

        return [
            Schema\Integer::make('rewardBadgeId')->nullable()->writable($prizes),
            Schema\Arr::make('rewardPoints')->writable($points)
                ->get(fn (Contest $c): array => $c->rewardPoints())
                ->set(fn (Contest $c, array $v) => $c->reward_points = $v === [] ? null : implode(',', array_slice(array_map(fn (int $n): int => max(0, $n), Ids::list($v)), 0, 3))),
        ];
    }

    /** @return list<Schema\Attribute> */
    private function stateFields(): array
    {
        return [
            Schema\Str::make('phase')->get(fn (Contest $c): string => $c->phase()->value),
            Schema\Integer::make('entryCount'),
            Schema\Str::make('resultsAt')->nullable()->get(fn (Contest $c): ?string => self::iso($c->results_at)),
            Schema\Boolean::make('isFinal')->get(fn (Contest $c): bool => $c->final_at !== null),
            Schema\DateTime::make('createdAt')->property('created_at'),
        ];
    }

    /**
     * What the contest means to the person looking. On the contest page only (Show), so a list of
     * contests costs nothing per row.
     *
     * @return list<Schema\Attribute>
     */
    private function viewerFields(): array
    {
        $show = fn (Contest $c, Context $context): bool => $context->showing() || $context->updating() || $context->creating();
        $edit = fn (Contest $c, Context $context): bool => $show($c, $context) && $this->gate->canEdit($context->getActor(), $c);

        return [
            Schema\Boolean::make('canEdit')->visible($show)->get(fn (Contest $c, Context $context): bool => $this->gate->canEdit($context->getActor(), $c)),
            Schema\Str::make('enterRefusal')->nullable()->visible($show)->get(fn (Contest $c, Context $context): ?string => $this->gate->enterRefusal($context->getActor(), $c)),
            Schema\Str::make('rateRefusal')->nullable()->visible($show)->get(fn (Contest $c, Context $context): ?string => $this->gate->rateRefusal($context->getActor(), $c)),
            Schema\Boolean::make('isJudge')->visible($show)->get(fn (Contest $c, Context $context): bool => $this->gate->isJudge($context->getActor(), $c)),
            Schema\Arr::make('mine')->visible($show)->get(fn (Contest $c, Context $context): array => $this->viewer->mine($c, $context->getActor())),
            Schema\Integer::make('pendingCount')->visible($edit)->get(fn (Contest $c): int => $c->entries()->whereNull('approved_at')->whereNull('disqualified_at')->count()),
            Schema\Arr::make('judgeProgress')->visible($edit)->get(fn (Contest $c): array => $this->viewer->judgeProgress($c)),
        ];
    }

    /** @return list<Schema\Relationship\ToOne|Schema\Relationship\ToMany> */
    private function relationships(): array
    {
        return [
            Schema\Relationship\ToOne::make('discussion')->includable()->writableOnCreate()->requiredOnCreate(),
            Schema\Relationship\ToOne::make('user')->includable(),
            Schema\Relationship\ToMany::make('criteria')->type('rosette-criteria')->includable(),
            Schema\Relationship\ToMany::make('judges')->type('users')->includable(),
        ];
    }

    /**
     * @param array<array-key, mixed> $value
     * @return list<array{id?: int, name: string, description?: string|null, weight: int}>
     */
    private static function cleanCriteria(array $value): array
    {
        $out = [];
        foreach (array_slice($value, 0, 8) as $item) {
            if (! is_array($item) || ! is_string($item['name'] ?? null) || trim($item['name']) === '') {
                continue;
            }
            $row = ['name' => mb_substr(trim($item['name']), 0, 60), 'weight' => max(0, min(100, Ids::one($item['weight'] ?? 0)))];
            if (is_string($item['description'] ?? null) && trim($item['description']) !== '') {
                $row['description'] = mb_substr(trim($item['description']), 0, 200);
            }
            if (is_numeric($item['id'] ?? null)) {
                $row['id'] = (int) $item['id'];
            }
            $out[] = $row;
        }

        return $out;
    }
}
