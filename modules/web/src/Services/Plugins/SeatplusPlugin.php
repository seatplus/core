<?php

namespace Seatplus\Web\Services\Plugins;

use BackedEnum;
use Seatplus\Web\Services\Sidebar\Sidebar;

abstract class SeatplusPlugin
{
    abstract public function package(): string;

    /** @return list<BackedEnum|string> */
    public function permissions(): array
    {
        return [];
    }

    public function sidebar(Sidebar $sidebar): void {}
}
