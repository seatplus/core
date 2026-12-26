<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\Esi;

use Seatplus\EsiClient\Services\VerifyAccessToken;

// esi-client verifies before it returns, so a failing check would lose the rotated refresh token.
final class DeferredAccessTokenVerification extends VerifyAccessToken
{
    #[\Override]
    public function verify(#[\SensitiveParameter] string $accessToken): void {}
}
