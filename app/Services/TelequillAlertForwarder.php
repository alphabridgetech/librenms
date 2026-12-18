<?php

namespace App\Services;

use App\Facades\DeviceCache;
use App\Models\AlertLog;
use App\Models\AlertRule;
use App\Models\Eventlog;
use LibreNMS\Alert\Transport\Snmpforwarding;
use LibreNMS\Enum\AlertState;
use LibreNMS\Enum\Severity;

/**
 * Forward a fault state change through the SNMP forwarding transport - one trap per
 * faulting entity, ACTIVE when it opens and RECOVERED when it clears (the fault keeps the rows
 * from its last poll, so a recovery carries the ports that were down). Port changes are also
 * written to the event log.
 *
 * Runs for the alert log entries LibreNMS AlertRules writes for each fault transition.
 */
class TelequillAlertForwarder
{
    public static function alertLogCreated(AlertLog $log): void
    {
        $state = $log->state instanceof \BackedEnum ? $log->state->value : (int) $log->state;
        if ($log->fault_id === null || ! in_array($state, [AlertState::ACTIVE, AlertState::RECOVERED], true)) {
            return;
        }

        $rule = AlertRule::find($log->rule_id);
        if (! $rule instanceof AlertRule) {
            return;
        }

        $device = DeviceCache::get($log->device_id);
        $details = is_array($log->details) ? $log->details : [];
        $faults = (array) ($details['rule'] ?? []);

        foreach ($faults as $row) {
            if (isset($row['port_id'])) {
                $portName = $row['ifName'] ?? $row['ifDescr'] ?? 'unknown';
                $state === AlertState::RECOVERED
                    ? Eventlog::log("Port recovered: $portName (Alert: $rule->name)", $device, 'alert', Severity::Ok)
                    : Eventlog::log("Port went down: $portName (Alert: $rule->name)", $device, 'alert', Severity::Warning);
            }
        }

        (new Snmpforwarding())->deliverAlert([
            'device_id' => $device->device_id,
            'rule_id' => $rule->id,
            'name' => $rule->name,
            'state' => $state,
            'severity' => $rule->severity ?? 'critical',
            'faults' => $faults,
        ]);
    }
}
