<?php

declare(strict_types=1);

use Seatplus\Eveapi\Enums\EveapiPermission;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Character\CorporationHistory;
use Seatplus\Eveapi\Models\Contacts\Contact;
use Seatplus\Eveapi\Models\Contracts\Contract;
use Seatplus\Eveapi\Models\Corporation\CorporationMemberTracking;
use Seatplus\Eveapi\Models\Mail\Mail;
use Seatplus\Eveapi\Models\Skills\Skill;
use Seatplus\Eveapi\Models\Wallet\WalletJournal;

it('names the permission of a model', function (string $model, string $permission) {
    expect(EveapiPermission::forModel($model)?->value)->toBe($permission);
})->with([
    [Asset::class, 'assets'],
    [CorporationMemberTracking::class, 'members'],
    [Contact::class, 'contacts'],
    [WalletJournal::class, 'wallet_journals'],
    [Contract::class, 'contracts'],
    [CorporationHistory::class, 'corporation_history'],
    [Skill::class, 'skills'],
    [Mail::class, 'mails'],
]);

it('names no permission for another model', function (string $model) {
    expect(EveapiPermission::forModel($model))->toBeNull();
})->with(['model without a permission' => CharacterInfo::class, 'permission name' => 'assets', 'empty' => '']);
