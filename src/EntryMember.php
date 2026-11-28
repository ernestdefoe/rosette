<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Carbon\Carbon;
use Flarum\Database\AbstractModel;
use Flarum\Database\ScopeVisibilityTrait;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A team mate on an entry, besides its owner.
 *
 * @property int $id
 * @property int $entry_id
 * @property int $user_id
 * @property string $status
 * @property int $seat
 * @property Carbon|null $created_at
 * @property Carbon|null $accepted_at
 * @property Entry $entry
 * @property User|null $user
 */
class EntryMember extends AbstractModel
{
    use ScopeVisibilityTrait;

    public const INVITED = 'invited';

    public const ACCEPTED = 'accepted';

    protected $table = 'rosette_entry_members';

    public $timestamps = false;

    protected $casts = ['id' => 'integer', 'entry_id' => 'integer', 'user_id' => 'integer', 'seat' => 'integer', 'created_at' => 'datetime', 'accepted_at' => 'datetime'];

    /** @return BelongsTo<Entry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
