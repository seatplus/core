<?php

declare(strict_types=1);

namespace Seatplus\Web\Support\AccessControl;

use Illuminate\Support\Collection;
use Seatplus\Auth\Enums\AuthPermission;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Eveapi\Enums\EveapiPermission;

/**
 * The permissions a control group may grant: those the modules declare, plus any already persisted
 * (e.g. created by a plugin) so nothing assignable is hidden.
 */
class AssignablePermissions
{
    private const array CONFIG_KEYS = ['eveapi.permissions', 'auth.permissions', 'web.permissions'];

    // No code checks these, so a role would gain nothing from them.
    private const array WITHOUT_EFFECT = [EveapiPermission::CorporationHistory->value, AuthPermission::ViewAccessControlGroups->value];

    /**
     * @return Collection<int, string>
     */
    public static function all(): Collection
    {
        return collect(self::CONFIG_KEYS)
            ->flatMap(fn (string $key): array => array_values(config($key, [])))
            ->diff(self::WITHOUT_EFFECT)
            ->merge(Permission::query()->pluck('name'))
            ->unique()
            ->sort()
            ->values();
    }
}
