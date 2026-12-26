<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alliance_infos', function (Blueprint $table) {
            $table->bigInteger('alliance_id')->primary();
            $table->bigInteger('creator_corporation_id');
            $table->bigInteger('creator_id');
            $table->date('date_founded');
            $table->bigInteger('executor_corporation_id')->nullable();
            $table->bigInteger('faction_id')->nullable();
            $table->string('name');
            $table->string('ticker');
            $table->timestamps();
        });

        Schema::create('corporation_infos', function (Blueprint $table) {
            $table->bigIncrements('corporation_id');
            $table->string('ticker');
            $table->string('name');
            $table->bigInteger('member_count');
            $table->bigInteger('ceo_id')->nullable();
            $table->bigInteger('creator_id')->nullable();
            $table->float('tax_rate', 10);
            $table->bigInteger('alliance_id')->nullable()->index();
            $table->dateTime('date_founded')->nullable();
            $table->text('description')->nullable();
            $table->bigInteger('faction_id')->nullable();
            $table->bigInteger('home_station_id')->nullable();
            $table->bigInteger('shares')->nullable();
            $table->string('url')->nullable();
            $table->boolean('war_eligible')->nullable();
            $table->timestamps();
        });

        Schema::create('corporation_divisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('corporation_id')->constrained('corporation_infos', 'corporation_id');
            $table->string('division_type');
            $table->integer('division_id');
            $table->text('name');
            $table->timestamps();

            $table->unique(['corporation_id', 'division_type', 'division_id'], 'unique_corporation_division');
        });

        Schema::create('corporation_member_trackings', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('corporation_id')->index();
            $table->bigInteger('character_id')->index();
            $table->dateTime('start_date')->nullable();
            $table->bigInteger('base_id')->nullable();
            $table->dateTime('logon_date')->nullable();
            $table->dateTime('logoff_date')->nullable();
            $table->bigInteger('location_id')->nullable();
            $table->bigInteger('ship_type_id')->nullable();
            $table->timestamps();

            $table->unique(['corporation_id', 'character_id']);
        });
    }
};
