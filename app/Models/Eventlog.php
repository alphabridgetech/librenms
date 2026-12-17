<?php

/**
 * Eventlog.php
 *
 * -Description-
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 *
 * @link       https://www.librenms.org
 *
 * @copyright  2018 Tony Murray
 * @author     Tony Murray <murraytony@gmail.com>
 */

namespace App\Models;

use App\Models\Traits\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use LibreNMS\Enum\Severity;

class Eventlog extends DeviceRelatedModel
{
    use Filterable;
    use HasFactory;

    protected $table = 'eventlog';
    protected $primaryKey = 'event_id';
    public $timestamps = false;
    protected $fillable = ['datetime', 'device_id', 'message', 'type', 'reference', 'username', 'severity'];

    /** @var string[] */
    protected array $filterable = ['device_id', 'type', 'port', 'search'];

    /**
     * @param  Device|null  $device  limit the port choices to this device and leave out the device filter
     * @return array<array{key: string, label: string, type: string, search?: bool, endpoint?: string, params?: array<string, string|int>}>
     */
    public static function filterFieldDefinitions(?Device $device = null): array
    {
        $fields = [
            ['key' => 'search', 'label' => __('Message'), 'type' => 'text', 'search' => true],
            ['key' => 'type', 'label' => __('Type'), 'type' => 'select', 'endpoint' => route('ajax.select.eventlog'), 'params' => ['field' => 'type']],
            ['key' => 'port', 'label' => __('Port'), 'type' => 'select', 'endpoint' => route('ajax.select.port'), 'params' => $device instanceof Device ? ['device' => $device->device_id] : []],
        ];

        if (! $device instanceof Device) {
            $fields[] = ['key' => 'device_id', 'label' => __('Device'), 'type' => 'select', 'endpoint' => route('ajax.select.device')];
        }

        return $fields;
    }

    /**
     * Match the message, or the label of the port of interface events
     *
     * @param  Builder<static>  $query
     * @param  array{operator?: string, wildcard?: string, not?: bool, null?: bool, set?: bool}  $config
     */
    public function filterSearch(Builder $query, mixed $value, array $config): void
    {
        $positive = ['not' => false] + $config;

        // empty checks only apply to the message
        $ports = ($config['null'] ?? false) ? null : Port::query()->select('port_id')->where(function (Builder $query) use ($value, $positive): void {
            foreach (['ifName', 'ifAlias', 'ifDescr'] as $column) {
                $this->applyQueryLogic($query, $column, $value, $positive, 'or');
            }
        });

        $match = fn (Builder $query) => $query
            ->where(fn (Builder $query) => $this->applyQueryLogic($query, $this->qualifyColumn('message'), $value, $positive))
            ->when($ports, fn (Builder $query, $ports) => $query->orWhere(fn (Builder $query) => $query
                ->whereNotNull('eventlog.type')
                ->where('eventlog.type', 'interface')
                ->whereIn('eventlog.reference', $ports)));

        ($config['not'] ?? false) ? $query->whereNot($match) : $query->where($match);
    }

    /**
     * Interface events of the port
     *
     * @param  Builder<static>  $query
     * @param  array{operator?: string, wildcard?: string, not?: bool, null?: bool, set?: bool}  $config
     */
    public function filterPort(Builder $query, mixed $value, array $config): void
    {
        $positive = ['not' => false] + $config;
        $match = fn (Builder $query) => $query
            ->whereNotNull('eventlog.type')
            ->where('eventlog.type', 'interface')
            ->where(fn (Builder $query) => $this->applyQueryLogic($query, 'eventlog.reference', $value, $positive));

        ($config['not'] ?? false) ? $query->whereNot($match) : $query->where($match);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'severity' => Severity::class,
        ];
    }

    // ---- Helper Functions ----
    /**
     * This is used to be able to mock _log()
     *
     * @see _log()
     *
     * @param  string  $text  message describing the event
     * @param  Device|int|null  $device  related device
     * @param  string  $type  brief category for this event. Examples: sensor, state, stp, system, temperature, interface
     * @param  Severity  $severity  1: ok, 2: info, 3: notice, 4: warning, 5: critical, 0: unknown
     * @param  int|string|null  $reference  the id of the referenced entity.  Supported types: interface
     */
    public static function log(string $text, Device|int|null $device = null, ?string $type = null, Severity $severity = Severity::Info, int|string|null $reference = null): void
    {
        $model = app()->make(Eventlog::class);
        $model->_log($text, $device, $type, $severity, $reference);
    }

    /**
     * Log events to the event table
     */
    public function _log(string $text, Device|int|null $device = null, ?string $type = null, Severity $severity = Severity::Info, int|string|null $reference = null): void
    {
        Log::channel('event')->log(
            $severity->toLogLevel(),
            $text,
            [
                'device_id' => $device instanceof Device ? $device->device_id : $device,
                'type' => $type,
                'severity' => $severity,
                'reference' => $reference,
                'username' => Auth::user()->username ?? '',
            ],
        );

        // Telequill: build an (unsaved) copy of the entry for syslog forwarding
        $log = new static([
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
                \App\Jobs\PollDevice::dispatchSync($deviceModel->device_id, ['ports' => true]);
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

    // ---- Define Relationships ----

    public function related(): MorphTo
    {
        return $this->morphTo('related', 'type', 'reference');
    }
}
