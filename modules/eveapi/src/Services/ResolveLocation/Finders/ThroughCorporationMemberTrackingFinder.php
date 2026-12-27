<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\ResolveLocation\Finders;

use Illuminate\Database\Eloquent\Collection;
use Seatplus\Eveapi\Models\Corporation\CorporationMemberTracking;
use Seatplus\Eveapi\Models\RefreshToken;

class ThroughCorporationMemberTrackingFinder implements FinderInterface
{
    use FindsStructureToken;

    #[\Override]
    public function handle(int $locationId, Collection $tracings): ?RefreshToken
    {
        $members = CorporationMemberTracking::query()->where('location_id', $locationId);

        return $this->findStructureToken($tracings, $members->clone()->select('character_id'))
            ?? $this->findDirectorToken($tracings, $members->clone()->select('corporation_id'));
    }
}
