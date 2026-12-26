<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // No 5.x installation exists, and a plaintext token without scopes is useless: users log in again.
        DB::table('refresh_tokens')->delete();

        Schema::table('refresh_tokens', function (Blueprint $table) {
            $table->dropColumn(['token', 'expires_on']);
            $table->text('refresh_token')->change();
            $table->jsonb('scopes');
            $table->index('scopes', algorithm: 'gin');
        });
    }
};
