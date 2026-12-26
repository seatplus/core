<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\ResolveLocation\Finders;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Seatplus\Eveapi\Models\Contracts\Contract;
use Seatplus\Eveapi\Models\RefreshToken;

class ThroughContractsFinder implements FinderInterface
{
    use FindsStructureToken;

    #[\Override]
    public function handle(int $locationId, Collection $tracings): ?RefreshToken
    {
        $contracts = Contract::query()
            ->where(fn (Builder $query) => $query
                ->where('start_location_id', $locationId)
                ->orWhere('end_location_id', $locationId)
            );

        return $this->findStructureToken(
            $tracings,
            $contracts->clone()->select('issuer_id'),
            $contracts->clone()->select('assignee_id'),
        );
    }
}
