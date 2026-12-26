<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\Esi;

use GuzzleHttp\Client;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Seatplus\EsiClient\DataTransferObjects\EsiAuthentication;
use Seatplus\EsiClient\Exceptions\RequestFailedException;
use Seatplus\EsiClient\Services\UpdateRefreshTokenService;
use Seatplus\EsiClient\Services\VerifyAccessToken;
use Seatplus\Eveapi\Exceptions\InvalidRefreshTokenException;
use Seatplus\Eveapi\Exceptions\UndecryptableRefreshTokenException;
use Seatplus\Eveapi\Models\RefreshToken;

// Never call get() inside a DB transaction: a rollback would lose a rotated refresh token.
class AccessTokenProvider
{
    private readonly UpdateRefreshTokenService $updateRefreshTokenService;

    private readonly VerifyAccessToken $verifyAccessToken;

    public function __construct(
        Client $client,
        private readonly AccessTokenCache $cache,
    ) {
        $this->updateRefreshTokenService = new UpdateRefreshTokenService($client, new DeferredAccessTokenVerification);
        $this->verifyAccessToken = new VerifyAccessToken($client);
    }

    /**
     * @throws InvalidRefreshTokenException
     * @throws UndecryptableRefreshTokenException
     */
    public function get(RefreshToken|int $refreshToken): string
    {
        $characterId = $refreshToken instanceof RefreshToken ? $refreshToken->character_id : $refreshToken;

        return $this->cache->get($characterId)
            ?? $this->cache->withLock($characterId, fn (): string => $this->cachedOrRefreshed($characterId));
    }

    public function deleteRejected(int $characterId, InvalidRefreshTokenException $exception): void
    {
        // One statement, so a login between a check and the delete cannot lose its grant.
        $deleted = RefreshToken::query()
            ->whereKey($characterId)
            ->where('refresh_token', $exception->rejectedCiphertext)
            ->delete();

        if ($deleted) {
            $this->cache->forget($characterId);
        }
    }

    private function cachedOrRefreshed(int $characterId): string
    {
        // The second attempt covers a login or a refresh that replaced the grant during the first one.
        foreach (range(1, 2) as $_) {
            $accessToken = $this->cache->get($characterId) ?? $this->refresh($characterId);

            if ($accessToken !== null) {
                return $accessToken;
            }
        }

        throw new RuntimeException("The grant of character {$characterId} changed twice during a token refresh.");
    }

    private function refresh(int $characterId): ?string
    {
        $sentCiphertext = RefreshToken::find($characterId)?->getRawOriginal('refresh_token')
            ?? throw new InvalidRefreshTokenException("Character {$characterId} has no refresh token.");

        try {
            $response = $this->requestTokens($characterId, $sentCiphertext);
        } catch (RequestFailedException $exception) {
            if ($this->oauthError($exception) !== 'invalid_grant') {
                $this->logRejection($characterId, $exception);

                throw $exception;
            }

            if (! $this->cache->isCurrentGrant($characterId, $sentCiphertext)) {
                return null;
            }

            throw new InvalidRefreshTokenException(
                "Refresh token for character {$characterId} is invalid: {$exception->getMessage()}",
                $exception->getCode(),
                $exception,
                $sentCiphertext,
            );
        }

        $ciphertext = Crypt::encryptString($response['refresh_token']);
        $isStored = RefreshToken::query()
            ->whereKey($characterId)
            ->where('refresh_token', $sentCiphertext)
            ->update(['refresh_token' => $ciphertext]);

        if (! $isStored) {
            return null;
        }

        $this->verifyAccessToken->verify($response['access_token']);
        $this->cache->put($characterId, $response['access_token'], (int) $response['expires_in'], $ciphertext);

        return $response['access_token'];
    }

    /** @return array{access_token: string, refresh_token: string, expires_in: int} */
    private function requestTokens(int $characterId, string $ciphertext): array
    {
        try {
            $refreshToken = Crypt::decryptString($ciphertext);
        } catch (DecryptException) {
            throw new UndecryptableRefreshTokenException(
                "Refresh token for character {$characterId} was encrypted with another APP_KEY.",
            );
        }

        $response = $this->updateRefreshTokenService->getRefreshTokenResponse(new EsiAuthentication(
            accessToken: '',
            refreshToken: $refreshToken,
            clientId: config('eveapi.config.esi.eve_client_id'),
            secret: config('eveapi.config.esi.eve_client_secret'),
        ));

        // OAuth lets the server omit the refresh token when it did not rotate it.
        return $response + ['refresh_token' => $refreshToken];
    }

    private function logRejection(int $characterId, RequestFailedException $exception): void
    {
        if ($exception->getCode() >= 500) {
            return;
        }

        Log::warning('CCP rejected a token refresh', [
            'character_id' => $characterId,
            'status' => $exception->getCode(),
            'error' => $this->oauthError($exception),
        ]);
    }

    private function oauthError(RequestFailedException $exception): ?string
    {
        $error = data_get($exception->getEsiResponse()->data, 'error');

        return is_string($error) ? $error : null;
    }
}
