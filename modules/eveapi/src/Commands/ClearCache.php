<?php

declare(strict_types=1);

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

namespace Seatplus\Eveapi\Commands;

use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use RuntimeException;
use Seatplus\Eveapi\Models\BatchUpdate;
use Seatplus\Eveapi\Services\Cache\PrefixedRedisStore;

class ClearCache extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'seatplus:cache:clear {--force}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Reset SeAT plus: remove all caches, waiting jobs, locks, batches and Horizon data.';

    public function handle(): void
    {
        $this->ensureRedisKeysArePrefixed();

        $this->line('SeAT plus Cache Clearing Tool');
        $this->line('');

        if (! $this->option('force')) {
            $choice = $this->choice('This is a full reset: it removes all caches, waiting jobs, locks and Horizon data. Continue?', ['yes', 'no'], 'yes');

            if ($choice === 'no') {
                $this->warn('Exiting without clearing cache');

                return;
            }
        }

        $this->flushRedis();

        $this->clearArtisanCache();

        $this->cleanupBatchUpdate();

        $this->info('success');
    }

    private function flushRedis(): void
    {
        $this->info('Clearing the Redis Cache');

        try {
            foreach ($this->redisConnections() as $name) {
                new PrefixedRedisStore(resolve('redis'), '', $name)->flush();
            }
        } catch (Exception $exception) {
            $this->error('Failed to clear the Redis Cache. Error: '.$exception->getMessage());
        }
    }

    private function clearArtisanCache(): void
    {
        $this->info('Clearing the Artisan Cache');
        Artisan::call('cache:clear');
        cache()->store('file')->flush();
    }

    private function cleanupBatchUpdate(): void
    {
        $this->info('cleanup pending batch updates');
        // A truncate would wait for every running job that has read its batch in a transaction.
        DB::table('job_batches')->delete();
        // A failed dispatch leaves a row that never started.
        BatchUpdate::query()->whereNull('finished_at')->delete();
    }

    private function ensureRedisKeysArePrefixed(): void
    {
        foreach ($this->redisConnections() as $name) {
            // An unreachable Redis is reported by the flush itself.
            $prefix = rescue(fn () => Redis::connection($name)->_prefix(''), report: false);

            // Horizon replaces an empty HORIZON_PREFIX with this value.
            if (in_array($prefix, ['', 'horizon:'], true)) {
                throw new RuntimeException("The Redis connection [{$name}] has no prefix of its own, so the keys of other applications cannot be told apart. Set REDIS_PREFIX and HORIZON_PREFIX. Nothing was cleared.");
            }
        }
    }

    /** @return list<string> */
    private function redisConnections(): array
    {
        return array_keys(Arr::except(config()->array('database.redis'), ['client', 'options', 'clusters']));
    }
}
