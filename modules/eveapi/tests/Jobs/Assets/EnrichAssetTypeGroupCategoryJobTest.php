<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Seatplus\Eveapi\Jobs\Hydrate\Maintenance\EnrichAssetTypeGroupCategoryJob;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Universe\Category;
use Seatplus\Eveapi\Models\Universe\Group;
use Seatplus\Eveapi\Models\Universe\Type;

it('does not enrich asset if category is missing', function () {
    $group = Event::fakeFor(fn () => Group::factory()->create());
    $type = Event::fakeFor(fn () => Type::factory()->create([
        'group_id' => $group->group_id,
    ]));
    Event::fakeFor(fn () => Asset::factory()->create([
        'type_id' => $type->type_id,
    ]));

    new EnrichAssetTypeGroupCategoryJob()->handle();

    // assert
    $assets = Asset::all();

    expect($assets->count())->toBe(1);

    expect($assets->first())
        ->type->toBeInstanceOf(Type::class)
        ->type->group->toBeInstanceOf(Group::class)
        ->type->group->category->toBeNull()
        ->type_name_normalized->toBeNull();
});

it('only enriches the scoped character assets', function () {
    $category = Event::fakeFor(fn () => Category::factory()->create());
    $group = Event::fakeFor(fn () => Group::factory()->create(['category_id' => $category->category_id]));
    $type = Event::fakeFor(fn () => Type::factory()->create(['group_id' => $group->group_id]));

    $mine = Event::fakeFor(fn () => Asset::factory()->create(['type_id' => $type->type_id, 'assetable_id' => 100]));
    $other = Event::fakeFor(fn () => Asset::factory()->create(['type_id' => $type->type_id, 'assetable_id' => 200]));

    // Scoped to character 100. Not dispatched in a batch, so batch()?->cancelled() is null → proceeds.
    new EnrichAssetTypeGroupCategoryJob(100)->handle();

    expect($mine->refresh()->type_name_normalized)->not->toBeNull()
        ->and($mine->refresh()->group_id)->not->toBeNull();

    // the other character's asset is left untouched — the scan no longer spans all characters
    expect($other->refresh()->group_id)->toBeNull()
        ->and($other->refresh()->type_name_normalized)->toBeNull();
});

it('enriches asset if category is present', function () {

    // Prepare data
    $category = Event::fakeFor(fn () => Category::factory()->create());
    $group = Event::fakeFor(fn () => Group::factory()->create([
        'category_id' => $category->category_id,
    ]));
    $type = Event::fakeFor(fn () => Type::factory()->create([
        'group_id' => $group->group_id,
    ]));

    Event::fakeFor(fn () => Asset::factory()->create([
        'type_id' => $type->type_id,
    ]));

    // run the job
    new EnrichAssetTypeGroupCategoryJob()->handle();

    // assert
    $assets = Asset::all();

    expect($assets->count())->toBe(1);

    expect($assets->first())
        ->type->toBeInstanceOf(Type::class)
        ->type->group->toBeInstanceOf(Group::class)
        ->type->group->category->toBeInstanceOf(Category::class)
        ->type_name_normalized->not()->toBeNull();
});

it('heals a partially enriched asset whose group_id is set but name columns are null', function () {
    // A legacy row: an older code path populated group_id/category_id but never
    // filled the *_name_normalized columns. Keying enrichment on group_id alone
    // would skip it forever; needsUniverseEnrichment() must still pick it up.
    $category = Event::fakeFor(fn () => Category::factory()->create());
    $group = Event::fakeFor(fn () => Group::factory()->create([
        'category_id' => $category->category_id,
    ]));
    $type = Event::fakeFor(fn () => Type::factory()->create([
        'group_id' => $group->group_id,
    ]));

    Event::fakeFor(fn () => Asset::factory()->create([
        'type_id' => $type->type_id,
        'group_id' => $group->group_id,
        'category_id' => $category->category_id,
        'type_name_normalized' => null,
        'group_name_normalized' => null,
        'category_name_normalized' => null,
    ]));

    new EnrichAssetTypeGroupCategoryJob()->handle();

    expect(Asset::first())
        ->type_name_normalized->not()->toBeNull()
        ->group_name_normalized->not()->toBeNull()
        ->category_name_normalized->not()->toBeNull();
});

it('waits for the commit before it enriches waiting assets', function () {
    clearTestRedis();
    useRedisQueue();
    $group = Event::fakeFor(fn () => Group::factory()->create(['category_id' => Category::factory()->create()->category_id]));
    Event::fakeFor(fn () => Asset::factory()->create(['type_id' => 587]));

    DB::transaction(function () use ($group): void {
        Type::factory()->create(['type_id' => 587, 'group_id' => $group->group_id]);

        expect(Queue::connection('redis')->size('high'))->toBe(0);
    });

    expect(Queue::connection('redis')->size('high'))->toBe(1);
});
