<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_memberships', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('role_id');
            $table->morphs('entity');
            $table->boolean('can_moderate')->default(false);
            $table->string('status')->nullable();
            $table->timestamps();

            $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
        });

        Schema::create('affiliations', function (Blueprint $table) {
            $table->unsignedInteger('role_id');
            $table->bigInteger('affiliatable_id');
            $table->string('affiliatable_type');
            $table->enum('type', ['allowed', 'inverse', 'forbidden']);
            $table->timestamps();

            $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
            $table->index(['role_id', 'affiliatable_type', 'affiliatable_id'], 'affiliations_resolver_index');
        });
    }
};
