<?php

declare(strict_types=1);

namespace Seatplus\Web\Support\AccessControl;

use BackedEnum;
use Illuminate\Support\Collection;
use Seatplus\Auth\Enums\AuthPermission;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Eveapi\Enums\EveapiPermission;
use Seatplus\Web\Enums\WebPermission;
use Seatplus\Web\Services\Plugins\InstalledPlugins;
use Seatplus\Web\Services\Plugins\Plugin;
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
    public const array WITHOUT_EFFECT = [EveapiPermission::CorporationHistory, AuthPermission::ViewAccessControlGroups];

    /**
     * @return Collection<int, string>
     */
    public static function all(): Collection
    {
        return self::groups()->pluck('permissions')->flatten()->sort()->values();
    }

    /**
     * @return Collection<int, array{name: string, permissions: non-empty-list<string>}>
     */
    public static function groups(): Collection
    {
        $listed = [];

        return collect([...self::coreGroups(), ...self::pluginGroups(), self::otherGroup()])
            ->map(function (array $group) use (&$listed): array {
                $names = array_map(fn (BackedEnum|string $permission): string => enum_value($permission), $group['permissions']);
                $permissions = array_values(array_unique(array_diff($names, $listed)));
                $listed = [...$listed, ...$permissions];

                return ['name' => $group['name'], 'permissions' => $permissions];
            })
            ->filter(fn (array $group): bool => $group['permissions'] !== [])
            ->values();
    }

    /**
     * @return list<array{name: string, permissions: list<BackedEnum>}>
     */
    private static function coreGroups(): array
    {
        return [
            ['name' => __('Character'), 'permissions' => [
                EveapiPermission::Assets,
                EveapiPermission::Contracts,
                EveapiPermission::Mails,
                EveapiPermission::Skills,
            ]],
            ['name' => __('Character and corporation'), 'permissions' => [
                EveapiPermission::Contacts,
                EveapiPermission::WalletJournals,
            ]],
            ['name' => __('Corporation'), 'permissions' => [
                EveapiPermission::Members,
                WebPermission::ViewMemberTracking,
            ]],
            ['name' => __('Personnel'), 'permissions' => [
                WebPermission::ViewMemberCompliance,
                WebPermission::ReviewMemberCompliance,
                EveapiPermission::ReviewApplications,
                EveapiPermission::ManageRecruitment,
            ]],
            ['name' => __('Administration'), 'permissions' => [
                AuthPermission::AdministrateAccessControlGroups,
                WebPermission::ViewAccessControl,
                WebPermission::ManageManualLocations,
                EveapiPermission::QueueManager,
                AuthPermission::Superuser,
            ]],
        ];
    }

    /**
     * @return Collection<int, array{name: string, permissions: list<BackedEnum|string>}>
     */
    private static function pluginGroups(): Collection
    {
        $displayNames = InstalledPlugins::all()->mapWithKeys(fn (Plugin $plugin): array => [$plugin->name => $plugin->displayName]);

        return resolve(PluginRegistry::class)->all()->map(fn (SeatplusPlugin $plugin): array => [
            'name' => $displayNames->get($plugin->package(), $plugin->package()),
            'permissions' => $plugin->permissions(),
        ]);
    }

    /**
     * @return array{name: string, permissions: list<string>}
     */
    private static function otherGroup(): array
    {
        return ['name' => __('Other'), 'permissions' => array_values(Permission::query()->pluck('name')->sort()->all())];
    }
}
