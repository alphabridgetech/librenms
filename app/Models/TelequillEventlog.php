<?php

namespace App\Models;

use Illuminate\Support\Facades\Auth;
use LibreNMS\Enum\Severity;

/**
 * Event log writes with Telequill extras: real-time syslog forwarding and an
 * immediate ports poll on linkUp / linkDown traps.
 * TelequillServiceProvider makes Eventlog::log() use this class.
 */
class TelequillEventlog extends Eventlog
{
    public function _log(string $text, Device|int|null $device = null, ?string $type = null, Severity $severity = Severity::Info, int|string|null $reference = null): void
    {
        parent::_log($text, $device, $type, $severity, $reference);

        // Telequill: build an (unsaved) copy of the entry for syslog forwarding
        $log = new Eventlog([
            'reference' => $reference,
            'type' => $type,
            'datetime' => \Illuminate\Support\Carbon::now(),
            'severity' => $severity,
            'message' => $text,
            'username' => Auth::user()->username ?? '',
        ]);

        // Real-time Syslog Forwarding
        if (\App\Facades\LibrenmsConfig::has('eventlog_forward_syslog_host')) {
            $this->forwardSingleToSyslog($log, $device);
        }

        // Trigger immediate poller run for ports if this is a linkUp/linkDown SNMP trap log
        if ($type === 'interface' && (str_contains($text, 'SNMP Trap: linkUp') || str_contains($text, 'SNMP Trap: linkDown'))) {
            $deviceModel = null;
            if ($device instanceof \App\Models\Device) {
                $deviceModel = $device;
            } elseif (is_numeric($device)) {
                $deviceModel = \App\Models\Device::find($device);
            }

            if ($deviceModel) {
                $port = \App\Models\Port::find($reference);
                $interfaceName = $port ? ($port->ifName ?: $port->ifDescr) : 'unknown';
                \Illuminate\Support\Facades\Log::warning("Triggering immediate ports poll for device: {$deviceModel->hostname}, interface: {$interfaceName} due to event: {$text}");
                \App\Jobs\PollDevice::dispatchSync($deviceModel->device_id, new \LibreNMS\Util\ModuleList(['ports' => true]));
            }
        }
    }

    protected function forwardSingleToSyslog(Eventlog $log, Device|int|null $device): void
    {
        $rawHosts = \App\Facades\LibrenmsConfig::get('eventlog_forward_syslog_host');
        $port = (int) \App\Facades\LibrenmsConfig::get('eventlog_forward_syslog_port', 514);

        if (empty($rawHosts)) {
            return;
        }

        $targetHosts = array_filter(array_map('trim', preg_split('/[\s,]+/', $rawHosts)));
        if (empty($targetHosts)) {
            return;
        }

        $priority = 24 + match ($log->severity) {
            Severity::Ok => 6,
            Severity::Info => 6,
            Severity::Notice => 5,
            Severity::Warning => 4,
            Severity::Error => 3,
            default => 6,
        };

        $deviceModel = null;
        if ($device instanceof \App\Models\Device) {
            $deviceModel = $device;
        } elseif (is_numeric($device)) {
            $deviceModel = \App\Models\Device::find($device);
        }

        $hostname = $deviceModel ? $deviceModel->hostname : 'localhost';
        $username = $log->username ? " [user: {$log->username}]" : '';
        $timestamp = \Illuminate\Support\Carbon::parse($log->datetime)->format('M d H:i:s');
        $syslog_msg = "<{$priority}>{$timestamp} {$hostname} telequill_eventlog[{$log->type}]: {$log->message}{$username}";

        foreach ($targetHosts as $ip) {
            $targetIp = $ip;
            if (! filter_var($targetIp, FILTER_VALIDATE_IP)) {
                if (! preg_match('/^([a-z0-9]+(-[a-z0-9]+)*\.)+[a-z]{2,}$/i', $targetIp) && ! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/i', $targetIp)) {
                    continue;
                }
                $resolved_ip = gethostbyname($targetIp);
                if ($resolved_ip === $targetIp) {
                    continue;
                }
                $targetIp = $resolved_ip;
            }

            if (($socket = socket_create(AF_INET, SOCK_DGRAM, SOL_UDP)) !== false) {
                socket_sendto($socket, $syslog_msg, strlen($syslog_msg), 0, $targetIp, $port);
                socket_close($socket);
            }
        }
    }
}
