<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Named to run first, because an aborted first install is recognised by this table.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seatplus_installation', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('current_version')->nullable();
            $table->string('previous_version')->nullable();
            $table->string('pre_upgraded_to')->nullable();
            $table->jsonb('completed_tasks')->default('[]');
            $table->timestamps();
        });
    }
};
