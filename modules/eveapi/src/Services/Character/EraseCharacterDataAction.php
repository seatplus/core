<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\Character;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Seatplus\Eveapi\Enums\CharacterDataType;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\BatchUpdate;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Character\CharacterRole;
use Seatplus\Eveapi\Models\Contacts\Contact;
use Seatplus\Eveapi\Models\Contacts\Label;
use Seatplus\Eveapi\Models\Contracts\Contract;
use Seatplus\Eveapi\Models\Contracts\ContractItem;
use Seatplus\Eveapi\Models\LocationRefreshToken;
use Seatplus\Eveapi\Models\Mail\Mail;
use Seatplus\Eveapi\Models\Mail\MailRecipients;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Models\Skills\Skill;
use Seatplus\Eveapi\Models\Skills\SkillQueue;
use Seatplus\Eveapi\Models\Wallet\Balance;
use Seatplus\Eveapi\Models\Wallet\WalletJournal;
use Seatplus\Eveapi\Models\Wallet\WalletTransaction;

class EraseCharacterDataAction
{
    /** @param  list<CharacterDataType>  $types */
    public function execute(int $characterId, array $types): void
    {
        DB::transaction(function () use ($characterId, $types): void {
            $this->eraseAccess($characterId);

            foreach ($types as $type) {
                match ($type) {
                    CharacterDataType::Mails => $this->eraseMails($characterId),
                    CharacterDataType::Contracts => $this->eraseContracts($characterId),
                    default => collect($this->queries($type, [$characterId]))->each(fn (Builder $query) => $query->delete()),
                };
            }

            if (in_array(CharacterDataType::Skills, $types, true)) {
                CharacterInfo::query()->whereKey($characterId)->update(['total_sp' => null, 'unallocated_sp' => null]);
            }
        });
    }

    /** @param  list<int>  $characterIds */
    public function count(CharacterDataType $type, array $characterIds): int
    {
        return collect($this->queries($type, $characterIds))->sum(fn (Builder $query): int => $query->count());
    }

    private function eraseAccess(int $characterId): void
    {
        // Through the model, because its observer removes the cached access token.
        RefreshToken::withTrashed()->find($characterId)?->forceDelete();

        CharacterRole::query()->whereKey($characterId)->delete();
        LocationRefreshToken::query()->where('character_id', $characterId)->delete();
        BatchUpdate::query()->where('batchable_type', CharacterInfo::class)->where('batchable_id', $characterId)->delete();
    }

    private function eraseMails(int $characterId): void
    {
        $this->mailRecipients([$characterId])->pluck('mail_id')->chunk(1000)->each(function (Collection $mailIds) use ($characterId): void {
            $this->mailRecipients([$characterId])->whereIn('mail_id', $mailIds)->delete();

            // Without a token nobody imported the mail for that recipient, who is then only an address in it.
            $sharedMailIds = MailRecipients::query()
                ->whereIn('mail_id', $mailIds)
                ->where('receivable_type', CharacterInfo::class)
                ->whereIn('receivable_id', RefreshToken::withTrashed()->select('character_id'))
                ->pluck('mail_id');
            $ownMailIds = $mailIds->diff($sharedMailIds);

            MailRecipients::query()->whereIn('mail_id', $ownMailIds)->delete();
            Mail::query()->whereIn('id', $ownMailIds)->delete();
        });
    }

    private function eraseContracts(int $characterId): void
    {
        $this->contractables([$characterId])->pluck('contract_id')->chunk(1000)->each(function (Collection $contractIds) use ($characterId): void {
            $this->contractables([$characterId])->whereIn('contract_id', $contractIds)->delete();

            $ownContractIds = $contractIds->diff(
                DB::table('contractables')->whereIn('contract_id', $contractIds)->pluck('contract_id')
            );

            ContractItem::query()->whereIn('contract_id', $ownContractIds)->delete();
            Contract::query()->whereIn('contract_id', $ownContractIds)->delete();
        });
    }

    /**
     * @param  list<int>  $characterIds
     * @return list<Builder>
     */
    private function queries(CharacterDataType $type, array $characterIds): array
    {
        return match ($type) {
            CharacterDataType::Mails => [$this->mailRecipients($characterIds)],
            CharacterDataType::Contracts => [$this->contractables($characterIds)],
            CharacterDataType::Contacts => [
                $this->owned(Contact::query()->toBase(), 'contactable', $characterIds),
                $this->owned(Label::query()->toBase(), 'labelable', $characterIds),
            ],
            CharacterDataType::Wallet => [
                $this->owned(WalletJournal::query()->toBase(), 'wallet_journable', $characterIds),
                $this->owned(WalletTransaction::query()->toBase(), 'wallet_transactionable', $characterIds),
                $this->owned(Balance::query()->toBase(), 'balanceable', $characterIds),
            ],
            CharacterDataType::Assets => [$this->owned(Asset::query()->toBase(), 'assetable', $characterIds)],
            CharacterDataType::Skills => [
                Skill::query()->whereIn('character_id', $characterIds)->toBase(),
                SkillQueue::query()->whereIn('character_id', $characterIds)->toBase(),
            ],
        };
    }

    /** @param  list<int>  $characterIds */
    private function mailRecipients(array $characterIds): Builder
    {
        return $this->owned(MailRecipients::query()->toBase(), 'receivable', $characterIds);
    }

    /** @param  list<int>  $characterIds */
    private function contractables(array $characterIds): Builder
    {
        return $this->owned(DB::table('contractables'), 'contractable', $characterIds);
    }

    /** @param  list<int>  $characterIds */
    private function owned(Builder $query, string $morph, array $characterIds): Builder
    {
        return $query->where("{$morph}_type", CharacterInfo::class)->whereIn("{$morph}_id", $characterIds);
    }
}
