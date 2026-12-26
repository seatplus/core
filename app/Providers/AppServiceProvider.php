<?php

namespace App\Providers;

use App\Exceptions\NotReady;
use App\Upgrade\Installation;
use App\Upgrade\ReleaseVersion;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Seatplus\Eveapi\Services\SeatplusVersion;

class AppServiceProvider extends ServiceProvider
{
    #[\Override]
    public function register(): void
    {
        $this->app->bind(ReleaseVersion::class, fn (): ReleaseVersion => ReleaseVersion::parse(SeatplusVersion::current()));
        $this->app->when(Installation::class)->needs('$migrator')->give('migrator');
    }

    public function boot(): void
    {
        Event::listen(DiagnosingHealth::class, fn () => $this->app->make(Installation::class)->ensureReady());

        AboutCommand::add('Seatplus', fn (): array => $this->about($this->app->make(Installation::class)));
    }

    /** @return array<string, string> */
    private function about(Installation $installation): array
    {
        return [
            'Image version' => $this->app->make(ReleaseVersion::class)->name,
            'Installed version' => rescue($installation->currentVersion(...), report: false) ?? 'none recorded',
            'Readiness' => $this->readiness($installation),
        ];
    }

    private function readiness(Installation $installation): string
    {
        try {
            $installation->ensureReady();
        } catch (NotReady $notReady) {
            return "not ready, {$notReady->getMessage()}";
        }

        return 'ready';
    }
}
