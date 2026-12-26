<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\ResolveLocation\Finders;

use Illuminate\Database\Eloquent\Collection;
use Seatplus\Eveapi\Models\Corporation\CorporationMemberTracking;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Services\FindCorporationRefreshToken;

class ThroughCorporationMemberTrackingFinder implements FinderInterface
{
    use FindsStructureToken;

    #[\Override]
    public function handle(int $locationId, Collection $tracings): ?RefreshToken
    {
        $members = CorporationMemberTracking::query()->where('location_id', $locationId);

        return $this->findStructureToken($tracings, $members->clone()->select('character_id'))
            ?? $members
                ->whereNotIn('character_id', $tracings->pluck('character_id'))
                ->whereHas('character.refreshToken')
                ->inRandomOrder()
                ->pluck('corporation_id')
                ->unique()
                ->map(fn (int $corporationId) => (new FindCorporationRefreshToken)($corporationId, 'esi-corporations.track_members.v1', 'Director'))
                ->filter()
                ->first();
    }
}
