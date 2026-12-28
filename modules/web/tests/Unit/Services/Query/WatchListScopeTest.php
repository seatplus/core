<?php

use Illuminate\Database\Eloquent\Factories\Sequence;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Contracts\Contract;
use Seatplus\Eveapi\Models\Contracts\ContractItem;
use Seatplus\Eveapi\Models\Universe\Category;
use Seatplus\Eveapi\Models\Universe\Constellation;
use Seatplus\Eveapi\Models\Universe\Group;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Models\Universe\Region;
use Seatplus\Eveapi\Models\Universe\Station;
use Seatplus\Eveapi\Models\Universe\System;
use Seatplus\Eveapi\Models\Universe\Type;
use Seatplus\Web\Services\Query\LocationWatchListScope;
use Seatplus\Web\Services\Query\TypeWatchListScope;

// Item n has type n, group n0 and category n00; place n has system n and region n0.
beforeEach(function () {
    foreach ([1, 2, 3, 4] as $n) {
        Category::factory()->create(['category_id' => $n * 100]);
        Group::factory()->create(['group_id' => $n * 10, 'category_id' => $n * 100]);
        Type::factory()->create(['type_id' => $n, 'group_id' => $n * 10]);

        Region::factory()->create(['region_id' => $n * 10]);
        Constellation::factory()->create(['constellation_id' => $n, 'region_id' => $n * 10]);
        System::factory()->create(['system_id' => $n, 'constellation_id' => $n]);
        Location::factory()->for(Station::factory()->state(['system_id' => $n]), 'locatable')->create(['location_id' => $n]);
    }
});

function watchlistContract(int $contract_id, int $start, int $end, int $type_id): void
{
    Contract::factory()->create(['contract_id' => $contract_id, 'start_location_id' => $start, 'end_location_id' => $end]);
    ContractItem::factory()->create(['contract_id' => $contract_id, 'type_id' => $type_id]);
}

dataset('watched items', [
    'type' => [['types' => [1]], [1]],
    'group' => [['groups' => [20]], [2]],
    'category' => [['categories' => [300]], [3]],
    'type or foreign group' => [['types' => [1], 'groups' => [20]], [1, 2]],
    'type or foreign category' => [['types' => [1], 'categories' => [300]], [1, 3]],
    'type, group or category' => [['types' => [1], 'groups' => [20], 'categories' => [300]], [1, 2, 3]],
    'empty lists' => [['types' => [], 'groups' => [], 'categories' => []], [1, 2, 3, 4]],
    'nothing' => [[], [1, 2, 3, 4]],
]);

dataset('watched places', [
    'system' => [['systems' => [1]], [1]],
    'region' => [['regions' => [20]], [2]],
    'system or foreign region' => [['systems' => [1], 'regions' => [20]], [1, 2]],
    'empty lists' => [['systems' => [], 'regions' => []], [1, 2, 3, 4]],
    'nothing' => [[], [1, 2, 3, 4]],
]);

it('finds the same watched assets in the database and on the model', function (array $watchlist, array $expected) {
    Asset::factory()->count(4)->state(new Sequence(
        fn (Sequence $sequence): array => [
            'item_id' => $sequence->index + 1,
            'type_id' => $sequence->index + 1,
            'group_id' => ($sequence->index + 1) * 10,
            'category_id' => ($sequence->index + 1) * 100,
        ],
    ))->create();

    $scope = new TypeWatchListScope($watchlist);

    $from_database = Asset::query()->tap($scope)->orderBy('item_id')->pluck('item_id');
    $from_model = Asset::query()->orderBy('item_id')->get()->filter(fn (Asset $asset): bool => $scope($asset))->pluck('item_id');

    expect($from_database->all())->toBe($expected)
        ->and($from_model->all())->toBe($expected);
})->with('watched items');

it('finds contracts with a watched item', function (array $watchlist, array $expected) {
    foreach ([1, 2, 3, 4] as $n) {
        watchlistContract($n, start: 4, end: 4, type_id: $n);
    }

    expect(Contract::query()->tap(new TypeWatchListScope($watchlist))->orderBy('contract_id')->pluck('contract_id')->all())
        ->toBe($expected);
})->with('watched items');

it('finds watched locations', function (array $watchlist, array $expected) {
    expect(Location::query()->tap(new LocationWatchListScope($watchlist))->orderBy('location_id')->pluck('location_id')->all())
        ->toBe($expected);
})->with('watched places');

it('finds contracts that start or end in a watched place', function (array $watchlist, array $expected) {
    foreach ([1, 2, 3, 4] as $n) {
        watchlistContract($n, start: $n, end: 4, type_id: 1);
        watchlistContract($n + 10, start: 4, end: $n, type_id: 1);
    }

    expect(Contract::query()->tap(new LocationWatchListScope($watchlist))->orderBy('contract_id')->pluck('contract_id')->all())
        ->toBe([...$expected, ...array_map(fn (int $n): int => $n + 10, $expected)]);
})->with('watched places');

it('requires a watched place and a watched item', function () {
    watchlistContract(1, start: 1, end: 4, type_id: 1);
    watchlistContract(2, start: 4, end: 2, type_id: 3);
    watchlistContract(3, start: 1, end: 4, type_id: 4);
    watchlistContract(4, start: 4, end: 4, type_id: 1);

    $watchlist = ['systems' => [1], 'regions' => [20], 'types' => [1], 'categories' => [300]];

    $contract_ids = Contract::query()
        ->tap(new LocationWatchListScope($watchlist))
        ->tap(new TypeWatchListScope($watchlist))
        ->orderBy('contract_id')
        ->pluck('contract_id');

    expect($contract_ids->all())->toBe([1, 2]);
});
