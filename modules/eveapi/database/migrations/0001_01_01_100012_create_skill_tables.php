<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('character_id')->constrained('character_infos', 'character_id');
            $table->unsignedInteger('active_skill_level');
            $table->unsignedInteger('skill_id');
            $table->unsignedInteger('skillpoints_in_skill');
            $table->unsignedInteger('trained_skill_level');
            $table->timestamps();

            $table->unique(['character_id', 'skill_id']);
        });

        Schema::create('skill_queues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('character_id')->constrained('character_infos', 'character_id');
            $table->unsignedInteger('finished_level');
            $table->unsignedInteger('queue_position');
            $table->unsignedBigInteger('skill_id');
            $table->dateTime('finish_date')->nullable();
            $table->unsignedBigInteger('level_end_sp')->nullable();
            $table->unsignedBigInteger('level_start_sp')->nullable();
            $table->dateTime('start_date')->nullable();
            $table->unsignedBigInteger('training_start_sp')->nullable();
            $table->timestamps();

            $table->unique(['character_id', 'skill_id', 'queue_position', 'finished_level'], 'unique_skill_queue');
            $table->unique(['character_id', 'skill_id', 'queue_position'], 'unique_skill_queue_position');
        });
    }
};
