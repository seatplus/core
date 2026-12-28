<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Each run updates only a sixtieth of the characters, so a less frequent schedule would leave some out.
        DB::table('schedules')
            ->where('job', 'Seatplus\Eveapi\Jobs\Seatplus\UpdateCharacter')
            ->update(['expression' => '* * * * *', 'updated_at' => now()]);
    }
};
