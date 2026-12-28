<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Tests\Support;

use Closure;
use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Mockery;
use Psr\Http\Message\RequestInterface;
use Seatplus\EsiClient\DataTransferObjects\EsiAuthentication;
use Seatplus\EsiClient\EsiConfiguration;
use Seatplus\EsiClient\Fetcher\GuzzleFetcher;
use Seatplus\Eveapi\EveapiServiceProvider;
use Seatplus\Eveapi\Services\Esi\AccessTokenProvider;

// Answers in place of ESI, below the real cache middleware.
final class FakeEsi extends GuzzleFetcher
{
    /** @var Closure(RequestInterface): Response */
    private static Closure $endpoint;

    public static int $requests = 0;

    public function __construct(?EsiAuthentication $authentication = null)
    {
        $stack = HandlerStack::create($this->answer(...));
        $stack->push(EsiConfiguration::getInstance()->getCacheMiddleware(), 'cache');

        parent::__construct($authentication, client: new Client(['handler' => $stack]));
    }

    public static function start(): void
    {
        config(['cache.stores.file.path' => self::cachePath()]);
        Cache::forgetDriver('file');
        File::deleteDirectory(self::cachePath());

        EsiConfiguration::resetInstance();
        new EveapiServiceProvider(app())->boot();
        EsiConfiguration::getInstance()->fetcher = self::class;

        $provider = Mockery::mock(AccessTokenProvider::class);
        $provider->shouldReceive('get')->andReturnUsing(fn (object $token): string => self::accessToken($token->character_id));
        app()->instance(AccessTokenProvider::class, $provider);
    }

    public static function stop(): void
    {
        File::deleteDirectory(self::cachePath());
        EsiConfiguration::resetInstance();
    }

    /** @param Closure(RequestInterface): Response $endpoint */
    public static function answerWith(Closure $endpoint): void
    {
        self::$endpoint = $endpoint;
        self::$requests = 0;
    }

    /** @param list<mixed> $pages */
    public static function answerPages(array $pages): void
    {
        self::answerWith(function (RequestInterface $request) use ($pages): Response {
            parse_str($request->getUri()->getQuery(), $query);

            return self::json($pages[(int) ($query['page'] ?? 1) - 1], ['X-Pages' => (string) count($pages)]);
        });
    }

    /** @param array<string, string> $headers */
    public static function json(mixed $data, array $headers = []): Response
    {
        $body = (string) json_encode($data);

        return new Response(200, ['Etag' => '"'.hash('sha256', $body).'"', 'Expires' => gmdate(DATE_RFC7231, time() - 60), ...$headers], $body);
    }

    public static function cachedFiles(): string
    {
        return collect(File::isDirectory(self::cachePath()) ? File::allFiles(self::cachePath()) : [])
            ->map(fn (\SplFileInfo $file): string => (string) file_get_contents($file->getPathname()))
            ->implode("\n");
    }

    public static function accessToken(int $characterId): string
    {
        $payload = ['sub' => "CHARACTER:EVE:{$characterId}", 'scp' => collect(config('eveapi.scopes'))->flatten()->all(), 'exp' => time() + 1200];

        return 'header.'.rtrim(strtr(base64_encode((string) json_encode($payload)), '+/', '-_'), '=').'.signature';
    }

    private function answer(RequestInterface $request): PromiseInterface
    {
        self::$requests++;
        $response = (self::$endpoint)($request);
        $isUnchanged = $response->getStatusCode() === 200 && $request->getHeaderLine('If-None-Match') === $response->getHeaderLine('Etag');

        return Create::promiseFor($isUnchanged ? new Response(304, $response->getHeaders()) : $response);
    }

    private static function cachePath(): string
    {
        return storage_path('framework/cache/esi-'.getmypid());
    }
}
