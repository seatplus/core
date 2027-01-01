<?php

declare(strict_types=1);

namespace Seatplus\Auth\Services\Permissions;

use Closure;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Seatplus\Auth\Enums\AuthPermission;
use Seatplus\Auth\Models\User;
use Seatplus\Auth\Services\Permissions\DTO\ValidateIdsDTO;
use Seatplus\Auth\Services\Roles\AffiliationResolver;

class CanUserService
{
    public function __construct(
        private readonly UserPermissionService $userPermissionService = new UserPermissionService,
        private readonly AffiliationResolver $affiliationResolver = new AffiliationResolver,
    ) {}

    /**
     * @throws ValidationException
     */
    public function check(User $user, ValidateIdsDTO $idsDTO, array $permissions, array $corporation_roles = []): bool
    {
        $ids_to_validate = $idsDTO->get();

        // middleware passes a missing role as an empty string
        $corporation_roles = array_values(array_filter($corporation_roles));

        if ($user->can(AuthPermission::Superuser->value)) {
            return true;
        }

        // ids only narrow the access, so they are never checked instead of the permission
        if (! $this->validateSimplePermissions($user, $permissions, $corporation_roles)) {
            return false;
        }

        return empty($ids_to_validate) || $this->validateIds($user, $ids_to_validate, $permissions, $corporation_roles);
    }

    private function validateOwnedCharacterIds(array $data, Closure $next): array
    {
        $ids_to_validate = $data['ids_to_validate'];

        $owned_character_ids = $data['user_permissions']['owned_character_ids'];

        // remove owned character ids from ids
        $ids_to_validate = array_diff($ids_to_validate, $owned_character_ids);

        $data['ids_to_validate'] = $ids_to_validate;

        return $next($data);
    }

    private function validateCorporationRoles(array $data, Closure $next): array
    {
        $ids_to_validate = $data['ids_to_validate'];

        // if no ids are left, we return early
        if (empty($ids_to_validate)) {
            return $next($data);
        }

        $corporation_roles = $data['corporation_roles'];
        $user_permissions = $data['user_permissions'];

        // if a corporation role is provided, we check if the user has the required role
        if ($corporation_roles) {

            // add Director to corporation roles
            $corporation_roles[] = 'Director';

            foreach ($corporation_roles as $corporation_role) {
                $corporation_role_ids = $user_permissions['corporation_roles'][$corporation_role] ?? [];

                // remove ids that are within the corp_ids from ids_to_validate
                $ids_to_validate = array_diff($ids_to_validate, $corporation_role_ids);
                $data['ids_to_validate'] = $ids_to_validate;

                // if ids are empty, end the loop
                if (empty($ids_to_validate)) {
                    break;
                }
            }
        }

        return $next($data);
    }

    private function validatePermissions(array $data, Closure $next): array
    {
        $ids_to_validate = $data['ids_to_validate'];

        // if no ids are left, we return early
        if (empty($ids_to_validate)) {
            return $next($data);
        }

        $permissions = $data['permissions'];
        $user_permissions = $data['user_permissions'];

        // check if user has the required permissions
        foreach ($permissions as $permission) {
            $role_ids = $user_permissions['permission_roles'][$permission] ?? [];

            // a permission granted by none of the user's roles covers nothing
            if ($role_ids === []) {
                continue;
            }

            // resolve live: of the ids under check, which are affiliated to those roles. Bound to the
            // ids being checked, so it never materialises the full affiliated set (see AffiliationResolver).
            $covered = $this->affiliationResolver->coveredIds($role_ids, $ids_to_validate);
            $ids_to_validate = array_diff($ids_to_validate, $covered);
            $data['ids_to_validate'] = $ids_to_validate;

            // if ids are empty, end the loop
            if (empty($ids_to_validate)) {
                break;
            }
        }

        return $next($data);
    }

    private function validateIds(User $user, array $ids_to_validate, array $permissions, array $corporation_roles): bool
    {

        $data = resolve(Pipeline::class)
            ->send([
                'ids_to_validate' => $ids_to_validate,
                'user_permissions' => $this->getUserPermissionObject($user),
                'permissions' => $permissions,
                'corporation_roles' => $corporation_roles,
            ])
            ->through([
                $this->validateOwnedCharacterIds(...),
                $this->validateCorporationRoles(...),
                $this->validatePermissions(...),
            ])->thenReturn();

        $ids_not_validated = $data['ids_to_validate'];

        // return true if all ids are validated
        return empty($ids_not_validated);
    }

    private function validateSimplePermissions(User $user, array $permissions, array $corporation_role): bool
    {
        if ($user->hasAnyPermission($permissions)) {
            return true;
        }

        if ($corporation_role === []) {
            return false;
        }

        $user_permission_object = $this->getUserPermissionObject($user);

        $users_corporation_roles = array_keys([...$user_permission_object['corporation_roles']]);

        // if user corporation roles contain the role 'Director' we return true
        if (in_array('Director', $users_corporation_roles)) {
            return true;
        }

        // if any of the corporation roles is in the users corporation roles, we return true
        return (bool) array_intersect($corporation_role, $users_corporation_roles);
    }

    public function getUserPermissionObject(User $user): array
    {
        return Cache::remember(self::userPermissionCacheKey($user->id), now()->addMinutes(5), fn () => $this->userPermissionService->get($user));
    }

    public static function userPermissionCacheKey(int $userId): string
    {
        return "user_permissions_{$userId}";
    }
}
