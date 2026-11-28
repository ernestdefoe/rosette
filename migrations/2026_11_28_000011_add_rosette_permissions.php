<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Flarum\Group\Group;

return Migration::addPermissions([
    'rosette.view' => Group::GUEST_ID,
    'rosette.enter' => Group::MEMBER_ID,
    'rosette.rate' => Group::MEMBER_ID,
    'rosette.run' => Group::MODERATOR_ID,
    'rosette.manage' => Group::MODERATOR_ID,
    'rosette.prizes' => Group::ADMINISTRATOR_ID,
]);
