<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->index(['assetable_id', 'root_location_id']);
            // Covered by the primary key and by the index above.
            $table->dropIndex('assets_item_id_index');
            $table->dropIndex('assets_assetable_id_index');
        });
    }
};
