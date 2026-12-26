<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Observers;

use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Services\Esi\AccessTokenCache;

class RefreshTokenObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private readonly AccessTokenCache $accessTokenCache) {}

    public function deleted(RefreshToken $refreshToken): void
    {
        $this->accessTokenCache->forget($refreshToken->character_id);
    }
}
