<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

// A contest belongs to one discussion and is exactly as visible as it. Phases are never stored:
// they are read from the schedule columns (see Contest::phase()).
return Migration::createTable('rosette_contests', function (Blueprint $table) {
    $table->increments('id');
    $table->unsignedInteger('discussion_id')->unique();
    $table->unsignedInteger('user_id')->nullable();
    $table->string('kind', 10)->default('contest');
    $table->dateTime('published_at')->nullable();
    $table->string('theme', 120)->nullable();

    $table->dateTime('opens_at');
    $table->dateTime('submissions_close_at');
    $table->unsignedSmallInteger('grace_minutes')->default(0);
    $table->dateTime('judging_close_at');
    $table->unsignedSmallInteger('provisional_hours')->default(0);

    $table->string('entry_types', 40)->default('link');
    $table->unsignedTinyInteger('team_size')->default(1);
    $table->unsignedTinyInteger('entries_per_member')->default(1);
    $table->text('link_hosts')->nullable();
    $table->unsignedInteger('entry_tag_id')->nullable();
    $table->unsignedSmallInteger('file_max_mb')->default(50);
    $table->boolean('moderate_entries')->default(false);

    $table->string('format', 10)->default('community');
    $table->string('community_style', 10)->default('ratings');
    $table->unsignedTinyInteger('votes_per_member')->default(3);
    $table->unsignedTinyInteger('judge_weight')->default(60);
    $table->unsignedTinyInteger('scale')->default(5);
    $table->boolean('normalize')->default(true);
    $table->unsignedSmallInteger('min_ratings')->default(5);
    $table->boolean('trim_outliers')->default(true);
    $table->boolean('category_awards')->default(true);

    $table->boolean('hide_entrants')->default(true);
    $table->boolean('require_open')->default(true);
    $table->boolean('least_rated_first')->default(true);
    $table->boolean('live_counts')->default(false);
    $table->unsignedSmallInteger('voter_min_days')->default(0);
    $table->unsignedSmallInteger('voter_min_posts')->default(0);
    $table->unsignedTinyInteger('voter_min_trust')->nullable();
    $table->text('enter_group_ids')->nullable();
    $table->text('vote_group_ids')->nullable();

    $table->unsignedInteger('reward_badge_id')->nullable();
    $table->string('reward_points', 40)->nullable();

    $table->unsignedInteger('entry_count')->default(0);
    $table->dateTime('judging_notified_at')->nullable();
    $table->dateTime('deciding_at')->nullable();
    $table->dateTime('results_at')->nullable();
    $table->dateTime('final_at')->nullable();
    $table->timestamps();

    $table->index('judging_close_at');
    $table->foreign('discussion_id')->references('id')->on('discussions')->cascadeOnDelete();
    $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
});
