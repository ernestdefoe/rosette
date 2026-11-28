<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Carbon\Carbon;
use Flarum\Database\AbstractModel;

/**
 * @property int $id
 * @property int $contest_id
 * @property int $entry_id
 * @property int $criterion_id
 * @property int $user_id
 * @property int $value
 * @property bool $is_judge
 * @property string|null $ip_hash
 * @property Carbon|null $voided_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Rating extends AbstractModel
{
    protected $table = 'rosette_ratings';

    public $timestamps = true;

    protected $casts = [
        'id' => 'integer', 'contest_id' => 'integer', 'entry_id' => 'integer', 'criterion_id' => 'integer',
        'user_id' => 'integer', 'value' => 'integer', 'is_judge' => 'boolean', 'voided_at' => 'datetime', 'created_at' => 'datetime', 'updated_at' => 'datetime',
    ];
}
