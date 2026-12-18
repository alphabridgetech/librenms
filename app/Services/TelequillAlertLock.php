<?php

namespace App\Services;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The trap handler and the poller can check the alert rules of the same device at the
 * same time; this runs them one after the other so a state change isn't recorded and
 * forwarded twice.
 */
class TelequillAlertLock
{
    private const SECONDS = 60;
    private const WAIT = 30;

    /**
     * Run $callback holding the device lock; skipped when another process keeps it too long
     */
    public static function run(int $deviceId, callable $callback): void
    {
        try {
            self::lock($deviceId)->block(self::WAIT, $callback);
        } catch (LockTimeoutException) {
            Log::warning("Alert rules for device $deviceId are still being checked by another process, skipping");
        }
    }

    /**
     * Take the device lock until this process ends (snmptrap.php checks the alert rules last)
     */
    public static function holdUntilExit(int $deviceId): void
    {
        $lock = self::lock($deviceId);
        try {
            $lock->block(self::WAIT);
        } catch (LockTimeoutException) {
            Log::warning("Alert rules for device $deviceId are still being checked by another process");

            return;
        }

        register_shutdown_function(fn () => $lock->release());
    }

    private static function lock(int $deviceId): Lock
    {
        return Cache::lock('alert-rules-device-' . $deviceId, self::SECONDS);
    }
}
