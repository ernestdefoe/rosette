<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

// Who opened which entry: a contest can require it before rating.
return Migration::createTable('rosette_views', function (Blueprint $table) {
    $table->increments('id');
    $table->unsignedInteger('entry_id');
    $table->unsignedInteger('user_id');
    $table->dateTime('created_at')->nullable();

    $table->unique(['entry_id', 'user_id']);
    $table->index('user_id');
    $table->foreign('entry_id')->references('id')->on('rosette_entries')->cascadeOnDelete();
    $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
});
