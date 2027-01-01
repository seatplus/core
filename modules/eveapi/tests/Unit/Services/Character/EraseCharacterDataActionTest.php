<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Seatplus\Eveapi\Enums\CharacterDataType;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\BatchUpdate;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Character\CharacterRole;
use Seatplus\Eveapi\Models\Contacts\Contact;
use Seatplus\Eveapi\Models\Contacts\ContactLabel;
use Seatplus\Eveapi\Models\Contacts\Label;
use Seatplus\Eveapi\Models\Contracts\Contract;
use Seatplus\Eveapi\Models\Contracts\ContractItem;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\LocationRefreshToken;
use Seatplus\Eveapi\Models\Mail\Mail;
use Seatplus\Eveapi\Models\Mail\MailRecipients;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Models\Skills\Skill;
use Seatplus\Eveapi\Models\Skills\SkillQueue;
use Seatplus\Eveapi\Models\Wallet\Balance;
use Seatplus\Eveapi\Models\Wallet\WalletJournal;
use Seatplus\Eveapi\Models\Wallet\WalletTransaction;
use Seatplus\Eveapi\Services\Character\EraseCharacterDataAction;
use Seatplus\Eveapi\Services\Esi\AccessTokenCache;

function characterWithToken(): CharacterInfo
{
    return Event::fakeFor(function () {
        $character = CharacterInfo::factory()->create(['total_sp' => 5_000_000, 'unallocated_sp' => 1000]);
        RefreshToken::query()->where('character_id', $character->character_id)->firstOr(
            fn () => RefreshToken::factory()->create(['character_id' => $character->character_id])
        );

        return $character;
    });
}

function attachContract(Contract $contract, CharacterInfo|CorporationInfo $owner): void
{
    DB::table('contractables')->insert([
        'contract_id' => $contract->contract_id,
        'contractable_type' => $owner::class,
        'contractable_id' => $owner->getKey(),
    ]);
}

function seedCharacterData(CharacterInfo $character): void
{
    $id = $character->character_id;

    Event::fakeFor(function () use ($character, $id): void {
        Asset::factory()->create(['assetable_id' => $id, 'assetable_type' => CharacterInfo::class]);
        $contact = Contact::factory()->create(['contactable_id' => $id, 'contactable_type' => CharacterInfo::class]);
        ContactLabel::query()->create(['contact_id' => $contact->id, 'label_id' => 1]);
        Label::factory()->create(['labelable_id' => $id, 'labelable_type' => CharacterInfo::class]);
        WalletJournal::factory()->create(['wallet_journable_id' => $id, 'wallet_journable_type' => CharacterInfo::class]);
        WalletTransaction::factory()->create(['wallet_transactionable_id' => $id, 'wallet_transactionable_type' => CharacterInfo::class]);
        Balance::factory()->create(['balanceable_id' => $id, 'balanceable_type' => CharacterInfo::class]);
        Skill::factory()->create(['character_id' => $id]);
        SkillQueue::factory()->create(['character_id' => $id]);
        MailRecipients::factory()->create(['receivable_id' => $id]);

        $contract = Contract::factory()->create();
        ContractItem::factory()->withoutType()->create(['contract_id' => $contract->contract_id]);
        attachContract($contract, $character);
    });
}

/** @return array<string, int> */
function countsPerType(CharacterInfo $character): array
{
    return collect(CharacterDataType::cases())
        ->mapWithKeys(fn (CharacterDataType $type) => [
            $type->value => resolve(EraseCharacterDataAction::class)->count($type, [$character->character_id]),
        ])
        ->all();
}

beforeEach(function () {
    $this->character = characterWithToken();
    $this->action = resolve(EraseCharacterDataAction::class);
});

it('erases only the selected type of the selected character', function (CharacterDataType $type) {
    $otherCharacter = characterWithToken();
    seedCharacterData($this->character);
    seedCharacterData($otherCharacter);
    $before = countsPerType($this->character);

    $this->action->execute($this->character->character_id, [$type]);

    expect($before)->each->toBeGreaterThan(0)
        ->and(countsPerType($this->character))->toBe([...$before, $type->value => 0])
        ->and(countsPerType($otherCharacter))->toBe($before)
        ->and(RefreshToken::query()->whereKey($otherCharacter->character_id)->exists())->toBeTrue();
})->with(CharacterDataType::cases());

