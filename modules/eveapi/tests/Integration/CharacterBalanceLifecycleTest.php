<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Queue;
use Seatplus\EsiClient\EsiClient;
use Seatplus\EsiClient\Fetcher\GuzzleFetcher;
use Seatplus\Eveapi\Jobs\Wallet\CharacterBalanceJob;
use Seatplus\Eveapi\Models\Wallet\Balance;

beforeEach(function () {
    Queue::fake();
});

test('run wallet balance job', function () {
    $mockData = Balance::factory()->make();

    $esi = Mockery::mock(EsiClient::class);
    mockEsiTransport($esi, makeEsiResult($mockData->balance));

    expect(Balance::all())->toHaveCount(0);

    $job = new CharacterBalanceJob(testCharacter()->character_id);
    $job->executeJob($esi);

    expect(Balance::all())->toHaveCount(1);
});

it('stores the plain number that ESI sends', function () {
    $answers = HandlerStack::create(new MockHandler([new Response(200, [], '29500.01')]));
    $fetcher = new GuzzleFetcher(client: new Client(['handler' => $answers]));
    $esi = Mockery::mock(EsiClient::class.'[assertScope]', [null, $fetcher]);
    $esi->shouldReceive('assertScope');

    new CharacterBalanceJob(testCharacter()->character_id)->executeJob($esi);

    expect((float) Balance::sole()->balance)->toBe(29500.01);
});
