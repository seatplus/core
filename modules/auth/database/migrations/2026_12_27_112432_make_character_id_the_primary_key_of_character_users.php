<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('character_users', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'character_id']);
            $table->primary('character_id');
            $table->index('user_id');
        });
    }
};
