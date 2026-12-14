<?php

namespace App\Services;

use App\Models\Device;
use App\Models\Eventlog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use LibreNMS\Enum\AlertState;
use LibreNMS\Util\Url;

/**
 * Read-only data for the Telequill device page (Design B).
 * Nothing here changes data; the original LibreNMS overview panels are still rendered under it.
 */
class TelequillDeviceSummary
{
    public const RANGES = ['1h' => 3600, '24h' => 86400, '7d' => 604800, '30d' => 2592000];

    private const VIRTUAL_TYPES = ['l2vlan', 'l3ipvlan', 'propVirtual', 'softwareLoopback', 'ieee8023adLag', 'tunnel', 'other', 'mplsTunnel'];

    /** Profile panel: shown on every device tab. */
    public static function profile(Device $device): array
    {
        $name = $device->displayName();
        if ($name === $device->hostname && $device->sysName) {
            $name = $device->sysName;
        }

        return [
            'name' => $name,
            'ip' => $device->overwrite_ip ?: ($device->ip ?: $device->hostname),
            'hardware' => $device->hardware,
            'version' => $device->version,
            'serial' => $device->serial,
            'uptime' => $device->status ? self::uptime((int) $device->uptime) : null,
            'up' => (bool) $device->status,
            'disabled' => (bool) $device->disabled,
            'last_polled' => $device->last_polled,
            'last_discovered' => $device->last_discovered,
            'alerts' => self::alerts($device),
            'can_update' => Gate::allows('update', $device),
        ];
    }

    /** Overview tab body. */
    public static function overview(Device $device, string $range = '24h'): array
    {
        $range = array_key_exists($range, self::RANGES) ? $range : '24h';

        return [
            'range' => $range,
            'ports' => self::ports($device),
            'cpu' => self::cpu($device),
            'memory' => self::memory($device),
            'traffic' => Url::lazyGraphTag([
                'type' => 'device_bits',
                'device' => $device->device_id,
                'from' => time() - self::RANGES[$range],
                'to' => time(),
                'width' => 900,
                'height' => 200,
                'legend' => 'no',
            ]),
            'panel' => self::frontPanel($device),
            'env' => self::environment($device),
            'optics' => self::optics($device),
            'events' => self::events($device),
        ];
    }

    private static function alerts(Device $device): array
    {
        $open = DB::table('alerts')
            ->join('alert_rules', 'alert_rules.id', '=', 'alerts.rule_id')
            ->where('alerts.device_id', $device->device_id)
            ->whereNotIn('alerts.state', [AlertState::RECOVERED, AlertState::ACKNOWLEDGED])
            ->selectRaw('alert_rules.severity, COUNT(*) c')
            ->groupBy('alert_rules.severity')
            ->pluck('c', 'severity');

        return ['total' => (int) $open->sum(), 'critical' => (int) ($open['critical'] ?? 0), 'warning' => (int) ($open['warning'] ?? 0)];
    }

    private static function ports(Device $device): array
    {
        $r = $device->ports()->where('deleted', 0)
            ->selectRaw("SUM(ifAdminStatus = 'down') AS off, SUM(ifAdminStatus <> 'down' AND ifOperStatus = 'up') AS up, SUM(ifAdminStatus <> 'down' AND ifOperStatus <> 'up') AS down, COUNT(*) AS total")
            ->first();

        return ['up' => (int) $r->up, 'down' => (int) $r->down, 'off' => (int) $r->off, 'total' => (int) $r->total];
    }

    private static function cpu(Device $device): ?int
    {
        $avg = $device->processors()->avg('processor_usage');

        return $avg === null ? null : (int) round($avg);
    }

    private static function memory(Device $device): ?array
    {
        $pool = $device->mempools()->orderByRaw("mempool_class = 'system' DESC")->orderBy('mempool_index')->first();

        return $pool ? ['perc' => (int) round($pool->mempool_perc), 'descr' => $pool->mempool_descr] : null;
    }

    /**
     * Physical ports laid out like the switch face: copper ports odd on top / even below,
     * optical ports (with a transceiver, or 10G+ names) in a separate block on the right.
     */
    private static function frontPanel(Device $device): array
    {
        $sfpPortIds = DB::table('transceivers')->where('device_id', $device->device_id)->pluck('port_id')->filter()->all();

        $ports = $device->ports()->where('deleted', 0)
            ->whereNotIn('ifType', self::VIRTUAL_TYPES)
            ->orderBy('ifIndex')->limit(128)->get()
            ->map(function ($port) use ($sfpPortIds) {
                preg_match('/(\d+)$/', (string) $port->ifName, $m);

                return [
                    'label' => $m[1] ?? $port->ifIndex,
                    'name' => $port->ifName ?: $port->ifDescr,
                    'alias' => $port->ifAlias !== $port->ifName ? (string) $port->ifAlias : '',
                    'state' => $port->ifAdminStatus === 'down' ? 'off' : ($port->ifOperStatus === 'up' ? 'up' : 'down'),
                    'sfp' => in_array($port->port_id, $sfpPortIds) || preg_match('/^(T|X|Ten|Forty|Hundred|25G|100G)/i', (string) $port->ifName),
                    'url' => Url::portUrl($port),
                ];
            });

        return [
            'copper' => $ports->where('sfp', false)->values()->all(),
            'sfp' => $ports->where('sfp', true)->values()->all(),
            'total' => $ports->count(),
        ];
    }

