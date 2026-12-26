<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\Esi;

use Illuminate\Support\Facades\Log;
use Monolog\Level;
use Seatplus\EsiClient\EsiConfiguration;
use Seatplus\EsiClient\Log\LogInterface;

class LaravelEsiLogger implements LogInterface
{
    #[\Override]
    public function log(string $message): void
    {
        $this->write(Level::Info, $message);
    }

    #[\Override]
    public function debug(string $message): void
    {
        $this->write(Level::Debug, $message);
    }

    #[\Override]
    public function warning(string $message): void
    {
        $this->write(Level::Warning, $message);
    }

    #[\Override]
    public function error(string $message): void
    {
        $this->write(Level::Error, $message);
    }

    private function write(Level $level, string $message): void
    {
        if ($level->value < EsiConfiguration::getInstance()->loggerLevel) {
            return;
        }

        // Resolved per call, because esi-client keeps this instance longer than an application lives.
        Log::channel(config('eveapi.config.esi-client.log_channel'))->log($level->toPsrLogLevel(), $message);
    }
}
