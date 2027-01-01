<?php

declare(strict_types=1);

namespace Seatplus\Auth\Enums;

enum AuthPermission: string
{
    case Superuser = 'superuser';
    case AdministrateAccessControlGroups = 'administrate access control groups';
    case ViewAccessControlGroups = 'view access control groups';
}
