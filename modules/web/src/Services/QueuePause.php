<?php

declare(strict_types=1);

namespace Seatplus\Web\Services;

use Closure;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Seatplus\Eveapi\EveapiServiceProvider;

class QueuePause
{
    // Long enough for the slowest job (15 minutes), and the pause ends by itself if the process dies.
    private const int MAX_WAIT_MINUTES = 16;

    private const int MAX_PAUSE_MINUTES = 30;

    // A worker that waits for a job can still take one for 5 seconds after the pause.
    private const int SECONDS_BETWEEN_CHECKS = 10;

    private const string CONNECTION = 'redis';

    /** @var list<string> */
    private array $pausedQueues = [];

    public function start(): void
    {
        foreach (EveapiServiceProvider::QUEUES as $queue) {
            if (Queue::isPaused(self::CONNECTION, $queue)) {
                continue;
            }

            Queue::pauseFor(self::CONNECTION, $queue, now()->addMinutes(self::MAX_PAUSE_MINUTES));
            $this->pausedQueues[] = $queue;
        }
    }

    /** @param  Closure(): bool  $shouldStop */
    public function waitForRunningJobs(Closure $shouldStop): bool
    {
        $deadline = now()->addMinutes(self::MAX_WAIT_MINUTES);
        $wasIdle = false;

        while (! $shouldStop() && now()->lessThan($deadline)) {
            $isIdle = $this->runningJobs() === 0;

            if ($isIdle && $wasIdle) {
                return true;
            }

            $wasIdle = $isIdle;
            Sleep::for(self::SECONDS_BETWEEN_CHECKS)->seconds();
        }

        return false;
    }

    public function end(): void
    {
        foreach ($this->pausedQueues as $queue) {
            Queue::resume(self::CONNECTION, $queue);
        }

        $this->pausedQueues = [];
    }

    private function runningJobs(): int
    {
        return collect(EveapiServiceProvider::QUEUES)
            ->sum(fn (string $queue): int => Queue::connection(self::CONNECTION)->reservedSize($queue));
    }
}
