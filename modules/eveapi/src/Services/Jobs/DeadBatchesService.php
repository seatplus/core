<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\Jobs;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Seatplus\Eveapi\EveapiServiceProvider;
use Seatplus\Eveapi\Models\BatchUpdate;

class DeadBatchesService
{
    public function releaseCharacters(): void
    {
        $blocked = BatchUpdate::query()
            ->whereNull('finished_at')
            // A failed dispatch leaves a row that never started.
            ->where(DB::raw('coalesce(started_at, created_at)'), '<', now()->subHour())
            ->get();

        if ($blocked->isEmpty()) {
            return;
        }

        $released = $blocked
            ->whereNotIn('batch_id', $this->queuedBatchIds())
            // The row may belong to a newer batch by now.
            ->sum(fn (BatchUpdate $update) => BatchUpdate::query()
                ->whereNull('finished_at')
                ->whereKey($update->getKey())
                ->where('batch_id', $update->batch_id)
                ->delete());

        if ($released > 0) {
            Log::info("Released {$released} characters behind dead job batches.");
        }
    }

    // queue:prune-batches --unfinished would also delete live batches that wait while Horizon is stopped.
    public function prune(): void
    {
        $batchIds = DB::table('job_batches')
            ->whereNull('finished_at')
            ->where('created_at', '<', now()->subHours(48)->timestamp)
            ->pluck('id');

        if ($batchIds->isEmpty()) {
            return;
        }

        $batchIds->diff($this->queuedBatchIds())->chunk(1000)->each(
            fn (Collection $ids) => DB::table('job_batches')->whereIn('id', $ids)->whereNull('finished_at')->delete()
        );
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
