<?php

declare(strict_types=1);

namespace Seatplus\Web\Enums;

enum WebPermission: string
{
    case ViewAccessControl = 'view access control';
    case ViewMemberTracking = 'view member tracking';
    case ViewMemberCompliance = 'view member compliance';
    case ReviewMemberCompliance = 'member compliance: review user';
    case ManageManualLocations = 'manage manual locations';
}
