<?php

namespace Seatplus\Web\Services\Plugins;

readonly class Plugin
{
    public function __construct(
        public string $name,
        public ?string $version,
        public string $displayName,
        public ?string $docs,
        public ?string $uninstallCommand,
    ) {}
}
