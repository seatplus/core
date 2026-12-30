<?php

use Illuminate\Support\Facades\Exceptions;
use Inertia\Testing\AssertableInertia as Assert;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Wallet\WalletJournal;
use Seatplus\Eveapi\Models\Wallet\WalletTransaction;

beforeEach(function () {
    $permission = Permission::findOrCreate('superuser');

    $this->test_user->givePermissionTo($permission);

    // now re-register all the roles and permissions
});

test('has dispatchable job', function () {
    $response = $this->actingAs($this->test_user)
        ->get(route('character.wallets'));

    $response->assertInertia(
        fn (Assert $page) => $page
            ->component('Character/Wallet/Index')
            ->has('dispatchTransferObject')
    );
});

test('one can call corporation wallet endpoint', function () {
    $response = $this->actingAs($this->test_user)
        ->get(route('corporation.wallet', [
            'corporation_ids' => [$this->test_character->corporation->corporation_id],
        ]))
        ->assertOk();
});

describe('the wallet lists', function () {
    beforeEach(function () {
        $this->id = $this->test_character->character_id;

        WalletJournal::factory()->count(2)->create([
            'wallet_journable_id' => $this->id,
            'wallet_journable_type' => CharacterInfo::class,
        ]);
        WalletTransaction::factory()->count(3)->create([
            'wallet_transactionable_id' => $this->id,
            'wallet_transactionable_type' => CharacterInfo::class,
        ]);
    });

    it('load after the page', function () {
        $this->actingAs($this->test_user)
            ->get(route('character.wallets'))
            ->assertInertia(fn (Assert $page) => $page
                ->missing("journal_{$this->id}")
                ->missing("transaction_{$this->id}")
                ->missing("balance_{$this->id}")
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->has("journal_{$this->id}.data", 2)
                    ->has("transaction_{$this->id}.data", 3)
                    ->has("balance_{$this->id}")
                )
            );
    });

    it('do not take each other down when one of them fails', function () {
        Exceptions::fake();
        WalletTransaction::retrieved(fn () => throw new RuntimeException('broken transaction'));

        $this->actingAs($this->test_user)
            ->get(route('character.wallets'))
            ->assertInertia(fn (Assert $page) => $page
                ->reload(fn (Assert $reload) => $reload
                    ->has("journal_{$this->id}.data", 2)
                    ->missing("transaction_{$this->id}"),
                    only: ["journal_{$this->id}", "transaction_{$this->id}"],
                )
            );

        Exceptions::assertReported(fn (RuntimeException $exception) => $exception->getMessage() === 'broken transaction');
    });

    it('add only the next page to the rows that are shown', function (array $headers, array $mergeProps) {
        $page = $this->actingAs($this->test_user)->get(route('character.wallets'))->inertiaPage();

        $response = $this->get(route('character.wallets'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $page['version'],
            'X-Inertia-Partial-Component' => $page['component'],
            'X-Inertia-Partial-Data' => "journal_{$this->id}",
            ...$headers,
        ])->assertOk();

        expect($response->json('mergeProps') ?? [])->toBe(array_map(fn (string $key) => "journal_{$this->id}.{$key}", $mergeProps));
    })->with([
        'first load' => [[], []],
        'next page' => [['X-Inertia-Infinite-Scroll-Merge-Intent' => 'append'], ['data']],
    ]);
});
