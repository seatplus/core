<?php

use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Web\Services\Query\AssetSearchScope;

beforeEach(function () {
    foreach ([
        ['item_id' => 1, 'name' => 'Sodia Ibis', 'type_name_normalized' => 'Ibis', 'group_name_normalized' => 'Corvette', 'category_name_normalized' => 'Ship'],
        ['item_id' => 2, 'name' => null, 'type_name_normalized' => 'Tritanium', 'group_name_normalized' => 'Mineral', 'category_name_normalized' => 'Material'],
        ['item_id' => 3, 'name' => 'Loot', 'type_name_normalized' => 'SmallStandardContainer', 'group_name_normalized' => 'CargoContainer', 'category_name_normalized' => 'Celestial'],
        ['item_id' => 4, 'name' => null, 'type_name_normalized' => null, 'group_name_normalized' => null, 'category_name_normalized' => null],
    ] as $attributes) {
        Asset::factory()->create(['assetable_id' => 1, ...$attributes]);
        Asset::factory()->create(['assetable_id' => 2, ...$attributes, 'item_id' => $attributes['item_id'] + 100]);
    }
});

it('finds the same assets in the database and on the model', function (?string $search, array $expected) {
    $scope = new AssetSearchScope(['search' => $search]);

    $from_database = Asset::query()->where('assetable_id', 1)->tap($scope)->orderBy('item_id')->pluck('item_id');
    $from_model = Asset::query()->where('assetable_id', 1)->orderBy('item_id')->get()->filter(fn (Asset $asset): bool => $scope($asset))->pluck('item_id');

    expect($from_database->all())->toBe($expected)
        ->and($from_model->all())->toBe($expected);
})->with([
    'name' => ['sodia', [1]],
    'type' => ['trit', [2]],
    'group' => ['CARGO', [3]],
    'category' => ['celes', [3]],
    'two terms' => ['sodia trit', [1, 2]],
    'two terms, one without a match' => ['nomatch trit', [2]],
    'two terms matching the same asset' => ['sodia ship', [1]],
    'no match' => ['nomatch', []],
    'no search' => [null, [1, 2, 3, 4]],
]);
