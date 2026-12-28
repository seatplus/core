<?php

declare(strict_types=1);

namespace Seatplus\Auth\Listeners;

use Seatplus\Auth\Jobs\UserRoleSync;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\Eveapi\Events\CharacterFirstAffiliated;

class ReactOnCharacterFirstAffiliated
{
    public function handle(CharacterFirstAffiliated $event): void
    {
        $user = CharacterUser::find($event->characterId)?->user;

        if ($user === null) {
            return;
        }

        UserRoleSync::dispatch($user)->onQueue('high');
    }
}
