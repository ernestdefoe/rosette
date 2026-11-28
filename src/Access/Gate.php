<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Access;

use Carbon\Carbon;
use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Entry;
use ErnestDefoe\Rosette\Ids;
use ErnestDefoe\Rosette\Enum\Phase;
use ErnestDefoe\Rosette\View;
use Flarum\Group\Group;
use Flarum\User\User;
use WeakMap;

/**
 * Who may do what in one contest. Every refusal is a key under `ernestdefoe-rosette.api.refused.*`,
 * so the page can say in one plain sentence why a button is missing.
 *
 * Judges score instead of rating: in a judged or mixed contest a judge's scores are judges' scores,
 * they skip the voter requirements, and they can't enter.
 */
class Gate
{
    /** @var WeakMap<Contest, array<int, bool>> judge ids per contest, loaded once */
    private WeakMap $judges;

    /** @var WeakMap<User, int|null> trust levels, read once per member */
    private WeakMap $levels;

    public function __construct(private readonly TrustLevel $trust)
    {
        $this->judges = new WeakMap();
        $this->levels = new WeakMap();
    }

    public function canRun(User $actor): bool
    {
        return $actor->hasPermission('rosette.run') || $actor->hasPermission('rosette.manage');
    }

    public function canEdit(User $actor, Contest $contest): bool
    {
        return $actor->hasPermission('rosette.manage')
            || (! $actor->isGuest() && $contest->user_id === $actor->id && $actor->hasPermission('rosette.run'));
    }

    public function isJudge(User $actor, Contest $contest): bool
    {
        if ($actor->isGuest() || $contest->format === 'community') {
            return false;
        }
        if (! isset($this->judges[$contest])) {
            $this->judges[$contest] = array_fill_keys(Ids::list($contest->judges()->pluck('users.id')), true);
        }

        return isset($this->judges[$contest][$actor->id]);
    }

    /** Why the actor can't enter now, or null. */
    public function enterRefusal(User $actor, Contest $contest): ?string
    {
        return match (true) {
            $actor->isGuest() => 'guest',
            ! $actor->hasPermission('rosette.enter') => 'permission',
            ! $contest->phase()->takesEntries() => 'closed',
            ! $this->inGroups($actor, $contest->enterGroupIds()) => 'groups',
            $this->isJudge($actor, $contest) => 'judge',
            default => null,
        };
    }

    /** Why the actor can't rate or vote on anything in this contest now, or null. */
    public function rateRefusal(User $actor, Contest $contest): ?string
    {
        if ($actor->isGuest()) {
            return 'guest';
        }
        if ($contest->phase() !== Phase::Judging) {
            return 'not_judging';
        }
        if ($this->isJudge($actor, $contest)) {
            return null;
        }
        if ($contest->format === 'judges') {
            return 'judges_only';
        }

        return $this->voterRefusal($actor, $contest);
    }

    /** Why the actor can't rate or vote on this entry, or null. */
    public function entryRefusal(User $actor, Entry $entry, ?bool $opened = null): ?string
    {
        $contest = $entry->contest;
        $refusal = $this->rateRefusal($actor, $contest);
        if ($refusal !== null) {
            return $refusal;
        }
        if (in_array($actor->id, $entry->teamIds(), true)) {
            return 'own';
        }
        if (! $entry->isLive()) {
            return 'not_live';
        }
        $opened ??= View::query()->where('entry_id', $entry->id)->where('user_id', $actor->id)->exists();
        if ($contest->require_open && ! $this->isJudge($actor, $contest) && ! $opened) {
            return 'not_opened';
        }

        return null;
    }

    private function voterRefusal(User $actor, Contest $contest): ?string
    {
        if (! $actor->hasPermission('rosette.rate')) {
            return 'permission';
        }
        if (! $this->inGroups($actor, $contest->voteGroupIds())) {
            return 'groups';
        }
        if ($contest->voter_min_days > 0 && ($actor->joined_at === null || $actor->joined_at->gt(Carbon::now()->subDays($contest->voter_min_days)))) {
            return 'age';
        }
        if ($contest->voter_min_posts > 0 && (int) $actor->comment_count < $contest->voter_min_posts) {
            return 'posts';
        }
        if ($contest->voter_min_trust !== null && ! isset($this->levels[$actor])) {
            $this->levels[$actor] = $this->trust->of($actor);
        }
        $level = $contest->voter_min_trust !== null ? $this->levels[$actor] ?? null : null;
        if ($level !== null && $level < $contest->voter_min_trust) {
            return 'trust';
        }

        return null;
    }

    /** @param list<int> $groupIds empty = everyone */
    private function inGroups(User $actor, array $groupIds): bool
    {
        if ($groupIds === [] || $actor->isAdmin()) {
            return true;
        }
        $mine = Ids::list($actor->groups->pluck('id'));
        if (! $actor->isGuest() && $actor->is_email_confirmed) {
            $mine[] = Group::MEMBER_ID;
        }

        return array_intersect($groupIds, $mine) !== [];
    }
}
