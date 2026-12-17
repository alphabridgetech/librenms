<?php

namespace App\Providers;

use App\Facades\LibrenmsConfig;
use App\Models\Device;
use App\Models\Eventlog;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use LibreNMS\Enum\Severity;
use Symfony\Component\Process\Process;

/**
 * Telequill: run the network scan (snmp-scan.py / "lnms scan") on a schedule.
 *
 * The interval is the "Network scan interval (minutes)" setting on
 * Settings > Discovery > Network Discovery (config key autodiscovery.scan_interval).
 * 0 (default) = off. Changing it takes effect without restarting anything: the
 * scheduler wakes every minute and checks whether the interval has elapsed.
 * Scans the subnets in the "Autodiscovery Networks" setting (nets).
 */
class TelequillScanScheduleProvider extends ServiceProvider
{
    private const LAST_RUN_KEY = 'telequill_autodiscovery_scan_last';

    public function boot(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->call(fn () => self::runIfDue())
                ->everyMinute()
                ->name('telequill-autodiscovery-scan')
                ->withoutOverlapping(120);
        });
    }

    public static function runIfDue(): void
    {
        $minutes = (int) LibrenmsConfig::get('autodiscovery.scan_interval', 0);
        if ($minutes < 1 || empty(LibrenmsConfig::get('nets'))) {
            return;
        }

        $last = Cache::get(self::LAST_RUN_KEY);
        if ($last && $last->diffInMinutes(now(), true) < $minutes) {
            return;
        }
        Cache::put(self::LAST_RUN_KEY, now(), now()->addDays(7));

        // snmp-scan.py adds devices without recording where they came from, so note
        // the existing devices first and log an event for every new one afterwards.
        $before = Device::pluck('device_id')->all();

        $process = new Process([base_path('snmp-scan.py'), '-t', '32']);
        $process->setTimeout(null)->run();

        foreach (Device::whereNotIn('device_id', $before)->get() as $device) {
            Eventlog::log(
                "Device {$device->hostname} added by Telequill network scan (every {$minutes} min)",
                $device,
                'discovery',
                Severity::Ok
            );
        }

        $log = rtrim(LibrenmsConfig::get('log_dir', storage_path('logs')), '/') . '/autodiscovery-scan.log';
        @file_put_contents($log, '[' . now() . '] exit=' . $process->getExitCode() . "\n" . $process->getOutput() . $process->getErrorOutput() . "\n", FILE_APPEND);
        Log::info('Telequill network scan finished', ['exit' => $process->getExitCode()]);
    }
}
