<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

// (contest, owner, slot) is unique, so two requests racing to enter can never both take the last
// slot, on any database and without a lock.
return Migration::createTable('rosette_entries', function (Blueprint $table) {
    $table->increments('id');
    $table->unsignedInteger('contest_id');
    $table->unsignedInteger('user_id')->nullable();
    $table->unsignedTinyInteger('slot')->nullable();
    $table->string('type', 12);
    $table->unsignedInteger('discussion_id')->nullable();
    $table->string('url', 2000)->nullable();
    $table->string('source_url', 2000)->nullable();
    $table->unsignedInteger('upload_id')->nullable();
    $table->unsignedInteger('build_id')->nullable();
    $table->string('title', 100);
    $table->text('description')->nullable();
    $table->string('cover', 80)->nullable();
    $table->boolean('late')->default(false);
    $table->dateTime('approved_at')->nullable();
    $table->dateTime('disqualified_at')->nullable();
    $table->string('disqualify_reason', 200)->nullable();
    $table->unsignedSmallInteger('placement')->nullable();
    $table->double('score')->nullable();
    $table->double('judge_score')->nullable();
    $table->double('community_score')->nullable();
    // Each criterion's score (0–100) as JSON, written with the results: the bars and the category awards.
    $table->text('criteria_scores')->nullable();
    $table->unsignedInteger('rater_count')->default(0);
    $table->char('ip_hash', 16)->nullable();
    $table->timestamps();

    $table->unique(['contest_id', 'user_id', 'slot']);
    $table->index(['contest_id', 'placement']);
    $table->index('user_id');
    $table->index('cover');
    $table->foreign('contest_id')->references('id')->on('rosette_contests')->cascadeOnDelete();
    $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
    $table->foreign('discussion_id')->references('id')->on('discussions')->nullOnDelete();
});
