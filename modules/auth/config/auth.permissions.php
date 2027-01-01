<?php

use Seatplus\Auth\Enums\AuthPermission;

return array_column(AuthPermission::cases(), 'value');
