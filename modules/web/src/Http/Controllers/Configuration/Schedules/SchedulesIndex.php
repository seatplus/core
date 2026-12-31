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

namespace Seatplus\Web\Http\Controllers\Configuration\Schedules;

use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use Seatplus\Eveapi\Models\Schedules;
use Seatplus\Eveapi\Services\Sde\SdeClient;
use Seatplus\Eveapi\Services\Sde\SdeImportState;
use Seatplus\Web\Http\Controllers\Controller;

class SchedulesIndex extends Controller
{
    public function __invoke(SdeClient $client, SdeImportState $state): Response
    {
        return Inertia::render('Configuration/Schedules/SchedulesIndex', [
            'schedules' => Schedules::all(),
            'expressions' => config('web.cronExpressions'),
            'static_data' => fn () => [
                'is_importing' => $state->isImporting(),
                'last_import' => $state->lastImport(),
                'last_failure' => $state->lastFailure(),
            ],
            'has_new_static_data' => Inertia::defer(fn () => $this->hasNewStaticData($client, $state), rescue: true),
            'activeSidebarElement' => 'server.settings',
        ]);
    }

    private function hasNewStaticData(SdeClient $client, SdeImportState $state): bool
    {
        $lastImport = $state->lastImport();

        if ($lastImport === null) {
            return true;
        }

        // An import may bring a newer release than the cached one, so each import gets its own key.
        $key = "sde_latest_versions:{$lastImport['imported_at']}";
        $latestVersions = Cache::remember($key, now()->addHour(), fn () => $client->latestRelease()->versions());

        return array_diff_assoc($latestVersions, $state->importedVersions()) !== [];
    }
}
