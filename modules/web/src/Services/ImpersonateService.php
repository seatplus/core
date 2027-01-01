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

namespace Seatplus\Web\Services;

use Seatplus\Auth\Enums\AuthPermission;
use Seatplus\Auth\Models\AccessControl\RoleMembership;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Application;
use Seatplus\Web\Http\Middleware\SetLocale;

class ImpersonateService
{
    // As these users a recruiter could add their own account to access control groups for good.
    public function mayBeImpersonatedByRecruiters(User $applicant): bool
    {
        return ! $applicant->canAny([AuthPermission::Superuser->value, AuthPermission::AdministrateAccessControlGroups->value])
            && RoleMembership::query()
                ->where('entity_type', User::class)
                ->where('entity_id', $applicant->getAuthIdentifier())
                ->where('can_moderate', true)
                ->doesntExist();
    }

    public function impersonateUser(User $user, ?Application $application = null): void
    {
        // Nesting would overwrite the stored origin, so Stop would no longer return to the real user.
        abort_if(session()->has('impersonation_origin'), 403, 'Stop the current impersonation first');

        // Store the original user and return url in the session
        session([
            'impersonation_origin' => auth()->user(),
            'impersonation_application' => $application?->getKey(),
            'route' => url()->previous(),
        ]);

        auth()->login($user);
        // The next page and its message speak the language of the new user.
        resolve(SetLocale::class)->apply(request());
    }

    public function stop(): void
    {
        auth()->login(session('impersonation_origin'));
        // The next page and its message speak the language of the original user.
        resolve(SetLocale::class)->apply(request());

        session()->forget(['impersonation_origin', 'impersonation_application', 'route']);
    }
}
