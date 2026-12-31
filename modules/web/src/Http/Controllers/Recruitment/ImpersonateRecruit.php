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

namespace Seatplus\Web\Http\Controllers\Recruitment;

use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Application;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Web\Http\Controllers\Controller;
use Seatplus\Web\Services\ImpersonateService;

class ImpersonateRecruit extends Controller
{
    public function __invoke(string $application_id, ImpersonateService $impersonateService)
    {
        // Corporation scoping and the open-only rule are enforced by CheckAffiliationForApplication on
        // the route. The status filter is kept here as defence in depth: impersonation is the one action
        // that must never outlive the application it was granted for.
        $application = Application::query()
            ->whereStatus('open')
            ->find($application_id);

        abort_unless($application?->applicationable_type === User::class, 403, 'This action is not allowed');

        /** @var User $applicant */
        $applicant = $application->applicationable;

        abort_unless($impersonateService->mayBeImpersonatedByRecruiters($applicant), 403, 'This action is not allowed');

        $impersonateService->impersonateUser($applicant, $application);

        /** @var CharacterInfo $mainCharacter */
        $mainCharacter = $applicant->mainCharacter;

        return to_route('home')->with('success', __('Impersonating :name', ['name' => $mainCharacter->name]));
    }
}
