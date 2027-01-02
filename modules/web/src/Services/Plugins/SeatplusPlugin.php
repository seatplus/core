<?php

namespace Seatplus\Web\Services\Plugins;

use BackedEnum;
use Illuminate\Contracts\Queue\ShouldQueue;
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

    /** @return list<class-string<ShouldQueue>> */
    public function scheduledJobs(): array
    {
        return [];
    }
}
