<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Jobs\Wallet;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Seatplus\EsiClient\EsiClient;
use Seatplus\EsiSchema\EsiResult;
use Seatplus\Eveapi\Jobs\EsiJob;
use Seatplus\Eveapi\Jobs\Universe\ResolveLocationJob;
use Seatplus\Eveapi\Jobs\Universe\ResolveUniverseTypeByIdJob;
use Seatplus\Eveapi\Models\Wallet\WalletTransaction;

abstract class WalletTransactionBase extends EsiJob
{
    protected int $fromId = PHP_INT_MAX;

    protected array $transactions = [];

    /** @return EsiResult<covariant array<object>> */
    abstract protected function fetchTransactions(EsiClient $esi, ?int $fromId): EsiResult;

    abstract protected function transactionableId(): int;

    abstract protected function transactionableType(): string;

    protected function division(): ?int
    {
        return null;
    }

    #[\Override]
    protected function wrapExecuteJobInTransaction(): bool
    {
        return false;
    }

    #[\Override]
    public function executeJob(EsiClient $esi): void
    {
        while (true) {
            $fromId = $this->fromId === PHP_INT_MAX ? null : $this->fromId;
            $response = $this->fetchTransactions($esi, $fromId);

            if ($response->isCachedLoad && $this->transactions === []) {
                return;
            }
            if (empty($response->data)) {
                break;
            }

            $transactions = [];
            foreach ($response->data as $item) {
                $transactions[$item->transaction_id] = [
                    'transaction_id' => $item->transaction_id,
                    'wallet_transactionable_id' => $this->transactionableId(),
                    'wallet_transactionable_type' => $this->transactionableType(),
                    'division' => $this->division(),
                    'client_id' => $item->client_id,
                    'date' => carbon($item->date),
                    'is_buy' => $item->is_buy,
                    'is_personal' => $item->is_personal ?? false,
                    'journal_ref_id' => $item->journal_ref_id,
                    'location_id' => $item->location_id,
                    'quantity' => $item->quantity,
                    'type_id' => $item->type_id,
                    'unit_price' => $item->unit_price,
                ];
            }

            $transactionIds = array_keys($transactions);
            $knownIds = $this->knownTransactionIds($transactionIds);
            if (array_diff($transactionIds, $knownIds, array_keys($this->transactions)) === []) {
                break;
            }

            $this->transactions += $transactions;
            $this->fromId = min($transactionIds);

            // All pages are written at once, so a known id means everything older is stored too.
            if ($knownIds !== []) {
                break;
            }
        }

        // Paging ran outside any transaction; wrap only the final write.
        DB::transaction(fn () => collect($this->transactions)
            ->chunk(1000)
            ->each(fn (Collection $chunk) => WalletTransaction::upsert($chunk->all(), ['transaction_id'])));
        $this->dispatchFollowUpJobs();
        if (app()->bound('queue.worker')) {
            resolve('queue.worker')->shouldQuit = true;
        }
    }

    /**
     * @param  array<int, int>  $transactionIds
     * @return array<int, int>
     */
    private function knownTransactionIds(array $transactionIds): array
    {
        return WalletTransaction::query()
            ->where('wallet_transactionable_id', $this->transactionableId())
            ->where('wallet_transactionable_type', $this->transactionableType())
            ->where('division', $this->division())
            ->whereIn('transaction_id', $transactionIds)
            ->pluck('transaction_id')
            ->all();
    }

    private function dispatchFollowUpJobs(): void
    {
        // Scope the unresolved-type/location scans to this wallet's own transactions — an
        // unscoped doesntHave() is a NOT EXISTS over every character's transactions on every run.
        WalletTransaction::query()
            ->where('wallet_transactionable_id', $this->transactionableId())
            ->where('wallet_transactionable_type', $this->transactionableType())
            ->doesntHave('type')
            ->pluck('type_id')
            ->unique()
            ->each(fn (int $typeId) => ResolveUniverseTypeByIdJob::dispatch($typeId)->onQueue('high'));

        $refreshToken = $this->getRefreshToken();
        WalletTransaction::query()
            ->where('wallet_transactionable_id', $this->transactionableId())
            ->where('wallet_transactionable_type', $this->transactionableType())
            ->doesntHave('location')
            ->pluck('location_id')
            ->unique()
            ->each(fn (int $locationId) => ResolveLocationJob::dispatch($locationId, $refreshToken)->onQueue('high'));
    }
}
