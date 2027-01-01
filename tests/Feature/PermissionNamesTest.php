<?php

use Seatplus\Auth\Enums\AuthPermission;
use Seatplus\Eveapi\Enums\EveapiPermission;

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
]);
