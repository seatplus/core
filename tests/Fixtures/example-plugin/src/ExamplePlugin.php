<?php

namespace Acme\ExamplePlugin;

use Seatplus\Web\Services\Plugins\SeatplusPlugin;
use Seatplus\Web\Services\Sidebar\Sidebar;

class ExamplePlugin extends SeatplusPlugin
{
    public function package(): string
    {
        return 'acme/example-plugin';
    }

    public function permissions(): array
    {
        return ['view example plugin'];
    }

    public function sidebar(Sidebar $sidebar): void
    {
        $sidebar->add(
            category: 'corporation',
            name: 'Example',
            route: 'example-plugin.index',
            icon: 'PuzzlePieceIcon',
            permission: 'view example plugin',
        );
    }
}
