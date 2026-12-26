<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\ResolveLocation\Finders;

use Illuminate\Database\Eloquent\Collection;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\RefreshToken;

class ThroughCharacterAssetsFinder implements FinderInterface
{
    use FindsStructureToken;

    #[\Override]
    public function handle(int $locationId, Collection $tracings): ?RefreshToken
    {
        return $this->findStructureToken($tracings, Asset::query()
            ->select('assetable_id')
            ->where('assetable_type', CharacterInfo::class)
            ->where('location_id', $locationId));
    }
}
