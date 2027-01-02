<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Enums;

use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Character\CorporationHistory;
use Seatplus\Eveapi\Models\Contacts\Contact;
use Seatplus\Eveapi\Models\Contracts\Contract;
use Seatplus\Eveapi\Models\Corporation\CorporationMemberTracking;
use Seatplus\Eveapi\Models\Mail\Mail;
use Seatplus\Eveapi\Models\Skills\Skill;
use Seatplus\Eveapi\Models\Wallet\WalletJournal;

enum EveapiPermission: string
{
    case Assets = 'assets';
    case Members = 'members';
    case Contacts = 'contacts';
    case WalletJournals = 'wallet_journals';
    case Contracts = 'contracts';
    case Skills = 'skills';
    case Mails = 'mails';
    case CorporationHistory = 'corporation_history';
    case QueueManager = 'queue.manager';
    case ManageRecruitment = 'can open or close corporations for recruitment';
    case ReviewApplications = 'can accept or deny applications';

    public static function forModel(string $model): ?self
    {
        return match ($model) {
            Asset::class => self::Assets,
            CorporationMemberTracking::class => self::Members,
            Contact::class => self::Contacts,
            WalletJournal::class => self::WalletJournals,
            Contract::class => self::Contracts,
            CorporationHistory::class => self::CorporationHistory,
            Skill::class => self::Skills,
            Mail::class => self::Mails,
            default => null,
        };
    }
}
