<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('main_character_id')->nullable()->unique();
            $table->boolean('active')->default(true);
            $table->dateTime('last_login')->nullable();
            $table->string('last_login_source')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->string('locale', 2)->nullable();
        });

        Schema::create('character_users', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('character_id');
            $table->string('character_owner_hash');
            $table->timestamps();

            $table->unique(['user_id', 'character_id']);
        });
    }
};
