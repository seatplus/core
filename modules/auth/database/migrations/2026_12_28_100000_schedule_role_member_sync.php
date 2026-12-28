<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $job = 'Seatplus\Auth\Jobs\RoleMemberSync';

        // An admin may already have scheduled the job with an own interval.
        if (DB::table('schedules')->where('job', $job)->exists()) {
            return;
        }

        DB::table('schedules')->insert([
            'job' => $job,
            'expression' => '0 * * * *',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
