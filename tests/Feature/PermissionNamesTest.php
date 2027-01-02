<?php

use Seatplus\Auth\Enums\AuthPermission;
use Seatplus\Eveapi\Enums\EveapiPermission;
use Seatplus\Web\Enums\WebPermission;
use Symfony\Component\Finder\Finder;

const PERMISSION_ENUMS = [EveapiPermission::class, AuthPermission::class, WebPermission::class];

/** @return list<string> */
function permissionNames(): array
{
    return array_merge(...array_map(fn (string $enum): array => array_column($enum::cases(), 'value'), PERMISSION_ENUMS));
}

/** @return list<string> */
function permissionLiterals(string $code): array
{
    // The short names, e.g. assets, are also names of relations, routes and tables.
    $names = array_filter(permissionNames(), fn (string $name): bool => $name === 'superuser' || preg_match('/[ .]/', $name) === 1);

    return collect(PhpToken::tokenize($code))
        ->filter(fn (PhpToken $token): bool => $token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE]))
        ->map(fn (PhpToken $token): string => trim($token->text, '\'"'))
        ->flatMap(fn (string $literal): array => preg_split('/:(?! )|[|,]/', $literal))
        ->intersect($names)
        ->values()
        ->all();
}

it('keeps the name of every permission', function (string $enum, array $names) {
    expect(array_column($enum::cases(), 'value', 'name'))->toBe($names);
})->with([
    'eveapi' => [EveapiPermission::class, [
        'Assets' => 'assets',
        'Members' => 'members',
        'Contacts' => 'contacts',
        'WalletJournals' => 'wallet_journals',
        'Contracts' => 'contracts',
        'Skills' => 'skills',
        'Mails' => 'mails',
        'CorporationHistory' => 'corporation_history',
        'QueueManager' => 'queue.manager',
        'ManageRecruitment' => 'can open or close corporations for recruitment',
        'ReviewApplications' => 'can accept or deny applications',
    ]],
    'auth' => [AuthPermission::class, [
        'Superuser' => 'superuser',
        'AdministrateAccessControlGroups' => 'administrate access control groups',
        'ViewAccessControlGroups' => 'view access control groups',
    ]],
    'web' => [WebPermission::class, [
        'ViewAccessControl' => 'view access control',
        'ViewMemberTracking' => 'view member tracking',
        'ViewMemberCompliance' => 'view member compliance',
        'ReviewMemberCompliance' => 'member compliance: review user',
        'ManageManualLocations' => 'manage manual locations',
    ]],
]);

it('defines every permission in one module only', function () {
    $names = permissionNames();

    expect(array_values(array_diff_assoc($names, array_unique($names))))->toBe([]);
});

it('lists every permission of a module in order', function (string $enum, array $names) {
    expect(array_column($enum::cases(), 'value'))->toBe($names);
})->with([
    'eveapi' => [EveapiPermission::class, [
        'assets',
        'members',
        'contacts',
        'wallet_journals',
        'contracts',
        'skills',
        'mails',
        'corporation_history',
        'queue.manager',
        'can open or close corporations for recruitment',
        'can accept or deny applications',
    ]],
    'auth' => [AuthPermission::class, [
        'superuser',
        'administrate access control groups',
        'view access control groups',
    ]],
    'web' => [WebPermission::class, [
        'view access control',
        'view member tracking',
        'view member compliance',
        'member compliance: review user',
        'manage manual locations',
    ]],
]);

it('uses the enums instead of literals', function () {
    $directories = array_map(base_path(...), ['app', 'config', 'routes', 'modules/*/config', 'modules/*/routes', 'modules/*/src']);
    $enumFiles = array_map(fn (string $enum): string => (new ReflectionEnum($enum))->getFileName(), PERMISSION_ENUMS);

    $literals = collect(Finder::create()->files()->name('*.php')->in($directories))
        ->reject(fn (SplFileInfo $file): bool => in_array($file->getRealPath(), $enumFiles, true))
        ->mapWithKeys(fn (SplFileInfo $file): array => [str_replace(base_path().'/', '', $file->getPathname()) => permissionLiterals(file_get_contents($file->getPathname()))])
        ->filter();

    expect($literals->all())->toBe([]);
});

it('detects a literal', function (string $code, array $names) {
    expect(permissionLiterals("<?php\n{$code}"))->toBe($names);
})->with([
    'ability' => ['$user->can("superuser");', ['superuser']],
    'name with a colon' => ["\$user->can('member compliance: review user');", ['member compliance: review user']],
    'middleware' => ["CheckAuthorization::class.':view member tracking,director';", ['view member tracking']],
    'middleware with a colon in the name' => ["CheckAuthorization::class.':member compliance: review user,director';", ['member compliance: review user']],
    'interpolated middleware' => ['"{$middleware}:queue.manager,director";', ['queue.manager']],
    'sidebar' => ["'view access control|superuser';", ['view access control', 'superuser']],
    'message' => ["abort(403, 'You are not allowed to administrate access control groups');", []],
    'comment' => ["// 'superuser'", []],
    'relation' => ["\$query->has('assets');", []],
]);
