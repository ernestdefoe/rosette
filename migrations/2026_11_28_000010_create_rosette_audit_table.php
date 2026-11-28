<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

// What organisers did: voids and restores, approvals and disqualifications, changes to scoring after judging began.
return Migration::createTable('rosette_audit', function (Blueprint $table) {
    $table->increments('id');
    $table->unsignedInteger('contest_id');
    $table->unsignedInteger('user_id')->nullable();
    $table->string('action', 30);
    $table->unsignedInteger('entry_id')->nullable();
    $table->unsignedInteger('target_user_id')->nullable();
    $table->string('reason', 200)->nullable();
    $table->dateTime('created_at')->nullable();

    $table->index('contest_id');
    $table->foreign('contest_id')->references('id')->on('rosette_contests')->cascadeOnDelete();
    $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
});
