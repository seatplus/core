<?php

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Seatplus\EsiClient\DataTransferObjects\EsiAuthentication;
use Seatplus\EsiClient\EsiConfiguration;
use Seatplus\EsiClient\Fetcher\GuzzleFetcher;
use Seatplus\EsiClient\Log\RotatingFileLogger;
use Seatplus\Eveapi\EveapiServiceProvider;
use Seatplus\Eveapi\Services\Esi\LaravelEsiLogger;

beforeEach(function () {
    config([
        'logging.channels.esi-test' => ['driver' => 'monolog', 'handler' => TestHandler::class],
        'eveapi.config.esi-client.log_channel' => 'esi-test',
    ]);

    $this->configuration = clone EsiConfiguration::getInstance();
    EsiConfiguration::getInstance()->loggerLevel = Level::Debug->value;
});

afterEach(function () {
    EsiConfiguration::getInstance()->logger = $this->configuration->logger;
    EsiConfiguration::getInstance()->loggerLevel = $this->configuration->loggerLevel;
});

/** @return list<string> */
function esiLogLines(): array
{
    return array_map(
        fn (LogRecord $record) => "{$record->level->name}: {$record->message}",
        // @phpstan-ignore method.notFound (the channel is a Monolog logger)
        Log::channel('esi-test')->getLogger()->getHandlers()[0]->getRecords(),
    );
}

it('forwards every level to the configured channel', function () {
    $logger = new LaravelEsiLogger;

    $logger->debug('one');
    $logger->log('two');
    $logger->warning('three');
    $logger->error('four');

    expect(esiLogLines())->toBe(['Debug: one', 'Info: two', 'Warning: three', 'Error: four']);
});

it('respects the logger level of the esi-client', function () {
    EsiConfiguration::getInstance()->loggerLevel = Level::Warning->value;
    $logger = new LaravelEsiLogger;

    $logger->debug('one');
    $logger->log('two');
    $logger->warning('three');
    $logger->error('four');

    expect(esiLogLines())->toBe(['Warning: three', 'Error: four']);
});

it('resolves the channel per call, because the logger outlives the application', function () {
    $logger = new LaravelEsiLogger;
    $logger->error('before');

    Log::forgetChannel('esi-test');
    $logger->error('after');

    expect(esiLogLines())->toBe(['Error: after']);
});

it('is selected by the esi-client configuration', function () {
    expect(config('eveapi.config.esi-client.logger'))->toBe(RotatingFileLogger::class);

    config(['eveapi.config.esi-client.logger' => LaravelEsiLogger::class]);
    new EveapiServiceProvider(app())->boot();

    expect(EsiConfiguration::getInstance()->logger)->toBe(LaravelEsiLogger::class);
});

it('derives the logger and its level from the environment', function (array $environment, string $logger, Level $level) {
    $repository = Env::getRepository();
    array_walk($environment, fn (string $value, string $key) => $repository->set($key, $value));

    try {
        expect((require dirname(__DIR__, 4).'/config/eveapi.config.php')['esi-client'])
            ->logger->toBe($logger)
            ->logger_level->toBe($level->value);
    } finally {
        array_walk($environment, fn (string $value, string $key) => $repository->clear($key));
    }
})->with([
    'default' => [[], RotatingFileLogger::class, Level::Info],
    'channel' => [['ESI_LOG_CHANNEL' => 'esi', 'ESI_LOG_LEVEL' => 'warning'], LaravelEsiLogger::class, Level::Warning],
]);

it('never logs a token', function (Response|ConnectException $answer) {
    $accessToken = 'access-token-secret';
    $refreshToken = 'refresh-token-secret';
    $fetcher = new GuzzleFetcher(
        new EsiAuthentication(accessToken: $accessToken, refreshToken: $refreshToken, tokenExpires: now()->addHour()->toDateTimeString()),
        logger: new LaravelEsiLogger,
        client: new Client(['handler' => HandlerStack::create(new MockHandler([$answer]))]),
    );

    try {
        $fetcher->call('get', 'https://esi.evetech.net/characters/1/assets');
    } catch (Throwable) {
        // Only the log lines matter here.
    }

    expect(esiLogLines())->not->toBeEmpty()
        ->and(implode("\n", esiLogLines()))->not->toContain($accessToken, $refreshToken);
})->with([
    'success' => fn () => new Response(200, [], '[]'),
    'client error' => fn () => new Response(403, [], '{"error":"token expired"}'),
    'server error' => fn () => new Response(502, [], 'bad gateway'),
    'no connection' => fn () => new ConnectException('Connection refused', new Request('GET', 'https://esi.evetech.net', ['Authorization' => 'Bearer access-token-secret'])),
]);
