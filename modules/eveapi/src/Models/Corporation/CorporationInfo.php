<?php

declare(strict_types=1);

/*
 * MIT License
 *
 * Copyright (c) 2019, 2020, 2021 Felix Huber
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to deal
 * in the Software without restriction, including without limitation the rights
 * to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in all
 * copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 * OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
 * SOFTWARE.
 */

namespace Seatplus\Eveapi\Models\Corporation;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Seatplus\Eveapi\Models\Alliance\AllianceInfo;
use Seatplus\Eveapi\Models\Application;
use Seatplus\Eveapi\Models\Character\CharacterAffiliation;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Contacts\Contact;
use Seatplus\Eveapi\Models\Contacts\Label;
use Seatplus\Eveapi\Models\SsoScopes;
use Seatplus\Eveapi\Models\Wallet\Balance;
use Seatplus\Eveapi\Models\Wallet\WalletJournal;
use Seatplus\Eveapi\Models\Wallet\WalletTransaction;

#[Unguarded]
class CorporationInfo extends Model
{
    use HasFactory;

    public const int DOOMHEIM_ID = 1_000_001;

    /**
     * @var string
     */
    protected $primaryKey = 'corporation_id';

    /** @return HasManyThrough<CharacterInfo, CharacterAffiliation, $this> */
    public function characters(): HasManyThrough
    {
        return $this->hasManyThrough(
            CharacterInfo::class,
            CharacterAffiliation::class,
            'corporation_id',
            'character_id',
            'corporation_id',
            'character_id'
        );
    }

    /** @return MorphOne<SsoScopes, $this> */
    public function ssoScopes(): MorphOne
    {
        return $this->morphOne(SsoScopes::class, 'morphable');
    }

    /** @return BelongsTo<AllianceInfo, $this> */
    public function alliance(): BelongsTo
    {
        return $this->belongsTo(AllianceInfo::class, 'alliance_id', 'alliance_id');
    }

    /** @return HasMany<Application, $this> */
    public function candidates(): HasMany
    {
        return $this->hasMany(Application::class, 'corporation_id', 'corporation_id');
    }

    /** @return MorphMany<Contact, $this> */
    public function contacts(): MorphMany
    {
        return $this->morphMany(Contact::class, 'contactable');
    }

    /** @return MorphMany<Label, $this> */
    public function labels(): MorphMany
    {
        return $this->morphMany(Label::class, 'labelable');
    }

    /** @return HasMany<CorporationMemberTracking, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(CorporationMemberTracking::class, 'corporation_id', 'corporation_id');
    }

    /** @return MorphMany<Balance, $this> */
    public function wallets(): MorphMany
    {
        return $this->morphMany(Balance::class, 'balanceable');
    }

    /** @return MorphMany<WalletJournal, $this> */
    public function walletJournals(): MorphMany
    {
        return $this->morphMany(WalletJournal::class, 'wallet_journable');
    }

    /** @return MorphMany<WalletTransaction, $this> */
    public function walletTransactions(): MorphMany
    {
        return $this->morphMany(WalletTransaction::class, 'wallet_transactionable');
    }

    #[\Override]
    protected function casts(): array
    {
        return [
            'corporation_id' => 'integer',
            'alliance_id' => 'integer',
        ];
    }
}
