<?php

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Seatplus\Auth\Http\Actions\Roles\OptIn\JoinAction;
use Seatplus\Auth\Models\User;
use Seatplus\Auth\Services\Roles\BaseRoleService;
use Seatplus\Auth\Services\Roles\OptInRoleService;

it('executes join action successfully', function () {
    $this->mock(BaseRoleService::class, function ($mock) {
        $mock->shouldReceive('for')->with(1)->andReturnSelf();
        $mock->shouldReceive('optIn')->andReturn(Mockery::mock(OptInRoleService::class, function ($mock) {
            $mock->shouldReceive('joinRole')->once();
        }));
    });

    $user = User::factory()->create();

    $action = resolve(JoinAction::class);
    $action->execute(1, $user->id);
});

it('throws exception if user not found during join', function () {
    $this->mock(BaseRoleService::class, function ($mock) {
        $mock->shouldReceive('for')->with(1)->andReturnSelf();
        $mock->shouldReceive('optIn')->andReturn(Mockery::mock(OptInRoleService::class, function ($mock) {
            $mock->shouldReceive('joinRole')->never();
        }));
    });

    $action = resolve(JoinAction::class);

    expect(fn () => $action->execute(1, 999))->toThrow(ModelNotFoundException::class);
});

it('throws exception if role service not found during join', function () {
    $this->mock(BaseRoleService::class, function ($mock) {
        $mock->shouldReceive('for')->with(1)->andThrow(new Exception('Role service not found'));
    });

    $user = User::factory()->create();

    $action = resolve(JoinAction::class);

    expect(fn () => $action->execute(1, $user->id))->toThrow(Exception::class);
});
