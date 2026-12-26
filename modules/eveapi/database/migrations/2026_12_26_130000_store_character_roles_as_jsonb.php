<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('character_roles', function (Blueprint $table) {
            $table->jsonb('roles')->nullable()->change();
            $table->jsonb('roles_at_base')->nullable()->change();
            $table->jsonb('roles_at_hq')->nullable()->change();
            $table->jsonb('roles_at_other')->nullable()->change();
        });
    }
};
