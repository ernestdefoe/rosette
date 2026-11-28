<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

// One value per member, entry and criterion. Judges' scores are rows here too (is_judge).
return Migration::createTable('rosette_ratings', function (Blueprint $table) {
    $table->increments('id');
    $table->unsignedInteger('contest_id');
    $table->unsignedInteger('entry_id');
    $table->unsignedInteger('criterion_id');
    $table->unsignedInteger('user_id');
    $table->unsignedTinyInteger('value');
    $table->boolean('is_judge')->default(false);
    $table->char('ip_hash', 16)->nullable();
    $table->dateTime('voided_at')->nullable();
    $table->timestamps();

    $table->unique(['entry_id', 'criterion_id', 'user_id']);
    $table->index(['contest_id', 'user_id']);
    $table->index('user_id');
    $table->foreign('contest_id')->references('id')->on('rosette_contests')->cascadeOnDelete();
    $table->foreign('entry_id')->references('id')->on('rosette_entries')->cascadeOnDelete();
    $table->foreign('criterion_id')->references('id')->on('rosette_criteria')->cascadeOnDelete();
    $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
});
