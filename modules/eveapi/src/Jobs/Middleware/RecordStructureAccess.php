<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Jobs\Middleware;

use Closure;
use Seatplus\EsiClient\Exceptions\RequestFailedException;
use Seatplus\EsiSchema\Contracts\ScopeAccessDeniedException;
use Seatplus\Eveapi\Jobs\Universe\ResolveUniverseStructureByIdJob;
use Seatplus\Eveapi\Services\ResolveLocation\StructureAccess;
use Throwable;

// Has to run inside the exception throttle, which swallows what this middleware looks at.
class RecordStructureAccess
{
    public function __construct(private readonly StructureAccess $access) {}

    public function handle(ResolveUniverseStructureByIdJob $job, Closure $next): void
    {
        try {
            $next($job);
        } catch (Throwable $exception) {
            if ($this->isRefusal($exception)) {
                $this->access->isGranted = false;
            }

            throw $exception;
        }

        if ($job->job?->isReleased()) {
            return;
        }

        // EsiJob fails the job without an exception if the refresh token is unusable.
        $this->access->isGranted = ! $job->job?->hasFailed();
    }

    private function isRefusal(Throwable $exception): bool
    {
        // Other codes, such as 401 for wrong client credentials or 5xx, say nothing about the character.
        return $exception instanceof ScopeAccessDeniedException
            || ($exception instanceof RequestFailedException && in_array($exception->getCode(), [403, 404], true));
    }
}
