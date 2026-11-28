<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Carbon\Carbon;
use Flarum\Database\AbstractModel;

/**
 * @property int $id
 * @property int $contest_id
 * @property int $entry_id
 * @property int $user_id
 * @property int $slot
 * @property string|null $ip_hash
 * @property Carbon|null $voided_at
 * @property Carbon|null $created_at
 */
class Vote extends AbstractModel
{
    protected $table = 'rosette_votes';

    public $timestamps = false;

    protected $casts = [
        'id' => 'integer', 'contest_id' => 'integer', 'entry_id' => 'integer', 'user_id' => 'integer',
        'slot' => 'integer', 'voided_at' => 'datetime', 'created_at' => 'datetime',
    ];
}
