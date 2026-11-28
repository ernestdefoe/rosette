<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

// Category awards (best on a criterion, written with the results) and honorable mentions
// (criterion_id null, given by the organiser).
return Migration::createTable('rosette_awards', function (Blueprint $table) {
    $table->increments('id');
    $table->unsignedInteger('contest_id');
    $table->unsignedInteger('entry_id');
    $table->unsignedInteger('criterion_id')->nullable();
    $table->string('label', 60)->nullable();
    $table->dateTime('created_at')->nullable();

    $table->index('contest_id');
    // One award per entry and criterion, however many times results are written.
    $table->unique(['entry_id', 'criterion_id']);
    $table->foreign('contest_id')->references('id')->on('rosette_contests')->cascadeOnDelete();
    $table->foreign('entry_id')->references('id')->on('rosette_entries')->cascadeOnDelete();
    $table->foreign('criterion_id')->references('id')->on('rosette_criteria')->cascadeOnDelete();
});
