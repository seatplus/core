<?php

declare(strict_types=1);

use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Web\Support\AccessControl\AssignablePermissions;

it('offers the permissions of all modules that grant something', function () {
    expect(AssignablePermissions::all()->all())->toBe([
        'administrate access control groups',
        'assets',
        'can accept or deny applications',
        'can open or close corporations for recruitment',
        'contacts',
        'contracts',
        'mails',
        'manage manual locations',
        'member compliance: review user',
        'members',
        'queue.manager',
        'skills',
        'superuser',
        'view access control',
        'view member compliance',
        'view member tracking',
        'wallet_journals',
    ]);
});

it('keeps offering a permission that exists in the database', function (string $permission) {
    Permission::findOrCreate($permission);

    expect(AssignablePermissions::all())->toContain($permission);
})->with(['plugin' => 'view example plugin', 'without effect' => 'corporation_history']);
