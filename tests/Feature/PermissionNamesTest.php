<?php

use Seatplus\Auth\Enums\AuthPermission;
use Seatplus\Eveapi\Enums\EveapiPermission;
use Seatplus\Web\Enums\WebPermission;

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
    $names = array_column([...EveapiPermission::cases(), ...AuthPermission::cases(), ...WebPermission::cases()], 'value');

    expect(array_values(array_diff_assoc($names, array_unique($names))))->toBe([]);
});
