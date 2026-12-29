<?php

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Seatplus\Auth\Http\Actions\Roles\OnRequest\DenyAction;
use Seatplus\Auth\Models\User;
use Seatplus\Auth\Services\Roles\BaseRoleService;
use Seatplus\Auth\Services\Roles\OnRequestRoleService;

it('denies role application for user successfully', function () {
    $this->mock(BaseRoleService::class, function ($mock) {
        $mock->shouldReceive('for')->with(1)->andReturnSelf();
        $mock->shouldReceive('onRequest')->andReturn(Mockery::mock(OnRequestRoleService::class, function ($mock) {
            $mock->shouldReceive('denyApplication')->once();
        }));
    });

    $user = User::factory()->create();

    $action = resolve(DenyAction::class);
    $action->execute(1, $user->id);
});

it('throws exception if user not found during application', function () {
    $this->mock(BaseRoleService::class, function ($mock) {
        $mock->shouldReceive('for')->with(1)->andReturnSelf();
        $mock->shouldReceive('onRequest')->andReturn(Mockery::mock(OnRequestRoleService::class, function ($mock) {
            $mock->shouldReceive('submitApplicationForRole')->never();
        }));
    });

    $action = resolve(DenyAction::class);

    expect(fn () => $action->execute(1, 999))->toThrow(ModelNotFoundException::class);
});
