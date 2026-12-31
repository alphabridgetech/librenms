<?php

namespace App\Services;

use App\Models\Device;

/**
 * "Poll all now" on the Devices page: polls every enabled device at once, in the background.
 *
 * Runs `lnms device:poll <id>` for each device, config('telequill.poll_all_concurrency') at a time, detached from the
 * web request. The regular poller keeps its schedule.
 */
class TelequillPollAll
{
    /** in the background shell's command line, to find a run that is still going */
    private const MARKER = 'telequill-poll-all';

    public static function running(): bool
    {
        // [t]elequill...: the pattern does not match the shell that runs pgrep itself
        return trim((string) shell_exec('pgrep -f ' . escapeshellarg('[' . self::MARKER[0] . ']' . substr(self::MARKER, 1)))) !== '';
    }

    /**
     * @return int the number of devices being polled
     */
    public static function start(): int
    {
        $ids = Device::where('disabled', 0)->orderBy('device_id')->pluck('device_id')->all();
        if ($ids === []) {
            return 0;
        }

        $concurrency = max(1, (int) config('telequill.poll_all_concurrency'));
        $poll = escapeshellarg(PHP_BINDIR . '/php') . ' ' . escapeshellarg(base_path('lnms')) . ' device:poll {} -q';
        $script = 'printf "%s\n" "$@" | xargs -P ' . $concurrency . ' -I{} ' . $poll;

        $command = 'cd ' . escapeshellarg(base_path())
            . ' && setsid nohup sh -c ' . escapeshellarg($script) . ' ' . self::MARKER . ' ' . implode(' ', array_map('intval', $ids))
            . ' >> ' . escapeshellarg(storage_path('logs/telequill-poll-all.log')) . ' 2>&1 < /dev/null &';

        exec($command);

        return count($ids);
    }
}
