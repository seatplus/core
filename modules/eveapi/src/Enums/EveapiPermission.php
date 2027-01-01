<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Enums;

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
}
