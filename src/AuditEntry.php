<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Carbon\Carbon;
use Flarum\Database\AbstractModel;

/**
 * @property int $id
 * @property int $contest_id
 * @property int|null $user_id
 * @property string $action
 * @property int|null $entry_id
 * @property int|null $target_user_id
 * @property string|null $reason
 * @property Carbon|null $created_at
 */
class AuditEntry extends AbstractModel
{
    protected $table = 'rosette_audit';

    public $timestamps = false;

    protected $casts = ['id' => 'integer', 'contest_id' => 'integer', 'user_id' => 'integer', 'entry_id' => 'integer', 'target_user_id' => 'integer', 'created_at' => 'datetime'];
}
