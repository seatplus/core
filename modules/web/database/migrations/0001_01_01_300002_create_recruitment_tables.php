<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('watchlistables', function (Blueprint $table) {
            $table->foreignId('corporation_id')->constrained('corporation_infos', 'corporation_id')->cascadeOnDelete();
            $table->morphs('watchlistable');
            $table->timestamps();
        });

        Schema::create('enlistment_review_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('corporation_id')->constrained('enlistments', 'corporation_id')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->string('label');
            $table->timestamps();

            $table->unique(['corporation_id', 'position']);
        });

        Schema::create('application_round_reviews', function (Blueprint $table) {
            $table->id();
            $table->uuid('application_id')->index();
            $table->unsignedInteger('position');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->nullableMorphs('causer');
            $table->enum('decision', ['accepted', 'rejected']);
            $table->text('comment')->nullable();
            $table->timestamps();
        });

        Schema::create('application_group_members', function (Blueprint $table) {
            $table->id();
            $table->uuid('group_id')->index();
            $table->uuid('application_id')->unique();
            $table->timestamps();
        });

        Schema::create('employments', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject');
            $table->unsignedBigInteger('corporation_id');
            $table->uuid('application_id')->nullable();
            $table->enum('status', ['active', 'suspended', 'alumni'])->default('active');
            $table->timestamp('hired_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['corporation_id', 'status']);
        });
    }
};
