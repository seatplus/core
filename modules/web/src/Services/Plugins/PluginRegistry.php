<?php

namespace Seatplus\Web\Services\Plugins;

use Illuminate\Support\Collection;
use Seatplus\Web\Services\Sidebar\Sidebar;

class PluginRegistry
{
    /** @var list<SeatplusPlugin> */
    private array $plugins = [];

    public function __construct(private readonly Sidebar $sidebar) {}

    public function register(SeatplusPlugin $plugin): void
    {
        $this->plugins[] = $plugin;
        $plugin->sidebar($this->sidebar);
    }

    /** @return Collection<int, SeatplusPlugin> */
    public function all(): Collection
    {
        return collect($this->plugins);
    }
}
