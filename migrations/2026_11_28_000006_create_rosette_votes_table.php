<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

// Shutter's ballot: one vote per entry, and a member's votes take numbered slots, so the vote
// limit holds under racing requests on every database without a lock.
return Migration::createTable('rosette_votes', function (Blueprint $table) {
    $table->increments('id');
    $table->unsignedInteger('contest_id');
    $table->unsignedInteger('entry_id');
    $table->unsignedInteger('user_id');
    $table->unsignedTinyInteger('slot');
    $table->char('ip_hash', 16)->nullable();
    $table->dateTime('voided_at')->nullable();
    $table->dateTime('created_at')->nullable();

    $table->unique(['entry_id', 'user_id']);
    $table->unique(['contest_id', 'user_id', 'slot']);
    $table->index('user_id');
    $table->foreign('contest_id')->references('id')->on('rosette_contests')->cascadeOnDelete();
    $table->foreign('entry_id')->references('id')->on('rosette_entries')->cascadeOnDelete();
    $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
});
