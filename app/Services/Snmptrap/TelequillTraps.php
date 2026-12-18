<?php

namespace App\Services\Snmptrap;

use App\Facades\LibrenmsConfig;
use App\Models\Device;
use App\Services\TelequillAlertLock;
use LibreNMS\Alert\AlertRules;
use LibreNMS\Interfaces\SnmptrapHandler;
use LibreNMS\Snmptrap\Forwarder;
use LibreNMS\Snmptrap\Handlers\Fallback;
use LibreNMS\Snmptrap\Trap;

/**
 * Telequill trap handling around the LibreNMS handlers: forwards every trap
 * (snmptrap_forward_host), drops switch login traps, always checks the alert rules
 * and polls the device right away.
 */
class TelequillTraps
{
    /**
     * Trap OIDs that are dropped without logging, alerting or polling
     * (switch user login notifications)
     */
    public const IGNORED_TRAP_OIDS = [
        'SNMPv2-SMI::enterprises.58158.9.188.6.1',
    ];

    /**
     * The LibreNMS handler for $oid, wrapped
     */
    public static function handlerFor(SnmptrapHandler $handler, string $oid): SnmptrapHandler
    {
        if (in_array($oid, self::IGNORED_TRAP_OIDS, true)) {
            return new IgnoredTrapHandler;
        }

        return $handler instanceof Fallback ? new TelequillFallbackTrapHandler($handler) : new TelequillTrapHandler($handler);
    }

    public static function handle(SnmptrapHandler $handler, Device $device, Trap $trap, bool $fallback): void
    {
        Forwarder::forward($trap);
        $handler->handle($device, $trap);

        // LibreNMS checks the alert rules after the handler; hold the device until then
        TelequillAlertLock::holdUntilExit($device->device_id);

        // evaluate alert rules right away so alerts and SNMP forwarding don't wait for the poller
        if ($fallback && LibrenmsConfig::get('snmptraps.eventlog', 'unhandled') == 'none') {
            (new AlertRules($device))->run();
        }

        self::pollInBackground($device);
    }

    /**
     * Traps LibreNMS stops at before picking a handler (unknown device, snmptrapd without MIBs)
     * are still forwarded: LibreNMS logs them, with the raw trap, using these messages.
     */
    public static function forwardUnhandled(string $message, array $context): void
    {
        $raw = null;
        if ($message === 'Could not find device for trap') {
            $raw = $context['trap_text'] ?? null;
        } elseif (str_starts_with($message, 'Misconfigured MIBS or MIBDIRS for snmptrapd') && str_contains($message, ' : ')) {
            $raw = substr($message, strpos($message, ' : ') + 3);
        }

        if (is_string($raw) && $raw !== '') {
            Forwarder::forward(new Trap($raw));
        }
    }

    private static function pollInBackground(Device $device): void
    {
        $targetIp = $device->ip ?: $device->hostname ?: $device->device_id;
        $pollerPath = base_path('poller.php');
        // snmptrapd runs as root, poll as librenms so the rrd files stay writable for the dispatcher
        $asUser = function_exists('posix_geteuid') && posix_geteuid() === 0 ? 's6-setuidgid librenms ' : '';
        $cmd = sprintf('%sphp %s -h %s > /dev/null 2>&1 &', $asUser, escapeshellarg($pollerPath), escapeshellarg((string) $targetIp));
        exec($cmd);
    }
}
