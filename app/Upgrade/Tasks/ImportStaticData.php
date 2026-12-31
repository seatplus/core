<?php

namespace App\Upgrade\Tasks;

use App\Upgrade\PostUpgradeTask;
use Seatplus\Eveapi\Jobs\Seatplus\SdeImportJob;

class ImportStaticData implements PostUpgradeTask
{
    public function run(): void
    {
        SdeImportJob::dispatch();
    }
}
