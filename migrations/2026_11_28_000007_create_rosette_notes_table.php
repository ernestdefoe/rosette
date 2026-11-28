<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

// A note to the team from someone who rated their entry; the team sees it once results are out.
return Migration::createTable('rosette_notes', function (Blueprint $table) {
    $table->increments('id');
    $table->unsignedInteger('entry_id');
    $table->unsignedInteger('user_id');
    $table->text('body');
    $table->boolean('is_judge')->default(false);
    $table->timestamps();

    $table->unique(['entry_id', 'user_id']);
    $table->index('user_id');
    $table->foreign('entry_id')->references('id')->on('rosette_entries')->cascadeOnDelete();
    $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
});
