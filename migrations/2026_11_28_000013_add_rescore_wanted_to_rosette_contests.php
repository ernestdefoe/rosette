<?php

declare(strict_types=1);

use Flarum\Database\Migration;

// A rescore asked for while another was running: the running one does it again before letting go,
// and results don't turn final while one is still owed.
return Migration::addColumns('rosette_contests', [
    'rescore_wanted_at' => ['dateTime', 'nullable' => true],
]);
