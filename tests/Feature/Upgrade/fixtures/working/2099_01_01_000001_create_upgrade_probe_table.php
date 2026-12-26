<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('upgrade_probe', fn (Blueprint $table) => $table->id());
        DB::table('upgrade_probe')->insert(['id' => 1]);
        DB::statement('select pg_sleep(1)');
    }
};
