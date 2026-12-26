<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $schedules = [
            'Seatplus\Eveapi\Jobs\Seatplus\UpdateCharacter' => '*/30 * * * *',
            'Seatplus\Eveapi\Jobs\Seatplus\UpdateCorporation' => '* * * * *',
            'Seatplus\Eveapi\Jobs\Seatplus\MaintenanceJob' => '0 0 * * *',
            'Seatplus\Eveapi\Jobs\Seatplus\SdeImportJob' => '0 0 * * 0',
        ];

        foreach ($schedules as $job => $expression) {
            DB::table('schedules')->insert([
                'job' => $job,
                'expression' => $expression,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
};
