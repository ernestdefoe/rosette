<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

return Migration::createTable('rosette_judges', function (Blueprint $table) {
    $table->increments('id');
    $table->unsignedInteger('contest_id');
    $table->unsignedInteger('user_id');

    $table->unique(['contest_id', 'user_id']);
    $table->index('user_id');
    $table->foreign('contest_id')->references('id')->on('rosette_contests')->cascadeOnDelete();
    $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
});
