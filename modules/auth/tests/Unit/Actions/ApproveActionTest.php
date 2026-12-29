<?php

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Mockery\MockInterface;
use Seatplus\Auth\Http\Actions\Roles\OnRequest\ApproveAction;
use Seatplus\Auth\Models\User;
use Seatplus\Auth\Services\Roles\BaseRoleService;
use Seatplus\Auth\Services\Roles\OnRequestRoleService;

it('approves role application for user successfully', function () {

    $this->mock(BaseRoleService::class, function (MockInterface $mock) {
        $mock->shouldReceive('for')->with(1)->andReturnSelf();
        $mock->shouldReceive('onRequest')->andReturn(Mockery::mock(OnRequestRoleService::class, function (MockInterface $mock) {
            $mock->shouldReceive('approveApplicationForRole')->once();
        }));
    });

    $user = User::factory()->create();

    $action = resolve(ApproveAction::class);
    $action->execute(1, $user->id);
});

it('throws exception if user not found during approval', function () {
    $roleServiceMock = $this->mock(BaseRoleService::class, function ($mock) {
        $mock->shouldReceive('for')->with(1)->andReturnSelf();
        $mock->shouldReceive('onRequest')->andReturn(Mockery::mock(OnRequestRoleService::class, function ($mock) {
            $mock->shouldReceive('approveApplicationForRole')->never();
        }));
    });

    $action = resolve(ApproveAction::class, ['baseRoleService' => $roleServiceMock]);

    expect(fn () => $action->execute(1, 999))->toThrow(ModelNotFoundException::class);
});
