<?php

declare(strict_types=1);

use Flarum\Database\Migration;

// The key for network hashes (vote-ring flags). Addresses themselves are never stored.
return Migration::addSettings([
    'ernestdefoe-rosette.secret' => bin2hex(random_bytes(32)),
]);
