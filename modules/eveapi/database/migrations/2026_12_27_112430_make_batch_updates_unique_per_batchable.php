<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $lastStarted = DB::table('batch_updates')
            ->selectRaw('distinct on (batchable_type, batchable_id) id')
            ->orderBy('batchable_type')
            ->orderBy('batchable_id')
            ->orderByRaw('started_at desc nulls last')
            ->orderByDesc('id');

        // Parallel jobs could create duplicates, which the unique index would reject.
        DB::table('batch_updates')->whereNotIn('id', $lastStarted)->delete();

        Schema::table('batch_updates', function (Blueprint $table) {
            $table->dropIndex(['batchable_type', 'batchable_id']);
            $table->unique(['batchable_type', 'batchable_id']);
        });
    }
};
