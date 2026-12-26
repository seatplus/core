<?php

declare(strict_types=1);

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

namespace Seatplus\Eveapi\Jobs\Hydrate\Maintenance;

use Illuminate\Database\Eloquent\Builder;
use Seatplus\Eveapi\Jobs\Universe\ResolveLocationJob;
use Seatplus\Eveapi\Models\Contracts\Contract;
use Seatplus\Eveapi\Models\Universe\Station;
use Seatplus\Eveapi\Models\Universe\Structure;

class GetMissingLocationFromContracts extends HydrateMaintenanceBase
{
    #[\Override]
    public function handle(): void
    {
        if ($this->batch()?->cancelled() ?? true) {
            // A pruned batch is gone, and the next maintenance run finds the same rows.

            return;
        }

        $jobs = Contract::query()
            ->where(function (Builder $query) {
                $query->whereNotNull('start_location_id')
                    ->whereDoesntHave('startLocation', fn (Builder $query) => $query->whereHasMorph('locatable', [Structure::class, Station::class]));
            })
            ->orWhere(function (Builder $query) {
                $query->whereNotNull('end_location_id')
                    ->whereDoesntHave('endLocation', fn (Builder $query) => $query->whereHasMorph('locatable', [Structure::class, Station::class]));
            })
            ->select('start_location_id', 'end_location_id')
            ->inRandomOrder()
            ->get()
            // receive flat array of location ids
            ->flatMap(fn (Contract $contract) => [$contract->start_location_id, $contract->end_location_id])
            ->unique()
            ->filter()
            ->map(fn (int $locationId) => new ResolveLocationJob($locationId));

        $this->batch()->add($jobs->toArray());
    }
}
