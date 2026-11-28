<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

// Team mates besides the entry's owner (rosette_entries.user_id): invited, then accepted.
return Migration::createTable('rosette_entry_members', function (Blueprint $table) {
    $table->increments('id');
    $table->unsignedInteger('entry_id');
    $table->unsignedInteger('user_id');
    $table->string('status', 10)->default('invited');
    // Numbered seats, unique per entry: two invitations racing for the last seat can't both take it.
    $table->unsignedTinyInteger('seat');
    $table->dateTime('created_at')->nullable();
    $table->dateTime('accepted_at')->nullable();

    $table->unique(['entry_id', 'user_id']);
    $table->unique(['entry_id', 'seat']);
    $table->index('user_id');
    $table->foreign('entry_id')->references('id')->on('rosette_entries')->cascadeOnDelete();
    $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
});
