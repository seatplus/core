<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\Jobs;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Seatplus\Eveapi\EveapiServiceProvider;
use Seatplus\Eveapi\Models\BatchUpdate;

class ReleaseDeadBatchesService
{
    private const int MINIMUM_AGE_HOURS = 48;

    public function __invoke(): void
    {
        $createdBefore = now()->subHours(self::MINIMUM_AGE_HOURS);

        $batchIds = DB::table('job_batches')
            ->whereNull('finished_at')
            ->where('created_at', '<', $createdBefore->timestamp)
            ->pluck('id');

        // Age alone proves nothing: while Horizon is stopped, a live batch waits in the queue for any time.
        $deadBatchIds = $batchIds->isEmpty() ? $batchIds : $batchIds->diff($this->queuedBatchIds());

        $pruned = $deadBatchIds->chunk(1000)->sum(
            fn (Collection $ids) => DB::table('job_batches')->whereIn('id', $ids)->whereNull('finished_at')->delete()
        );

        $released = BatchUpdate::query()->orphaned()->where('started_at', '<', $createdBefore)->delete();

        // Batches with a failed job also stay unfinished, so only the first number shows blocked characters.
        Log::info("Dead job batches: {$released} characters released, {$pruned} batches pruned.");
    }

    /** @return Collection<int, string> */
    private function queuedBatchIds(): Collection
    {
        $redis = Redis::connection(config('queue.connections.redis.connection'));

        return collect(EveapiServiceProvider::QUEUES)
            // One transaction per queue, because a job that moves between two reads would be missed.
            ->flatMap(fn (string $queue) => collect($redis->transaction(function (\Redis $transaction) use ($queue): void {
                $transaction->lRange("queues:{$queue}", 0, -1);
                $transaction->zRange("queues:{$queue}:delayed", 0, -1);
                $transaction->zRange("queues:{$queue}:reserved", 0, -1);
            }))
                ->flatten()
                ->map(fn (string $payload) => json_decode($payload, true)['data']['batchId'] ?? null))
            ->filter()
            ->unique()
            ->values();
    }
}