    /** Chassis sensors (port transceiver sensors are listed under Optics and in the stock panels). */
    private static function environment(Device $device): array
    {
        $chassis = fn ($q) => $q->where('sensor_descr', 'not like', '%Ethernet%')->where('sensor_index', 'not like', 'ifSfp%');

        $first = function (string $class) use ($device, $chassis) {
            $s = $device->sensors()->where('sensor_class', $class)->where($chassis)->orderBy('sensor_index')->first()
                ?? $device->sensors()->where('sensor_class', $class)->orderBy('sensor_index')->first();

            return $s ? ['value' => round((float) $s->sensor_current, 1), 'high' => $s->sensor_limit !== null ? (float) $s->sensor_limit : null] : null;
        };

        $states = DB::table('sensors')
            ->join('sensors_to_state_indexes', 'sensors_to_state_indexes.sensor_id', '=', 'sensors.sensor_id')
            ->join('state_translations', function ($j) {
                $j->on('state_translations.state_index_id', '=', 'sensors_to_state_indexes.state_index_id')
                    ->whereColumn('state_translations.state_value', 'sensors.sensor_current');
            })
            ->where('sensors.device_id', $device->device_id)
            ->where('sensors.sensor_class', 'state')
            ->get(['sensors.sensor_type', 'sensors.sensor_descr', 'state_translations.state_descr', 'state_translations.state_generic_value']);

        $fanStates = $states->filter(fn ($s) => stripos($s->sensor_type . $s->sensor_descr, 'fan') !== false);
        $fanSpeeds = $device->sensors()->where('sensor_class', 'fanspeed')->get();
        $fans = null;
        if ($fanStates->isNotEmpty()) {
            $fans = ['ok' => $fanStates->where('state_generic_value', 0)->count(), 'total' => $fanStates->count()];
        } elseif ($fanSpeeds->isNotEmpty()) {
            $fans = ['ok' => $fanSpeeds->filter(fn ($f) => $f->sensor_current > 0)->count(), 'total' => $fanSpeeds->count()];
        }
        if ($fans && $fanSpeeds->isNotEmpty()) {
            $fans['rpm'] = (int) round($fanSpeeds->avg('sensor_current'));
        }

        $power = $states->first(fn ($s) => preg_match('/power|psu|pem/i', $s->sensor_type . ' ' . $s->sensor_descr));

        return [
            'temperature' => $first('temperature'),
            'humidity' => $first('humidity'),
            'voltage' => $first('voltage'),
            'fans' => $fans,
            'power' => $power ? [
                'text' => $power->state_descr,
                'class' => [0 => 'ok', 1 => 'warn', 2 => 'crit'][$power->state_generic_value] ?? 'grey',
            ] : null,
        ];
    }

    /** Rx power and temperature per transceiver port (from the dbm / temperature sensors). */
    private static function optics(Device $device): array
    {
        $rows = [];
        foreach ($device->sensors()->whereIn('sensor_class', ['dbm', 'temperature'])->get() as $s) {
            if (! preg_match('/^(\S*Ethernet\S*)\s+(\S+)/i', (string) $s->sensor_descr, $m)) {
                continue;
            }
            $port = $m[1];
            $key = $s->sensor_class === 'temperature' ? 'temp' : (stripos($m[2], 'rx') !== false ? 'rx' : (stripos($m[2], 'tx') !== false ? 'tx' : null));
            if ($key) {
                $rows[$port][$key] = round((float) $s->sensor_current, 2);
            }
        }
        ksort($rows, SORT_NATURAL);

        return $rows;
    }

    private static function events(Device $device): array
    {
        return Eventlog::where('device_id', $device->device_id)
            ->orderByDesc('datetime')->limit(6)->get(['datetime', 'type', 'message', 'severity'])
            ->map(function ($e) {
                $full = trim(strip_tags((string) $e->message));
                $sev = $e->severity instanceof \BackedEnum ? (int) $e->severity->value : (int) $e->severity; // LibreNMS Severity: 1 ok, 2 info, 3 notice, 4 warning, 5 error

                return [
                    'time' => $e->datetime,
                    'message' => self::readableEvent($full),
                    'full' => $full,
                    'type' => $e->type,
                    'class' => $sev >= 5 ? 'crit' : ($sev === 4 ? 'warn' : ($sev === 1 ? 'ok' : 'info')),
                ];
            })->all();
    }

    /** SNMP trap events are "OID {json}": show the human sentence from the varbinds when there is one. */
    private static function readableEvent(string $message): string
    {
        $brace = strpos($message, '{');
        if ($brace !== false && ($vars = json_decode(substr($message, $brace), true)) && is_array($vars)) {
            $texts = array_filter(array_map('strval', $vars), fn ($v) => preg_match('/[A-Za-z]{3,}.*\s.*[A-Za-z]/', $v) && ! preg_match('/^\d{4} \w{3} \d/', $v));
            if ($texts) {
                return (string) end($texts);
            }
        }

        return mb_strimwidth($message, 0, 160, '…');
    }

    private static function uptime(int $seconds): string
    {
        $d = intdiv($seconds, 86400);
        $h = intdiv($seconds % 86400, 3600);
        $m = intdiv($seconds % 3600, 60);

        return $d ? "{$d} d {$h} h" : ($h ? "{$h} h {$m} m" : "{$m} m");
    }
}
