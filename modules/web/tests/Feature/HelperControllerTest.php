<?php

use Illuminate\Support\Facades\Log;
use Seatplus\EsiClient\DataTransferObjects\EsiResponse;
use Seatplus\EsiClient\EsiClient;
use Seatplus\EsiClient\Exceptions\EsiErrorLimitedException;
use Seatplus\EsiClient\Exceptions\EsiRateLimitedException;
use Seatplus\EsiClient\Exceptions\EsiTransportException;
use Seatplus\EsiClient\Exceptions\RequestFailedException;
use Seatplus\Eveapi\Models\Universe\Category;
use Seatplus\Eveapi\Models\Universe\Group;
use Seatplus\Eveapi\Models\Universe\Type;

use function Pest\Laravel\get;

test('esi search validates the search term length', function () {
    $this->actingAs($this->test_user);

    get(route('autosuggestion.search', ['search' => 'J', 'categories' => ['system']]))
        ->assertInvalid(['search' => 'The search field must be at least 3 characters.']);
});

it('has auttosuggest for types, groups and categories', function () {
    $type = Type::factory()->create([
        'name' => 'TypeName',
        'group_id' => Group::factory()->create([
            'name' => 'GroupName',
            'category_id' => Category::factory()->create([
                'name' => 'CategoryName',
            ]),
        ]),
    ]);

    $terms = ['Typ', 'Grou', 'Cate'];

    foreach ($terms as $term) {
        $result = $this->actingAs($this->test_user)
            ->get(route('autosuggestion.typesOrGroupOrCategories', ['search' => $term]))
            ->assertOk();

        expect($result->original)->toHaveCount(1);
    }
});

it('names the kind of a suggestion in the language of the user', function (string $locale, array $names) {
    $category = Category::factory()->create(['name' => 'Same Name']);
    $group = Group::factory()->create(['name' => 'Same Name', 'category_id' => $category]);
    Type::factory()->create(['name' => 'Same Name', 'group_id' => $group]);
    $this->test_user->update(['locale' => $locale]);

    $result = $this->actingAs($this->test_user)
        ->get(route('autosuggestion.typesOrGroupOrCategories', ['search' => 'Same']))
        ->assertOk();

    expect($result->original->pluck('name')->all())->toEqualCanonicalizing($names);
})->with([
    'English' => ['en', ['Same Name (type)', 'Same Name (group)', 'Same Name (category)']],
    'German' => ['de', ['Same Name (Typ)', 'Same Name (Gruppe)', 'Same Name (Kategorie)']],
]);

function esiAnswersWith(mixed $result): void
{
    $esi = Mockery::mock(EsiClient::class);
    mockEsiTransport($esi, $result);
    app()->instance(EsiClient::class, $esi);
}

function esiRequestFailure(int $status): RequestFailedException
{
    return new RequestFailedException(
        new Exception('failed', $status),
        new EsiResponse(json_encode(['error' => 'failed']), [], 'now', $status),
    );
}

it('answers with a handled error when ESI cannot resolve an id', function (Throwable $failure, int $status, ?string $retryAfter) {
    $log = Log::spy();
    esiAnswersWith($failure);

    $response = $this->actingAs($this->test_user)
        ->getJson(route('resolve.id', 90_000_001))
        ->assertStatus($status)
        ->assertExactJson(['message' => 'ESI could not resolve this id.']);

    expect($response->headers->get('Retry-After'))->toBe($retryAfter);
    $log->shouldHaveReceived('warning')->once();
    $log->shouldNotHaveReceived('error');
})->with([
    'no connection' => [fn () => new EsiTransportException('timeout'), 503, null],
    'server error' => [fn () => esiRequestFailure(502), 503, null],
    'rate limited' => [fn () => new EsiRateLimitedException(17), 503, '17'],
    'error limited' => [fn () => new EsiErrorLimitedException(23), 503, '23'],
    'rejected' => [fn () => esiRequestFailure(400), 502, null],
]);

it('logs an ESI outage once, not once per id', function () {
    $log = Log::spy();
    esiAnswersWith(new EsiTransportException('timeout'));
    $this->actingAs($this->test_user);

    foreach ([90_000_001, 90_000_002, 90_000_003] as $id) {
        $this->getJson(route('resolve.id', $id))->assertServiceUnavailable();
    }

    $log->shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => $context['id'] === 90_000_001);
});

it('resolves an id as soon as ESI is back', function () {
    $this->actingAs($this->test_user);

    esiAnswersWith(new EsiTransportException('timeout'));
    $this->getJson(route('resolve.id', 99_000_001))->assertServiceUnavailable();

    esiAnswersWith(makeEsiResult([(object) ['id' => 99_000_001, 'name' => 'Test Alliance', 'category' => 'alliance']]));
    $this->getJson(route('resolve.id', 99_000_001))
        ->assertOk()
        ->assertJsonPath('name', 'Test Alliance');
});

it('still answers with an unknown name when ESI does not know the id', function () {
    esiAnswersWith(esiRequestFailure(404));

    $this->actingAs($this->test_user)
        ->getJson(route('resolve.id', 90_000_001))
        ->assertOk()
        ->assertExactJson(['id' => 90_000_001, 'name' => 'Unknown']);
});
