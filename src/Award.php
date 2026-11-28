<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Carbon\Carbon;
use Flarum\Database\AbstractModel;

/**
 * Best on a criterion (criterion_id set, written with the results) or an honorable mention.
 *
 * @property int $id
 * @property int $contest_id
 * @property int $entry_id
 * @property int|null $criterion_id
 * @property string|null $label
 * @property Carbon|null $created_at
 */
class Award extends AbstractModel
{
    protected $table = 'rosette_awards';

    public $timestamps = false;

    protected $casts = ['id' => 'integer', 'contest_id' => 'integer', 'entry_id' => 'integer', 'criterion_id' => 'integer', 'created_at' => 'datetime'];
}
