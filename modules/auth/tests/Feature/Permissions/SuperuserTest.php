<?php

/*
 * MIT License
 *
 * Copyright (c) 2019, 2020 Felix Huber
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to deal
 * in the Software without restriction, including without limitation the rights
 * to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in all
 * copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 * OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
 * SOFTWARE.
 */

use Seatplus\Auth\Enums\AuthPermission;
use Seatplus\Auth\Models\Permissions\Permission;

test('superuser got any permission', function () {
    $superuser_permission = Permission::create(['name' => 'superuser']);

    $this->test_user->givePermissionTo('superuser');

    $another_permission = Permission::create(['name' => 'another permission']);

    expect($this->test_user->can($another_permission->name))->toBeTrue();
});

test('superuser got any permission passed as an enum', function () {
    $this->test_user->givePermissionTo(Permission::findOrCreate(AuthPermission::Superuser));

    expect($this->test_user->can(AuthPermission::AdministrateAccessControlGroups))->toBeTrue()
        ->and($this->test_user->canAny([AuthPermission::AdministrateAccessControlGroups]))->toBeTrue();
});

it('answers the same for an enum and its string', function (bool $granted) {
    $permission = Permission::findOrCreate(AuthPermission::AdministrateAccessControlGroups);

    if ($granted) {
        $this->test_user->givePermissionTo($permission);
    }

    expect($this->test_user->can(AuthPermission::AdministrateAccessControlGroups))->toBe($granted)
        ->and($this->test_user->can(AuthPermission::AdministrateAccessControlGroups->value))->toBe($granted)
        ->and($this->test_user->canAny([AuthPermission::Superuser, AuthPermission::AdministrateAccessControlGroups]))->toBe($granted)
        ->and($this->test_user->can(AuthPermission::Superuser))->toBeFalse();
})->with(['with the permission' => true, 'without the permission' => false]);
