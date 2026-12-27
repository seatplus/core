<?php

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Event;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Auth\Models\User;

uses(LazilyRefreshDatabase::class);

function horizonUser(?string $permission = null): User
{
    $user = Event::fakeFor(fn () => User::factory()->create());

    if ($permission !== null) {
        $user->givePermissionTo(Permission::findOrCreate($permission));
    }

    return $user;
}

it('opens Horizon for a user with the permission', function (string $permission) {
    $this->actingAs(horizonUser($permission))->get('/horizon')->assertOk();
})->with(['superuser', 'queue.manager']);

it('denies Horizon to a user without the permission', function () {
    Permission::findOrCreate('queue.manager');

    $this->actingAs(horizonUser('view access control'))->get('/horizon')->assertForbidden();
});

it('denies Horizon to a guest', function () {
    $this->get('/horizon')->assertForbidden();
});
