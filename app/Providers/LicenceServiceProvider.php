<?php

namespace App\Providers;

use App\Models\Device;
use App\Models\User;
use App\Observers\LicenceObserver;
use App\Services\LicenceLimits;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/** Licence user / switch limits - see App\Services\LicenceLimits. */
class LicenceServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Device::observe(LicenceObserver::class);
        User::observe(LicenceObserver::class);

        if ($this->app->runningInConsole()) {
            $this->commands([\App\Console\Commands\LicenceEnforce::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->call(fn () => LicenceLimits::enforce())
                ->everyFiveMinutes()
                ->name('licence-limits')
                ->withoutOverlapping();
        });
    }
}
