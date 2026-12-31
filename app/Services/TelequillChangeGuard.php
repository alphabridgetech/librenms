<?php

namespace App\Services;

use App\Models\Device;
use App\Models\Eventlog;
use Illuminate\Support\Facades\Log;
use LibreNMS\Enum\Severity;

/**
 * Configuration changes that undo themselves when they fail.
 *
 *  1. snapshot: the running-config before the change is saved under storage/app/telequill/config-snapshots/<device>/
 *  2. apply: the commands, in config mode; a command the switch refuses stops the change
 *  3. verify: the caller checks the change took (e.g. the prompt shows the new hostname)
 *  4. passed: write (save); failed: the revert commands, then a check that the running-config is back as it was
 *
 * Nothing is saved before the change is verified, so a failed change that leaves the switch unreachable is also
 * undone by its next reboot (the startup-config is the old one).
 *
 * Every outcome is written to the device's event log.
 */
class TelequillChangeGuard
{
    public const APPLIED = 'applied';
    public const REVERTED = 'reverted';
    public const REVERT_FAILED = 'revert_failed';
    public const NOT_CHANGED = 'not_changed';

    /**
     * @param  string  $what  what the change does, for messages ("hostname to Core1")
     * @param  callable(string $before, TelequillSwitchCli $cli): string[]  $commands  config-mode commands; gets the running-config before the change
     * @param  callable(TelequillSwitchCli $cli): ?string  $verify  null when the change took, else why not
     * @param  callable(string $before, TelequillSwitchCli $cli): string[]  $revert  config-mode commands that undo it
     * @param  bool  $save  write the running-config to the startup-config when the change passed
     * @return array{outcome: string, ok: bool, message: string, details: string, snapshot: ?string}
     */
    public static function apply(Device $device, string $what, callable $commands, callable $verify, callable $revert, bool $save = true): array
    {
        $snapshot = null;
        $log = [];

        try {
            $cli = new TelequillSwitchCli($device);
        } catch (\Throwable $e) {
            return self::finish($device, self::NOT_CHANGED, "Could not change $what: " . $e->getMessage(), '', null);
        }

        try {
            // 1. snapshot
            $before = $cli->send('show running-config');
            if (count(explode("\n", $before)) < 5) {
                return self::finish($device, self::NOT_CHANGED, "Could not change $what: the running-config could not be read, so nothing was changed.", $before, null);
            }
            $snapshot = self::saveSnapshot($device, 'before', $before);

            // 2. apply
            $error = self::configure($cli, $commands($before, $cli), $log);

            // 3. verify
            $error ??= $verify($cli);

            if ($error === null) {
                if ($save) {
                    // saving can take 30 s or more on these switches
                    $out = $cli->send('write', '/[#>]\s*$|\[?[yY]\/[nN]\]?|confirm/i', (int) config('telequill.change_guard_save_timeout', 120));
                    if (preg_match('/[yY]\/[nN]|confirm/i', $out)) {
                        $out .= "\n" . $cli->send('y');
                    }
                    $log[] = "write\n$out";
                    if ($cli->refused($out)) {
                        return self::finish($device, self::APPLIED, ucfirst($what) . ' is changed, but saving it failed: it is lost at the next reboot.', implode("\n", $log), $snapshot, Severity::Warning);
                    }
                }
                $cli->close();

                return self::finish($device, self::APPLIED, ucfirst($what) . ' is changed' . ($save ? ' and saved.' : ' (not saved).'), implode("\n", $log), $snapshot);
            }

            // 4. revert
            $log[] = "FAILED: $error";
            $revertError = self::configure($cli, $revert($before, $cli), $log);
            $after = $cli->send('show running-config');
            self::saveSnapshot($device, 'after-revert', $after);
            $diff = self::globalDiff($before, $after);
            $cli->close();

            if ($revertError === null && $diff === []) {
                return self::finish($device, self::REVERTED, "Changing $what failed ($error). The change was undone: the switch is as it was before.", implode("\n", $log), $snapshot, Severity::Warning);
            }

            return self::finish($device, self::REVERT_FAILED, "Changing $what failed ($error), and undoing it did not fully work" . ($diff ? ': ' . implode('; ', array_slice($diff, 0, 5)) : ": $revertError") . '. Nothing was saved, so a reboot brings back the old configuration.', implode("\n", $log), $snapshot, Severity::Error);
        } catch (\Throwable $e) {
            // the session broke during the change (the switch may have become unreachable): nothing was saved
            return self::finish($device, self::REVERT_FAILED, "Changing $what was interrupted: " . $e->getMessage() . '. Nothing was saved, so a reboot of the switch brings back the old configuration.', implode("\n", $log), $snapshot, Severity::Error);
        }
    }

    /**
     * Runs commands in config mode; returns why it stopped, or null.
     */
    private static function configure(TelequillSwitchCli $cli, array $commands, array &$log): ?string
    {
        if ($commands === []) {
            return null;
        }

        $cli->leaveConfigMode();
        $out = $cli->send('config');
        $log[] = "config\n$out";
        if ($cli->refused($out) || ! $cli->inConfigMode()) {
            return "the switch did not enter config mode";
        }

        $error = null;
        foreach ($commands as $command) {
            $out = $cli->send($command);
            $log[] = "$command\n$out";
            if ($cli->refused($out)) {
                $error = "the switch refused '$command': " . trim(preg_replace('/\s+/', ' ', str_replace('^', '', $out)));
                break;
            }
        }

        $log[] = 'exit';
        $cli->leaveConfigMode();

        return $error;
    }

    /**
     * Global (not indented) lines that differ, as "+ line" (only after) and "- line" (only before).
     *
     * @return string[]
     */
    public static function globalDiff(string $before, string $after): array
    {
        $lines = function (string $config): array {
            return array_values(array_filter(array_map('rtrim', explode("\n", $config)), function (string $line): bool {
                return $line !== '' && ! preg_match('/^(\s|!|Building configuration|Current configuration)/', $line);
            }));
        };
        $b = $lines($before);
        $a = $lines($after);

        return array_merge(
            array_map(fn ($l) => "+ $l", array_values(array_diff($a, $b))),
            array_map(fn ($l) => "- $l", array_values(array_diff($b, $a))),
        );
    }

    private static function saveSnapshot(Device $device, string $label, string $config): string
    {
        $dir = storage_path("app/telequill/config-snapshots/{$device->device_id}");
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $file = "$dir/" . now()->format('Ymd_His') . "_$label.txt";
        file_put_contents($file, $config);

        return $file;
    }

    private static function finish(Device $device, string $outcome, string $message, string $details, ?string $snapshot, Severity $severity = Severity::Ok): array
    {
        if ($outcome !== self::APPLIED || $severity !== Severity::Ok) {
            $severity = $outcome === self::NOT_CHANGED ? Severity::Warning : $severity;
        }
        try {
            Eventlog::log('Configuration: ' . $message, $device, 'config', $severity);
        } catch (\Throwable $e) {
            Log::warning('Telequill change guard: could not write the event log: ' . $e->getMessage());
        }
        Log::info("Telequill change guard {$device->hostname}: $outcome: $message", ['details' => $details, 'snapshot' => $snapshot]);

        return [
            'outcome' => $outcome,
            'ok' => $outcome === self::APPLIED,
            'message' => $message,
            'details' => $details,
            'snapshot' => $snapshot,
        ];
    }
}
