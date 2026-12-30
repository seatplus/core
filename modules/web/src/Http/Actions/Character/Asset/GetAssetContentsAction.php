<?php

namespace Seatplus\Web\Http\Actions\Character\Asset;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Character\CharacterInfo;

/** An item with one level of its contents. The caller authorises the characters. */
class GetAssetContentsAction
{
    /**
     * @param  array<int, int>  $characterIds
     * @return Collection<int, Asset>
     */
    public function execute(array $characterIds, int $itemId): Collection
    {
        return Asset::query()
            ->whereIn('assetable_id', $characterIds)
            ->where('assetable_type', CharacterInfo::class)
            ->where('item_id', $itemId)
            ->with(['type.group', 'content' => fn (Relation $query) => $query->with('type.group')->withCount('content')])
            ->get();
    }
}