it('leaves no rows behind when everything is selected', function () {
    seedCharacterData($this->character);

    $this->action->execute($this->character->character_id, CharacterDataType::cases());

    foreach ([Asset::class, Contact::class, ContactLabel::class, Label::class, WalletJournal::class, WalletTransaction::class, Balance::class, Skill::class, SkillQueue::class, Mail::class, MailRecipients::class, Contract::class, ContractItem::class] as $model) {
        expect($model::query()->count())->toBe(0, $model);
    }

    expect($this->character->refresh())
        ->total_sp->toBeNull()
        ->unallocated_sp->toBeNull();
});

it('keeps the skill points when skills are not selected', function () {
    $this->action->execute($this->character->character_id, [CharacterDataType::Mails]);

    expect($this->character->refresh()->total_sp)->toBe(5_000_000);
});

it('always erases what gives access, also an invalid token', function () {
    $id = $this->character->character_id;
    RefreshToken::query()->find($id)->delete();
    Cache::put(AccessTokenCache::key($id), Crypt::encryptString('secret'));
    CharacterRole::query()->updateOrCreate(['character_id' => $id], ['roles' => ['Director']]);
    LocationRefreshToken::query()->create(['location_id' => 1, 'character_id' => $id]);
    BatchUpdate::query()->updateOrCreate(['batchable_type' => CharacterInfo::class, 'batchable_id' => $id], ['queue' => 'default']);

    $this->action->execute($id, []);

    expect(RefreshToken::withTrashed()->whereKey($id)->exists())->toBeFalse()
        ->and(resolve(AccessTokenCache::class)->get($id))->toBeNull()
        ->and(CharacterRole::query()->whereKey($id)->exists())->toBeFalse()
        ->and(LocationRefreshToken::query()->where('character_id', $id)->exists())->toBeFalse()
        ->and(BatchUpdate::query()->where('batchable_id', $id)->exists())->toBeFalse();
});

it('keeps a mail that another imported character received', function (bool $hasInvalidToken) {
    $otherCharacter = characterWithToken();

    if ($hasInvalidToken) {
        RefreshToken::query()->find($otherCharacter->character_id)->delete();
    }

    $mail = Mail::factory()->create();
    foreach ([$this->character, $otherCharacter] as $recipient) {
        MailRecipients::factory()->create(['mail_id' => $mail->id, 'receivable_id' => $recipient->character_id]);
    }

    $this->action->execute($this->character->character_id, [CharacterDataType::Mails]);

    expect(Mail::query()->whereKey($mail->id)->exists())->toBeTrue()
        ->and(MailRecipients::query()->where('mail_id', $mail->id)->pluck('receivable_id')->all())->toBe([$otherCharacter->character_id]);
})->with(['valid token' => false, 'invalid token' => true]);

it('erases a mail whose other recipients are only addresses', function () {
    $mail = Mail::factory()->create();
    MailRecipients::factory()->create(['mail_id' => $mail->id, 'receivable_id' => $this->character->character_id]);
    MailRecipients::factory()->create(['mail_id' => $mail->id, 'receivable_id' => 90_000_001]);
    MailRecipients::factory()->create(['mail_id' => $mail->id, 'receivable_id' => 98_000_001, 'receivable_type' => CorporationInfo::class]);

    $this->action->execute($this->character->character_id, [CharacterDataType::Mails]);

    expect(Mail::query()->whereKey($mail->id)->exists())->toBeFalse()
        ->and(MailRecipients::query()->where('mail_id', $mail->id)->exists())->toBeFalse();
});

it('keeps a contract that a corporation also has', function () {
    $contract = Contract::factory()->create();
    $item = ContractItem::factory()->withoutType()->create(['contract_id' => $contract->contract_id]);
    attachContract($contract, $this->character);
    attachContract($contract, CorporationInfo::factory()->create());

    $this->action->execute($this->character->character_id, [CharacterDataType::Contracts]);

    expect(Contract::query()->whereKey($contract->contract_id)->exists())->toBeTrue()
        ->and(ContractItem::query()->whereKey($item->record_id)->exists())->toBeTrue()
        ->and(DB::table('contractables')->pluck('contractable_type')->all())->toBe([CorporationInfo::class]);
});
