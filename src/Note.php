<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Carbon\Carbon;
use Flarum\Database\AbstractModel;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $entry_id
 * @property int $user_id
 * @property string $body
 * @property bool $is_judge
 * @property Carbon|null $created_at
 * @property User|null $user
 */
class Note extends AbstractModel
{
    protected $table = 'rosette_notes';

    public $timestamps = true;

    protected $casts = ['id' => 'integer', 'entry_id' => 'integer', 'user_id' => 'integer', 'is_judge' => 'boolean', 'created_at' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
