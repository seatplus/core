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

namespace Seatplus\Web\Http\Controllers\Shared;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Seatplus\Eveapi\Jobs\Universe\ResolveUniverseSystemBySystemIdJob;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Models\Universe\Station;
use Seatplus\Eveapi\Models\Universe\Structure;
use Seatplus\Web\Http\Controllers\Controller;
use Seatplus\Web\Models\ManualLocation;

class ManualLocationController extends Controller
{
    public function index(): Response
    {
        return inertia('Configuration/ManualLocations/ManualLocation', [
            'data' => Inertia::defer(
                fn () => $this->getSuggestions(),
            ),
        ]);
    }

    /** @return Collection<int, ManualLocation> */
    private function getSuggestions(): Collection
    {
        // Prune suggestions whose location has since been resolved to a real structure/station.
        $location_subquery = Location::query()
            ->whereHasMorph('locatable', [Structure::class, Station::class])
            ->select('location_id');

        ManualLocation::query()
            ->whereIn('location_id', $location_subquery)
            ->delete();

        return ManualLocation::with('system', 'user.mainCharacter', 'user.characters')
            ->orderByDesc('location_id')
            ->get();
    }

    public function acceptSuggestion(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'location_id' => ['required'],
            'id' => ['required', Rule::in(ManualLocation::where('location_id', $request->input('location_id'))->pluck('id')->toArray())],
        ], [
            'id.required' => __('Please choose a suggestion.'),
            'id.in' => __('This suggestion no longer exists.'),
        ]);

        $suggestion = ManualLocation::find($validated['id']);
        $suggestion->selected = true;
        $suggestion->save();

        Location::updateOrCreate([
            'location_id' => $suggestion->location_id,
        ], [
            // Point the polymorphic relation at the ManualLocation's own key so `locatable`
            // resolves (its PK is the auto `id`, not the location_id).
            'locatable_id' => $suggestion->getKey(),
            'locatable_type' => ManualLocation::class,
        ]);

        ManualLocation::where('location_id', $validated['location_id'])->where('id', '<>', $validated['id'])->delete();

        return to_route('manage.manual_locations');
    }

    /** @return Collection<string, covariant string>|ManualLocation|null */
    public function getLocation(int $location_id): Collection|ManualLocation|null
    {
        if ($location_id === 2004) {
            return collect(['name' => __('Asset Safety')]);
        }

        $this->getMissingSystem($location_id);

        $entries = ManualLocation::with('system')->where('location_id', $location_id)
            ->latest()
            ->get();

        if ($entries->isEmpty()) {
            return collect([
                'name' => __('Unknown Structure (:id)', ['id' => $location_id]),
            ]);
        }

        $selected = $entries->firstWhere('selected');

        if ($selected) {
            return $selected;
        }

        return $entries->firstWhere('user_id', auth()->user()->getAuthIdentifier()) ?? $entries->first();
    }

    public function create(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string'],
            'location_id' => [
                'required',
                // Unresolved locations have a row too, so only a station or structure may block a suggestion.
                Rule::unique(Location::class, 'location_id')
                    ->whereIn('locatable_type', [Station::class, Structure::class]),
            ],
            'solar_system_id' => ['required'],
        ]);

        // First create solar_system_entry
        ResolveUniverseSystemBySystemIdJob::dispatchAfterResponse($validated['solar_system_id']);

        $location = ManualLocation::create([
            'location_id' => $validated['location_id'],
            'user_id' => auth()->user()->getAuthIdentifier(),
            'name' => $validated['name'],
            'solar_system_id' => $validated['solar_system_id'],
        ]);

        return redirect()->to(url()->previous());
    }

    private function getMissingSystem(int $location_id): void
    {
        $entries = ManualLocation::doesntHave('system')->where('location_id', $location_id)->get();

        if ($entries->isEmpty()) {
            return;
        }

        $entries->each(fn (ManualLocation $manual_location) => dispatch(new ResolveUniverseSystemBySystemIdJob($manual_location->solar_system_id))->onQueue('low'));
    }
}
