<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Carbon\Carbon;
use Flarum\Database\AbstractModel;

/**
 * A member opened an entry.
 *
 * @property int $id
 * @property int $entry_id
 * @property int $user_id
 * @property Carbon|null $created_at
 */
class View extends AbstractModel
{
    protected $table = 'rosette_views';

    public $timestamps = false;

    protected $casts = ['id' => 'integer', 'entry_id' => 'integer', 'user_id' => 'integer', 'created_at' => 'datetime'];
}
