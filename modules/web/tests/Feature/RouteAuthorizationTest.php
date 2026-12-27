<?php

declare(strict_types=1);

use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Seatplus\Auth\Http\Middleware\CheckAuthorization;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Character\CharacterRole;

beforeEach(function () {
    $this->other_user = Event::fakeFor(fn () => User::factory()->create());

    CharacterRole::query()
        ->whereIn('character_id', $this->test_user->characters->pluck('character_id'))
        ->update(['roles' => []]);
});

/** @return Collection<int, RegisteredRoute> */
function authorizedRoutes(bool $namesCorporationRole): Collection
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RegisteredRoute $route) => collect($route->gatherMiddleware())->contains(
            fn (mixed $middleware) => is_string($middleware)
                && str_starts_with($middleware, CheckAuthorization::class.':')
                && str_contains($middleware, ',') === $namesCorporationRole
        ))
        ->values();
}

/**
 * @param  Collection<int, RegisteredRoute>  $routes
 * @return array<int, string>
 */
function routesNotForbidden(Collection $routes): array
{
    $case = test();
    $character = $case->test_character;
    $parameters = [
        'user_id' => $case->other_user->id,
        'user' => $case->other_user->id,
        'corporation_id' => $case->other_user->characters->first()->corporation_id,
    ];

    $ids = [
        [],
        ['character_id' => $character->character_id],
        ['character_ids' => [$character->character_id]],
        ['corporation_id' => $character->corporation_id],
        ['corporation_ids' => [$character->corporation_id]],
    ];

    $open = [];

    foreach ($routes as $route) {
        $uri = '/'.preg_replace_callback('/\{(\w+)\??\}/', fn (array $match) => (string) ($parameters[$match[1]] ?? 1), $route->uri());
        $method = $route->methods()[0];

        foreach ($ids as $input) {
            $responses = [
                'query' => fn () => $case->call($method, $uri.'?'.http_build_query($input)),
                'body' => fn () => $case->call($method, $uri, $input),
                'json' => fn () => $case->json($method, $uri, $input),
            ];

            foreach ($responses as $source => $send) {
                $case->actingAs($case->test_user);
                $status = $send()->getStatusCode();

                if ($status !== 403) {
                    $open[] = "{$method} {$route->uri()} with ".json_encode(array_keys($input))." in {$source}: {$status}";
                }
            }
        }
    }

    return $open;
}

it('requires the permission on every route that names no corporation role', function (array $roles) {
    CharacterRole::query()
        ->where('character_id', $this->test_character->character_id)
        ->update(['roles' => $roles]);

    $routes = authorizedRoutes(namesCorporationRole: false);

    expect($routes)->not->toBeEmpty()
        ->and(routesNotForbidden($routes))->toBe([]);
})->with([
    'ordinary user' => [[]],
    'director' => [['Director']],
]);

it('requires the permission or the corporation role on every route that names one', function () {
    $routes = authorizedRoutes(namesCorporationRole: true);

    expect($routes)->not->toBeEmpty()
        ->and(routesNotForbidden($routes))->toBe([]);
});

it('keeps the user when impersonation is forbidden', function () {
    $this->actingAs($this->test_user)
        ->post(route('impersonate.start', ['user_id' => $this->other_user->id, 'character_id' => $this->test_character->character_id]))
        ->assertForbidden();

    $this->assertAuthenticatedAs($this->test_user);
});

it('opens every route that names a corporation role and needs no id to a director', function () {
    CharacterRole::query()
        ->where('character_id', $this->test_character->character_id)
        ->update(['roles' => ['Director']]);

    authorizedRoutes(namesCorporationRole: true)
        ->filter(fn (RegisteredRoute $route) => in_array('GET', $route->methods()) && $route->parameterNames() === [])
        ->each(fn (RegisteredRoute $route) => $this->actingAs($this->test_user)->get($route->uri())->assertOk());
});
