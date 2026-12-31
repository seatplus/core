<?php

use App\Upgrade\Tasks\ImportStaticData;

return [

    // Databases older than this release have to be upgraded to it first.
    'min_upgrade_from' => '5.2.0-rc.1',

    // Databases older than this release need `seatplus:pre-upgrade` from their own image first; null if no release does.
    'requires_pre_upgrade' => null,

    // Maps names such as '5.3.0-backfill-contracts' to PostUpgradeTask classes; a finished name never runs again.
    'tasks' => [
        '5.3.0-import-static-data' => ImportStaticData::class,
    ],

];
