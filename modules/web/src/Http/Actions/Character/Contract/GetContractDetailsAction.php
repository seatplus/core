<?php

namespace Seatplus\Web\Http\Actions\Character\Contract;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Seatplus\Eveapi\Models\Contracts\Contract;

/** A contract with everything its detail view shows. The caller authorises the characters. */
class GetContractDetailsAction
{
    /**
     * @param  array<int, int>  $characterIds
     * @return Collection<int, Contract>
     */
    public function execute(array $characterIds, int $contractId): Collection
    {
        return Contract::query()
            ->whereHas('characters', fn (Builder $query) => $query->whereIn('character_id', $characterIds))
            ->where('contract_id', $contractId)
            ->with(['items', 'items.type', 'startLocation.locatable', 'endLocation.locatable', 'assigneeCharacter', 'assigneeCorporation', 'issuerCharacter', 'issuerCorporation'])
            ->get();
    }
}
