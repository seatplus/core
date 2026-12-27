<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_labels', function (Blueprint $table) {
            $table->index('contact_id');
        });

        Schema::table('contract_items', function (Blueprint $table) {
            $table->index('contract_id');
        });
    }
};
