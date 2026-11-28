<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Flarum\Database\AbstractModel;

/**
 * @property int $id
 * @property int $contest_id
 * @property string $name
 * @property string|null $description
 * @property int $weight
 * @property int $position
 */
class Criterion extends AbstractModel
{
    protected $table = 'rosette_criteria';

    public $timestamps = false;

    protected $casts = ['id' => 'integer', 'contest_id' => 'integer', 'weight' => 'integer', 'position' => 'integer'];
}
