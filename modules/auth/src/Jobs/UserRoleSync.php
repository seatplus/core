<?php

declare(strict_types=1);

namespace Seatplus\Auth\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Seatplus\Auth\Models\Permissions\Role;
use Seatplus\Auth\Models\User;
use Seatplus\Auth\Services\Roles\BaseRoleService;

// Until processing, because a character that is added while the job runs needs another run.
class UserRoleSync implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly User $user,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->user->id;
    }

    /** @return array<int, string> */
    public function tags(): array
    {
        return [
            'Sync Roles of User',
            "user_id:{$this->user->id}",
        ];
    }

    public function handle(): void
    {
        Role::query()->each(fn (Role $role) => BaseRoleService::make($role)->handleMember($this->user));
    }
}
