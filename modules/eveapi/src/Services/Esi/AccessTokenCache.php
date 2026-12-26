<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\Esi;

use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Seatplus\Eveapi\Models\RefreshToken;
use Throwable;

class AccessTokenCache
{
    public const int LOCK_SECONDS = 30;

    private const int WAIT_SECONDS = 20;

    // esi-client refuses a token with 60 seconds or less left.
    private const int EXPIRY_MARGIN_SECONDS = 120;

    public static function key(int $characterId): string
    {
        return "esi_access_token:{$characterId}";
    }

    public static function lockKey(int $characterId): string
    {
        return "esi_access_token_lock:{$characterId}";
    }

    public function get(int $characterId): ?string
    {
        $value = Cache::get(self::key($characterId));

        if (! is_string($value)) {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }
    }

    public function put(int $characterId, #[\SensitiveParameter] string $accessToken, int $expiresIn, string $ciphertext): void
    {
        $seconds = $expiresIn - self::EXPIRY_MARGIN_SECONDS;

        try {
            // A TTL of zero or less makes Laravel forget the key, which also drops the previous grant's token.
            Cache::put(self::key($characterId), Crypt::encryptString($accessToken), $seconds);

            if (! $this->isCurrentGrant($characterId, $ciphertext)) {
                $this->forget($characterId);
            }
        } catch (Throwable $exception) {
            report($exception);
            // The token of the previous grant may have fewer scopes.
            rescue(fn () => $this->forget($characterId));
        }
    }

    public function forget(int $characterId): void
    {
        Cache::forget(self::key($characterId));
    }

    public function isCurrentGrant(int $characterId, string $ciphertext): bool
    {
        return RefreshToken::query()
            ->whereKey($characterId)
            ->where('refresh_token', $ciphertext)
            ->exists();
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public function withLock(int $characterId, Closure $callback): mixed
    {
        $lock = Cache::lock(self::lockKey($characterId), self::LOCK_SECONDS);
        $lock->block(self::WAIT_SECONDS);

        try {
            return $callback();
        } finally {
            // A failing release must not replace a valid result.
            rescue(fn () => $lock->release());
        }
    }
}
