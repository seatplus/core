<?php

namespace Acme\ExamplePlugin\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class Uninstall extends Command
{
    protected $signature = 'example-plugin:uninstall';

    protected $description = 'Remove the data of the example plugin';

    public function handle(PermissionRegistrar $permissions): int
    {
        DB::table('permissions')->where('name', 'view example plugin')->delete();
        $permissions->forgetCachedPermissions();

        return self::SUCCESS;
    }
}
