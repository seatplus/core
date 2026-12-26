<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table) {
            $table->bigInteger('item_id')->primary();
            $table->bigInteger('assetable_id')->index();
            $table->boolean('is_blueprint_copy')->default(false);
            $table->boolean('is_singleton');
            $table->string('location_flag')->index();
            $table->bigInteger('location_id')->index();
            $table->enum('location_type', ['station', 'solar_system', 'item', 'other']);
            $table->integer('quantity');
            $table->integer('type_id');
            $table->string('name')->nullable();
            $table->timestamps();
            $table->string('assetable_type');
            $table->string('name_normalized')->storedAs("regexp_replace(COALESCE(name, ''), '[^A-Za-z0-9]', '', 'g')")->index();
            $table->string('type_name_normalized')->nullable()->index();
            $table->integer('group_id')->nullable();
            $table->string('group_name_normalized')->nullable()->index();
            $table->integer('category_id')->nullable();
            $table->string('category_name_normalized')->nullable()->index();
            $table->bigInteger('root_location_id')->nullable()->index();
            $table->bigInteger('root_item_id')->nullable()->index();

            $table->index('item_id');
            $table->index(['assetable_id', 'assetable_type'], 'character_assets_assetable_id_assetable_type_index');
        });

        // The schema keeps the names from when the table was called character_assets.
        DB::statement('ALTER TABLE assets RENAME CONSTRAINT assets_pkey TO character_assets_pkey');
        DB::statement('ALTER TABLE assets RENAME CONSTRAINT assets_location_type_check TO character_assets_location_type_check');
    }
};
