<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\ResolveLocation\Finders;

use Illuminate\Database\Eloquent\Collection;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Models\Wallet\WalletTransaction;

class ThroughWalletTransactionsFinder implements FinderInterface
{
    use FindsStructureToken;

    #[\Override]
    public function handle(int $locationId, Collection $tracings): ?RefreshToken
    {
        $transactions = WalletTransaction::query()->where('location_id', $locationId);

        return $this->findStructureToken($tracings, $transactions->clone()
            ->select('wallet_transactionable_id')
            ->where('wallet_transactionable_type', CharacterInfo::class))
            ?? $this->findDirectorToken($tracings, $transactions->clone()
                ->select('wallet_transactionable_id')
                ->where('wallet_transactionable_type', CorporationInfo::class));
    }
}
