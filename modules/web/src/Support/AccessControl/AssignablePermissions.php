<?php

declare(strict_types=1);

namespace Seatplus\Web\Support\AccessControl;

use BackedEnum;
use Illuminate\Support\Collection;
use Seatplus\Auth\Enums\AuthPermission;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Eveapi\Enums\EveapiPermission;
use Seatplus\Web\Enums\WebPermission;
use Seatplus\Web\Services\Plugins\PluginRegistry;
use Seatplus\Web\Services\Plugins\SeatplusPlugin;

use function Illuminate\Support\enum_value;

/**
 * The permissions a control group may grant: those the modules and plugins declare, plus any already
 * persisted (e.g. by a removed plugin) so nothing assignable is hidden.
 */
class AssignablePermissions
{
    // No code checks these, so a role would gain nothing from them.
    private const array WITHOUT_EFFECT = [EveapiPermission::CorporationHistory, AuthPermission::ViewAccessControlGroups];

    /**
     * @return Collection<int, string>
     */
    public static function all(): Collection
    {
        return collect([...EveapiPermission::cases(), ...AuthPermission::cases(), ...WebPermission::cases()])
            ->reject(fn (BackedEnum $permission): bool => in_array($permission, self::WITHOUT_EFFECT, true))
            ->concat(resolve(PluginRegistry::class)->all()->flatMap(fn (SeatplusPlugin $plugin): array => $plugin->permissions()))
            ->map(fn (BackedEnum|string $permission): string => enum_value($permission))
            ->concat(Permission::query()->pluck('name'))
            ->unique()
            ->sort()
            ->values();
    }
}
