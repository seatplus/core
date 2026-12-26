<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('universe_categories', function (Blueprint $table) {
            $table->bigInteger('category_id')->primary();
            $table->string('name');
            $table->boolean('published');
            $table->timestamps();
            $table->string('name_normalized')->storedAs("regexp_replace(name, '[^A-Za-z0-9]', '', 'g')")->index();
        });

        Schema::create('universe_groups', function (Blueprint $table) {
            $table->bigInteger('group_id')->primary();
            $table->bigInteger('category_id');
            $table->string('name');
            $table->boolean('published');
            $table->timestamps();
            $table->string('name_normalized')->storedAs("regexp_replace(name, '[^A-Za-z0-9]', '', 'g')")->index();

            $table->index('group_id');
        });

        Schema::create('universe_types', function (Blueprint $table) {
            $table->bigInteger('type_id')->primary();
            $table->bigInteger('group_id');
            $table->string('name');
            $table->longText('description');
            $table->boolean('published');
            $table->double('capacity')->nullable();
            $table->bigInteger('graphic_id')->nullable();
            $table->bigInteger('icon_id')->nullable();
            $table->bigInteger('market_group_id')->nullable();
            $table->double('mass')->nullable();
            $table->double('packaged_volume')->nullable();
            $table->bigInteger('portion_size')->nullable();
            $table->double('radius')->nullable();
            $table->double('volume')->nullable();
            $table->timestamps();
            $table->string('name_normalized')->storedAs("regexp_replace(name, '[^A-Za-z0-9]', '', 'g')")->index();

            $table->index(['group_id', 'type_id']);
        });

        Schema::create('universe_regions', function (Blueprint $table) {
            $table->bigInteger('region_id')->primary();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('universe_constellations', function (Blueprint $table) {
            $table->bigInteger('constellation_id')->primary();
            $table->bigInteger('region_id')->index();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('universe_systems', function (Blueprint $table) {
            $table->bigInteger('system_id')->primary();
            $table->bigInteger('constellation_id')->index();
            $table->string('name');
            $table->string('security_class')->nullable();
            $table->double('security_status');
            $table->timestamps();
        });

        Schema::create('universe_stations', function (Blueprint $table) {
            $table->bigInteger('station_id')->primary();
            $table->string('name');
            $table->double('max_dockable_ship_volume');
            $table->double('office_rental_cost');
            $table->bigInteger('owner_id')->nullable();
            $table->bigInteger('race_id')->nullable();
            $table->bigInteger('system_id')->index();
            $table->bigInteger('type_id');
            $table->double('reprocessing_efficiency');
            $table->double('reprocessing_stations_take');
            $table->timestamps();
        });

        Schema::create('universe_structures', function (Blueprint $table) {
            $table->bigInteger('structure_id')->primary();
            $table->string('name');
            $table->bigInteger('owner_id');
            $table->bigInteger('solar_system_id')->index();
            $table->bigInteger('type_id')->nullable();
            $table->timestamps();
        });

        Schema::create('universe_locations', function (Blueprint $table) {
            $table->bigInteger('location_id')->primary();
            $table->bigInteger('locatable_id')->nullable();
            $table->string('locatable_type')->nullable();
            $table->timestamps();
        });

        Schema::create('location_refresh_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('location_id')->index();
            $table->unsignedBigInteger('character_id');
            $table->boolean('resolved')->default(false);
            $table->integer('attempts')->default(0);
            $table->timestamps();
        });
    }
};
