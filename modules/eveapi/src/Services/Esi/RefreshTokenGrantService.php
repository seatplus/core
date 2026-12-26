<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\Esi;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Seatplus\Eveapi\Events\EsiScopesChanged;
use Seatplus\Eveapi\Models\RefreshToken;

class RefreshTokenGrantService
{
    public function __construct(
        private readonly AccessTokenCache $cache,
        private readonly InvalidTokenThrottleService $throttle,
    ) {}

    /** @param  list<string>  $scopes */
    public function store(
        int $characterId,
        #[\SensitiveParameter] string $refreshToken,
        #[\SensitiveParameter] string $accessToken,
        int $expiresIn,
        array $scopes,
        bool $onlyIfWidening = false,
    ): void {
        $store = function () use ($characterId, $refreshToken, $accessToken, $expiresIn, $scopes, $onlyIfWidening): array {
            $existing = RefreshToken::withTrashed()->find($characterId);
            $gainedScopes = $this->gainedScopes($existing, $scopes);

            if ($onlyIfWidening && $gainedScopes === [] && $this->isHealthy($existing)) {
                return [];
            }

            $ciphertext = $this->persist($characterId, $refreshToken, $scopes);
            $this->cache->put($characterId, $accessToken, $expiresIn, $ciphertext);
            // The grant is saved, so an error here must not suppress the scope event.
            rescue(fn () => $this->throttle->clear($characterId));

            return $existing instanceof RefreshToken ? $gainedScopes : [];
        };

        try {
            $gainedScopes = $this->cache->withLock($characterId, $store);
        } catch (LockTimeoutException) {
            // The lock only saves requests; the checks on the stored ciphertext keep a login safe without it.
            $gainedScopes = $store();
        }

        if ($gainedScopes !== []) {
            event(new EsiScopesChanged($characterId, $gainedScopes));
        }
    }

    /** @param  list<string>  $scopes */
    private function persist(int $characterId, #[\SensitiveParameter] string $refreshToken, array $scopes): string
    {
        $created = RefreshToken::withTrashed()->createOrFirst(
            ['character_id' => $characterId],
            ['refresh_token' => $refreshToken, 'scopes' => $scopes],
        );

        if ($created->wasRecentlyCreated) {
            return $created->getAttributes()['refresh_token'];
        }

        $ciphertext = Crypt::encryptString($refreshToken);

        // Saving the model would decrypt the old value, which fails after a change of APP_KEY.
        RefreshToken::withTrashed()->whereKey($characterId)->update([
            'refresh_token' => $ciphertext,
            'scopes' => json_encode($scopes, JSON_THROW_ON_ERROR),
            'deleted_at' => null,
        ]);

        return $ciphertext;
    }

    /**
     * @param  list<string>  $scopes
     * @return list<string>
     */
    private function gainedScopes(?RefreshToken $existing, array $scopes): array
    {
        $previousScopes = $existing === null || $existing->trashed() ? [] : $existing->scopes;

        return array_values(array_diff($scopes, $previousScopes));
    }

    private function isHealthy(?RefreshToken $existing): bool
    {
        if ($existing === null || $existing->trashed()) {
            return false;
        }

        try {
            Crypt::decryptString($existing->getRawOriginal('refresh_token'));

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
}
