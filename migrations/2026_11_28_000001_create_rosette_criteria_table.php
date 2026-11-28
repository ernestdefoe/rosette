<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

return Migration::createTable('rosette_criteria', function (Blueprint $table) {
    $table->increments('id');
    $table->unsignedInteger('contest_id');
    $table->string('name', 60);
    $table->string('description', 200)->nullable();
    $table->unsignedTinyInteger('weight');
    $table->unsignedTinyInteger('position')->default(0);

    $table->index(['contest_id', 'position']);
    $table->foreign('contest_id')->references('id')->on('rosette_contests')->cascadeOnDelete();
});
