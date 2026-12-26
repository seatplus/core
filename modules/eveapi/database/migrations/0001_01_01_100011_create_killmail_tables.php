<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('killmails', function (Blueprint $table) {
            $table->unsignedBigInteger('killmail_id')->primary();
            $table->string('killmail_hash')->index();
            $table->foreignId('solar_system_id');
            $table->foreignId('victim_character_id')->nullable();
            $table->foreignId('victim_corporation_id')->nullable();
            $table->foreignId('ship_type_id');
            $table->boolean('complete')->default(false);
            $table->timestamps();
            $table->foreignId('victim_alliance_id')->nullable();
            $table->foreignId('victim_faction_id')->nullable();
            $table->unsignedBigInteger('damage_taken')->default(0);

            $table->unique(['killmail_id', 'killmail_hash']);
        });

        Schema::create('killmail_attackers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('killmail_id')->constrained('killmails', 'killmail_id');
            $table->foreignId('character_id')->nullable();
            $table->foreignId('corporation_id')->nullable();
            $table->foreignId('alliance_id')->nullable();
            $table->foreignId('ship_type_id')->nullable();
            $table->foreignId('weapon_type_id')->nullable();
            $table->unsignedBigInteger('damage_done');
            $table->boolean('final_blow')->default(false);
            $table->timestamps();
        });

        Schema::create('killmail_items', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('location_id')->index();
            $table->string('location_flag');
            $table->unsignedBigInteger('quantity');
            $table->foreignId('type_id');
            $table->double('price')->default(0.0);
            $table->integer('singleton')->default(0);
            $table->boolean('dropped')->default(false);
            $table->boolean('destroyed')->default(false);
            $table->timestamps();
        });
    }
};
