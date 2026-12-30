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

namespace Seatplus\Web\Http\Controllers\Corporation\Wallet;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Seatplus\Eveapi\Models\Corporation\CorporationDivision;
use Seatplus\Eveapi\Models\Wallet\WalletJournal;
use Seatplus\Eveapi\Models\Wallet\WalletTransaction;
use Seatplus\Web\Http\Controllers\Controller;
use Seatplus\Web\Services\Controller\CreateDispatchTransferObject;
use Seatplus\Web\Support\DeferredScrollProp;
use Seatplus\Web\Support\Translations;

class CorporationWalletController extends Controller
{
    public function index(): Response
    {
        $dispatchTransferObject = CreateDispatchTransferObject::new()
            ->setIsCharacter(false)
            ->create(WalletJournal::class);

        $divisions = $this->getAffiliatedCorporateWalletDivisions($dispatchTransferObject);

        // One infinite-scroll prop per corporation+division wallet (the page renders
        // a card per division), each with its own pageName so scroll state is
        // independent; <InfiniteScroll> reads it via the matching key.
        $journals = $divisions->mapWithKeys(fn (CorporationDivision $division) => [
            "journal_{$division->corporation_id}_{$division->division_id}" => new DeferredScrollProp(
                fn () => $this->journalQuery($division->corporation_id, $division->division_id)
                    ->paginate(pageName: "journal_{$division->corporation_id}_{$division->division_id}"),
            ),
        ])->all();

        $transactions = $divisions->mapWithKeys(fn (CorporationDivision $division) => [
            "transaction_{$division->corporation_id}_{$division->division_id}" => new DeferredScrollProp(
                fn () => $this->transactionQuery($division->corporation_id, $division->division_id)
                    ->paginate(pageName: "transaction_{$division->corporation_id}_{$division->division_id}"),
            ),
        ])->all();

        // Balance chart data — deferred, replacing the old client-side axios fetch.
        $balances = $divisions->mapWithKeys(fn (CorporationDivision $division) => [
            "balance_{$division->corporation_id}_{$division->division_id}" => Inertia::defer(
                fn () => $this->balanceData($division->corporation_id, $division->division_id),
                rescue: true,
            ),
        ])->all();

        return inertia('Corporation/Wallets/Wallet', [
            'dispatchTransferObject' => $dispatchTransferObject,
            'corporationDivisions' => $divisions,
            'pageTranslations' => Translations::gather(['web::wallet_journal']),
            ...$journals,
            ...$transactions,
            ...$balances,
        ]);
    }

    /** @return Builder<WalletJournal> */
    private function journalQuery(int $corporation_id, int $division_id): Builder
    {
        return WalletJournal::where('wallet_journable_id', $corporation_id)
            ->where('division', $division_id)
            ->with('walletJournable')
            ->orderByDesc('date');
    }

    /** @return Collection<int, WalletJournal> */
    private function balanceData(int $corporation_id, int $division_id): Collection
    {
        return WalletJournal::query()
            ->select(DB::raw('DATE(date) as x'), DB::raw('AVG(balance) as y'))
            ->orderByDesc('x')
            ->where('wallet_journable_id', $corporation_id)
            ->where('division', $division_id)
            ->groupBy('x')
            ->limit(30)
            ->get();
    }

    /** @return Builder<WalletTransaction> */
    private function transactionQuery(int $corporation_id, int $division_id): Builder
    {
        return WalletTransaction::where('wallet_transactionable_id', $corporation_id)
            ->where('division', $division_id)
            ->with('type', 'location')
            ->orderByDesc('date');
    }

    /**
     * @return Collection<int, CorporationDivision>
     */
    private function getAffiliatedCorporateWalletDivisions(object $dispatchTransferObject): Collection
    {
        $query = CorporationDivision::query()->where('division_type', 'wallet');

        // Default view = the corporations the user operates (member + required role / Director); an
        // explicit corporation_ids selection is honoured only within the authorised set (that ∪ the
        // affiliated corps, composed as a subquery).
        $this->getAffiliatedIds->constrainToSelectionOrOwned(
            query: $query,
            column: 'corporation_id',
            selectedIds: request('corporation_ids'),
            permissions: $dispatchTransferObject->permission,
            corporationRoles: $dispatchTransferObject->required_corporation_role,
        );

        return $query
            ->select('corporation_divisions.*')
            ->distinct()
            ->get();
    }
}
