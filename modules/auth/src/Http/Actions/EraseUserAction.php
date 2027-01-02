<?php

declare(strict_types=1);

namespace Seatplus\Auth\Http\Actions;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Seatplus\Auth\Models\AccessControl\RoleMembership;
use Seatplus\Auth\Models\User;
use Seatplus\Auth\Services\Permissions\CanUserService;

class EraseUserAction
{
    public function execute(User $user): void
    {
        DB::transaction(function () use ($user): void {
            RoleMembership::query()->whereMorphedTo('entity', $user)->delete();

            // Through the model, because Spatie detaches roles and permissions in its deleting event.
            $user->delete();

            DB::afterCommit(fn () => Cache::forget(CanUserService::userPermissionCacheKey($user->id)));
        });
    }
}
