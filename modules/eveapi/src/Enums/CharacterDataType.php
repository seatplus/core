<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Enums;

enum CharacterDataType: string
{
    case Mails = 'mails';
    case Contacts = 'contacts';
    case Wallet = 'wallet';
    case Contracts = 'contracts';
    case Assets = 'assets';
    case Skills = 'skills';
}
