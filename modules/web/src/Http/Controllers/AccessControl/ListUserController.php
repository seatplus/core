<?php

/*
 * MIT License
 *
 * Copyright (c) 2019, 2020, 2021 Felix Huber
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

namespace Seatplus\Web\Http\Controllers\AccessControl;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Seatplus\Auth\Enums\AuthPermission;
use Seatplus\Auth\Enums\RoleType;
use Seatplus\Auth\Models\AccessControl\RoleMembership;
use Seatplus\Auth\Models\User;
use Seatplus\Web\Http\Controllers\Controller;
use Seatplus\Web\Http\Resources\UserSearchResource;

class ListUserController extends Controller
{
    public function __invoke(): AnonymousResourceCollection
    {
        $user = auth()->user();
        $is_admin = $user->can(AuthPermission::AdministrateAccessControlGroups->value);

        abort_unless($is_admin || $this->moderatesManualRole($user), 403);

        if (! $is_admin) {
            // A moderator looks somebody up, but doesn't get the list of all accounts.
            request()->validate(['name' => ['required', 'string', 'min:3']]);
        }

        $name_lookup = addcslashes((string) request()->input('name'), '%_\\');

        // Wrap in a light camelCase resource (mainCharacter + characters) so the picker gets a
        // stable shape instead of a raw model dump — without over-fetching or lazy loading.
        return UserSearchResource::collection(
            User::with('mainCharacter', 'characters')
                ->when(
                    request()->has('name'),
                    fn (Builder $query) => $query
                        ->whereHas(
                            'characters',
                            fn (Builder $query) => $query
                                ->whereLike('name', "%{$name_lookup}%")
                        )
                )
                ->paginate()
        );
    }

    /** Members are added by hand only in manual roles, so other moderators need no search. */
    private function moderatesManualRole(User $user): bool
    {
        return RoleMembership::query()
            ->where('entity_type', User::class)
            ->where('entity_id', $user->getAuthIdentifier())
            ->where('can_moderate', true)
            ->whereRelation('role', 'type', RoleType::MANUAL)
            ->exists();
    }
}
