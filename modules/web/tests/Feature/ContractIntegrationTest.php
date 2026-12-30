<?php

use Inertia\Testing\AssertableInertia as Assert;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Eveapi\Models\Contracts\Contract;
use Seatplus\Eveapi\Models\Contracts\ContractItem;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Models\Universe\Station;

beforeEach(function () {
    $permission = Permission::findOrCreate('superuser');

    $this->test_user->givePermissionTo($permission);

    // now re-register all the roles and permissions
});

test('has dispatchable job', function () {
    $response = $this->actingAs($this->test_user)
        ->get(route('character.contracts'));

    $response->assertInertia(
        fn (Assert $page) => $page
            ->component('Character/Contract/Index')
            ->has('dispatchTransferObject')
    );
});

test('one can call transaction endpoint', function () {
    $contract_item = ContractItem::factory()->count(5)->create([
        'contract_id' => Contract::factory(),
    ]);

    $response = $this->actingAs($this->test_user)
        ->get(route('contract.details', [
            'character_id' => $this->test_character->character_id,
            'contract_id' => 1234,
        ]))
        ->assertOk();

    $response->assertInertia(
        fn (Assert $page) => $page
            ->component('Character/Contract/ContractDetails')
            ->has('contract')
    );
});

test('the contract details name the start and the end location', function () {
    [$start, $end] = Location::factory()
        ->count(2)
        ->sequence(fn () => ['locatable_id' => Station::factory(), 'locatable_type' => Station::class])
        ->create()
        ->all();
    $contract = Contract::factory()->create([
        'start_location_id' => $start->location_id,
        'end_location_id' => $end->location_id,
    ]);
    $this->test_character->contracts()->attach($contract->contract_id);

    $this->actingAs($this->test_user)
        ->get(route('contract.details', [
            'character_id' => $this->test_character->character_id,
            'contract_id' => $contract->contract_id,
        ]), ['X-Modal' => 'true'])
        ->assertOk()
        ->assertJsonPath('0.start_location.locatable.name', $start->locatable->name)
        ->assertJsonPath('0.end_location.locatable.name', $end->locatable->name);
});
