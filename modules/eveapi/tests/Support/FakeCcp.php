<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Tests\Support;

use Closure;
use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use OpenSSLAsymmetricKey;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Seatplus\EsiClient\Services\UpdateRefreshTokenService;
use Seatplus\Eveapi\Services\Esi\AccessTokenProvider;

/**
 * Answers the two SSO requests of a token refresh, with access tokens that pass the real signature check.
 */
final class FakeCcp
{
    private static ?OpenSSLAsymmetricKey $key = null;

    /**
     * @param  Closure(RequestInterface): ResponseInterface  $tokenEndpoint
     * @param  (Closure(): ResponseInterface)|null  $jwksEndpoint
     */
    public static function fake(Closure $tokenEndpoint, ?Closure $jwksEndpoint = null): void
    {
        $handler = fn (RequestInterface $request): PromiseInterface => Create::promiseFor(
            (string) $request->getUri() === UpdateRefreshTokenService::TOKEN_URL
                ? $tokenEndpoint($request)
                : ($jwksEndpoint ?? self::jwks(...))()
        );

        app()->when(AccessTokenProvider::class)
            ->needs(Client::class)
            ->give(fn (): Client => new Client(['handler' => HandlerStack::create($handler)]));
    }

    public static function granted(string $refreshToken, string $accessToken, int $expiresIn = 1200): Response
    {
        return new Response(200, [], (string) json_encode([
            'access_token' => $accessToken,
            'expires_in' => $expiresIn,
            'token_type' => 'Bearer',
            'refresh_token' => $refreshToken,
        ]));
    }

    public static function rejected(int $status, string $error): Response
    {
        return new Response($status, [], (string) json_encode(['error' => $error, 'error_description' => 'rejected']));
    }

    public static function accessToken(string $id = 'access'): string
    {
        $data = self::encode((string) json_encode(['alg' => 'RS256', 'kid' => 'test', 'typ' => 'JWT']))
            .'.'.self::encode((string) json_encode([
                'jti' => $id,
                'scp' => ['scope-from-the-jwt'],
                'iss' => 'https://login.eveonline.com',
                'exp' => time() + 1200,
            ]));

        openssl_sign($data, $signature, self::key(), OPENSSL_ALGO_SHA256);

        return $data.'.'.self::encode($signature);
    }

    private static function jwks(): Response
    {
        $rsa = openssl_pkey_get_details(self::key())['rsa'];

        return new Response(200, [], (string) json_encode(['keys' => [[
            'kty' => 'RSA',
            'alg' => 'RS256',
            'kid' => 'test',
            'use' => 'sig',
            'n' => self::encode($rsa['n']),
            'e' => self::encode($rsa['e']),
        ]]]));
    }

    private static function key(): OpenSSLAsymmetricKey
    {
        return self::$key ??= openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    }

    private static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
