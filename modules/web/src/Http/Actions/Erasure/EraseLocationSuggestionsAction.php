<?php

declare(strict_types=1);

namespace Seatplus\Web\Http\Actions\Erasure;

use Illuminate\Support\Facades\DB;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Web\Models\ManualLocation;

class EraseLocationSuggestionsAction
{
    public function execute(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $suggestions = ManualLocation::query()->where('user_id', $user->id);

            // An accepted suggestion names the location, which becomes unresolved again.
            Location::query()
                ->where('locatable_type', ManualLocation::class)
                ->whereIn('locatable_id', $suggestions->clone()->select('id'))
                ->update(['locatable_type' => null, 'locatable_id' => null]);

            $suggestions->delete();
        });
    }
}
