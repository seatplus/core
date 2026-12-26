<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refresh_tokens', function (Blueprint $table) {
            $table->bigInteger('character_id')->primary();
            $table->text('refresh_token');
            $table->timestamps();
            $table->softDeletes();
            $table->jsonb('scopes');

            $table->index('scopes', algorithm: 'gin');
        });

        Schema::create('sso_scopes', function (Blueprint $table) {
            $table->increments('id');
            $table->nullableMorphs('morphable');
            $table->json('selected_scopes');
            $table->timestamps();
            $table->enum('type', ['default', 'user', 'global'])->default('default');
        });
    }
};
