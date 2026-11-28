<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Carbon\Carbon;
use ErnestDefoe\Rosette\Enum\EntryType;
use Flarum\Database\AbstractModel;
use Flarum\Database\ScopeVisibilityTrait;
use Flarum\Discussion\Discussion;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $contest_id
 * @property int|null $user_id
 * @property int|null $slot
 * @property EntryType $type
 * @property int|null $discussion_id
 * @property string|null $url
 * @property string|null $source_url
 * @property int|null $upload_id
 * @property int|null $build_id
 * @property string $title
 * @property string|null $description
 * @property string|null $cover
 * @property bool $late
 * @property Carbon|null $approved_at
 * @property Carbon|null $disqualified_at
 * @property string|null $disqualify_reason
 * @property int|null $placement
 * @property float|null $score
 * @property float|null $judge_score
 * @property float|null $community_score
 * @property array<string, float>|null $criteria_scores
 * @property int $rater_count
 * @property string|null $ip_hash
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Contest $contest
 * @property User|null $user
 * @property Discussion|null $discussion
 * @property \Illuminate\Database\Eloquent\Collection<int, EntryMember> $members
 * @property \Illuminate\Database\Eloquent\Collection<int, Rating> $ratings
 * @property \Illuminate\Database\Eloquent\Collection<int, Vote> $votes
 * @property \Illuminate\Database\Eloquent\Collection<int, View> $views
 * @property \Illuminate\Database\Eloquent\Collection<int, Note> $notes
 * @property \Illuminate\Database\Eloquent\Collection<int, Award> $awards
 */
class Entry extends AbstractModel
{
    use ScopeVisibilityTrait;

    protected $table = 'rosette_entries';

    protected $casts = [
        'id' => 'integer',
        'contest_id' => 'integer',
        'user_id' => 'integer',
        'slot' => 'integer',
        'type' => EntryType::class,
        'discussion_id' => 'integer',
        'upload_id' => 'integer',
        'build_id' => 'integer',
        'late' => 'boolean',
        'approved_at' => 'datetime',
        'disqualified_at' => 'datetime',
        'placement' => 'integer',
        'score' => 'float',
        'judge_score' => 'float',
        'community_score' => 'float',
        'criteria_scores' => 'array',
        'rater_count' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /** Shown to voters: approved (or the contest doesn't moderate) and not disqualified. */
    public function isLive(): bool
    {
        return $this->approved_at !== null && $this->disqualified_at === null;
    }

    /**
     * The owner and every team mate who accepted. Reads the loaded `members` relation.
     *
     * @return list<int>
     */
    public function teamIds(): array
    {
        $ids = $this->user_id !== null ? [$this->user_id] : [];
        foreach ($this->relationLoaded('acceptedMembers') ? $this->acceptedMembers : $this->members as $member) {
            if ($member->status === EntryMember::ACCEPTED) {
                $ids[] = $member->user_id;
            }
        }

        return $ids;
    }

    /** @return BelongsTo<Contest, $this> */
    public function contest(): BelongsTo
    {
        return $this->belongsTo(Contest::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Discussion, $this> */
    public function discussion(): BelongsTo
    {
        return $this->belongsTo(Discussion::class);
    }

    /** @return HasMany<EntryMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(EntryMember::class)->orderBy('rosette_entry_members.id');
    }

    /**
     * Team mates who accepted. Loading this one instead of `members` leaves pending invitations out; teamIds()
     * reads whichever is loaded.
     *
     * @return HasMany<EntryMember, $this>
     */
    public function acceptedMembers(): HasMany
    {
        return $this->hasMany(EntryMember::class)->where('rosette_entry_members.status', EntryMember::ACCEPTED);
    }

    /** @return HasMany<Rating, $this> */
    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }

    /** @return HasMany<Vote, $this> */
    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    /** @return HasMany<View, $this> */
    public function views(): HasMany
    {
        return $this->hasMany(View::class);
    }

    /** @return HasMany<Note, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    /** @return HasMany<Award, $this> */
    public function awards(): HasMany
    {
        return $this->hasMany(Award::class);
    }

    /**
     * The entry with everything a page of entries shows, loaded once for the whole page: the contest and
     * its criteria, the team, the awards, and the viewer's own ratings, vote and "opened" mark.
     *
     * @param \Illuminate\Database\Eloquent\Builder<self> $query
     */
    public static function withViewer(\Illuminate\Database\Eloquent\Builder $query, User $actor): void
    {
        $mine = fn (\Illuminate\Database\Eloquent\Relations\Relation $q) => $q->where('user_id', $actor->isGuest() ? 0 : $actor->id);
        $query->with(['contest.criteria', 'members.user', 'user', 'awards', 'ratings' => $mine, 'votes' => $mine, 'views' => $mine, 'notes' => $mine]);
    }
}
