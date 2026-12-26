<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('character_infos', function (Blueprint $table) {
            $table->bigInteger('character_id')->primary();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('birthday');
            $table->string('gender');
            $table->integer('race_id');
            $table->integer('bloodline_id');
            $table->double('security_status')->nullable();
            $table->integer('faction_id')->nullable();
            $table->string('title')->nullable();
            $table->timestamps();
            $table->unsignedBigInteger('total_sp')->nullable();
            $table->unsignedBigInteger('unallocated_sp')->nullable();
        });

        Schema::create('character_affiliations', function (Blueprint $table) {
            $table->bigInteger('character_id')->primary();
            $table->bigInteger('corporation_id')->index();
            $table->bigInteger('alliance_id')->nullable()->index();
            $table->bigInteger('faction_id')->nullable()->index();
            $table->timestamp('last_pulled');
            $table->timestamps();

            $table->index('character_id');
        });

        Schema::create('character_roles', function (Blueprint $table) {
            $table->bigInteger('character_id')->primary();
            $table->jsonb('roles')->nullable();
            $table->jsonb('roles_at_base')->nullable();
            $table->jsonb('roles_at_hq')->nullable();
            $table->jsonb('roles_at_other')->nullable();
            $table->timestamps();
        });

        Schema::create('corporation_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('record_id');
            $table->foreignId('character_id');
            $table->foreignId('corporation_id');
            $table->boolean('is_deleted')->nullable();
            $table->dateTime('start_date');
            $table->timestamps();

            $table->unique(['record_id', 'character_id', 'corporation_id'], 'unique_corporation_history');
        });
    }
};
