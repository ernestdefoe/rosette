<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Carbon\Carbon;
use ErnestDefoe\Rosette\Enum\EntryType;
use ErnestDefoe\Rosette\Enum\Phase;
use ErnestDefoe\Rosette\Scoring\Sheet;
use Flarum\Database\AbstractModel;
use Flarum\Database\ScopeVisibilityTrait;
use Flarum\Discussion\Discussion;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $discussion_id
 * @property int|null $user_id
 * @property string $kind
 * @property Carbon|null $published_at
 * @property string|null $theme
 * @property Carbon $opens_at
 * @property Carbon $submissions_close_at
 * @property int $grace_minutes
 * @property Carbon $judging_close_at
 * @property int $provisional_hours
 * @property string $entry_types
 * @property int $team_size
 * @property int $entries_per_member
 * @property string|null $link_hosts
 * @property int|null $entry_tag_id
 * @property int $file_max_mb
 * @property bool $moderate_entries
 * @property string $format
 * @property string $community_style
 * @property int $votes_per_member
 * @property int $judge_weight
 * @property int $scale
 * @property bool $normalize
 * @property int $min_ratings
 * @property bool $trim_outliers
 * @property bool $category_awards
 * @property bool $hide_entrants
 * @property bool $require_open
 * @property bool $least_rated_first
 * @property bool $live_counts
 * @property int $voter_min_days
 * @property int $voter_min_posts
 * @property int|null $voter_min_trust
 * @property string|null $enter_group_ids
 * @property string|null $vote_group_ids
 * @property int|null $reward_badge_id
 * @property string|null $reward_points
 * @property int $entry_count
 * @property Carbon|null $judging_notified_at
 * @property Carbon|null $deciding_at
 * @property Carbon|null $results_at
 * @property Carbon|null $final_at
 * @property Carbon|null $rescore_wanted_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Discussion|null $discussion
 * @property User|null $user
 * @property \Illuminate\Database\Eloquent\Collection<int, Criterion> $criteria
 * @property \Illuminate\Database\Eloquent\Collection<int, User> $judges
 */
class Contest extends AbstractModel
{
    use ScopeVisibilityTrait;

    protected $table = 'rosette_contests';

    protected $casts = [
        'id' => 'integer',
        'discussion_id' => 'integer',
        'user_id' => 'integer',
        'published_at' => 'datetime',
        'opens_at' => 'datetime',
        'submissions_close_at' => 'datetime',
        'grace_minutes' => 'integer',
        'judging_close_at' => 'datetime',
        'provisional_hours' => 'integer',
        'team_size' => 'integer',
        'entries_per_member' => 'integer',
        'entry_tag_id' => 'integer',
        'file_max_mb' => 'integer',
        'moderate_entries' => 'boolean',
        'votes_per_member' => 'integer',
        'judge_weight' => 'integer',
        'scale' => 'integer',
        'normalize' => 'boolean',
        'min_ratings' => 'integer',
        'trim_outliers' => 'boolean',
        'category_awards' => 'boolean',
        'hide_entrants' => 'boolean',
        'require_open' => 'boolean',
        'least_rated_first' => 'boolean',
        'live_counts' => 'boolean',
        'voter_min_days' => 'integer',
        'voter_min_posts' => 'integer',
        'voter_min_trust' => 'integer',
        'reward_badge_id' => 'integer',
        'entry_count' => 'integer',
        'judging_notified_at' => 'datetime',
        'deciding_at' => 'datetime',
        'results_at' => 'datetime',
        'final_at' => 'datetime',
        'rescore_wanted_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function phase(?Carbon $now = null): Phase
    {
        $now ??= Carbon::now();

        return match (true) {
            $this->published_at === null => Phase::Draft,
            $now->lt($this->opens_at) => Phase::Upcoming,
            $now->lt($this->submissions_close_at) => Phase::Submissions,
            $now->lt($this->graceEndsAt()) => Phase::Grace,
            $now->lt($this->judging_close_at) => Phase::Judging,
            $now->lt($this->finalAt()) => Phase::Provisional,
            default => Phase::Final,
        };
    }

    public function graceEndsAt(): Carbon
    {
        return $this->submissions_close_at->copy()->addMinutes($this->grace_minutes);
    }

    /** When results stop being provisional and prizes are paid. */
    public function finalAt(): Carbon
    {
        return $this->judging_close_at->copy()->addHours($this->provisional_hours);
    }

    /** @return list<EntryType> */
    public function entryTypes(): array
    {
        return array_values(array_filter(array_map(EntryType::tryFrom(...), explode(',', $this->entry_types))));
    }

    /** @return list<int> */
    public function enterGroupIds(): array
    {
        return self::ids($this->enter_group_ids);
    }

    /** @return list<int> */
    public function voteGroupIds(): array
    {
        return self::ids($this->vote_group_ids);
    }

    /** @return list<string> lower-case host names; empty = any host */
    public function linkHosts(): array
    {
        $parts = preg_split('/[\s,]+/', (string) $this->link_hosts);

        return array_values(array_filter(array_map(fn (string $h): string => strtolower(trim($h)), $parts === false ? [] : $parts), fn (string $h): bool => $h !== ''));
    }

    /** @return list<int> points for first, second and third */
    public function rewardPoints(): array
    {
        return array_slice(array_map(intval(...), array_filter(explode(',', (string) $this->reward_points), is_numeric(...))), 0, 3);
    }

    public function sheet(): Sheet
    {
        return new Sheet(
            $this->criteria->mapWithKeys(fn (Criterion $c): array => [$c->id => $c->weight])->all(),
            $this->scale,
            $this->format,
            $this->community_style,
            $this->judge_weight,
            $this->normalize,
            $this->min_ratings,
            $this->trim_outliers,
        );
    }

    /** @return BelongsTo<Discussion, $this> */
    public function discussion(): BelongsTo
    {
        return $this->belongsTo(Discussion::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Criterion, $this> */
    public function criteria(): HasMany
    {
        return $this->hasMany(Criterion::class)->orderBy('rosette_criteria.position')->orderBy('rosette_criteria.id');
    }

    /** @return HasMany<Entry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function judges(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'rosette_judges');
    }

    /** @return list<int> */
    private static function ids(?string $csv): array
    {
        return array_values(array_unique(array_map(intval(...), array_filter(explode(',', (string) $csv), is_numeric(...)))));
    }
}
