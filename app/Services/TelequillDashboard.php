<?php

namespace App\Services;

use App\Facades\LibrenmsConfig;
use App\Models\Device;
use App\Models\Port;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LibreNMS\Enum\AlertState;
use LibreNMS\Util\Number;

/**
 * Data for the Telequill home dashboard (resources/views/overview/custom/telequill.blade.php).
 * Read-only queries; every query is limited to what the user is allowed to see.
 */
class TelequillDashboard
{
    public const RANGES = ['1h' => 3600, '24h' => 86400, '7d' => 604800, '30d' => 2592000];

    public static function build(User $user, string $range = '24h'): array
    {
        $deviceIds = Device::hasAccess($user)->pluck('device_id');

        return [
            'range' => array_key_exists($range, self::RANGES) ? $range : '24h',
            'devices' => self::devices($user),
            'licence' => self::licence(),
            'ports' => self::ports($user),
            'alerts' => self::alerts($deviceIds),
            'traffic' => self::traffic($user),
            'poller' => self::poller($user),
            'recentAlerts' => self::recentAlerts($deviceIds),
            'health' => self::health($user),
            'models' => self::models($user),
            'topPorts' => self::topPorts($user),
        ];
    }

    private static function devices(User $user): array
    {
        $base = Device::hasAccess($user)->isNotDisabled();
        $up = (clone $base)->isUp()->count();
        $down = (clone $base)->isDown()->count();

        return ['total' => (clone $base)->count(), 'up' => $up, 'down' => $down];
    }

    private static function licence(): ?array
    {
        try {
            $usage = LicenceLimits::usage();
        } catch (\Throwable) {
            return null;
        }

        return [
            'used' => $usage['devices']['used'] ?? 0,
            'limit' => $usage['devices']['limit'] ?? null,
            'status' => $usage['status'] ?? null,
        ];
    }

    private static function ports(User $user): array
    {
        $base = Port::hasAccess($user)->where('ports.deleted', 0);
        $total = (clone $base)->count();
        $up = (clone $base)->isUp()->count();
        $down = (clone $base)->isDown()->count();

        return ['total' => $total, 'up' => $up, 'down' => $down, 'unused' => max($total - $up - $down, 0)];
    }

    /** Open (not recovered, not acknowledged) alerts by rule severity. */
    private static function alerts($deviceIds): array
    {
        $rows = DB::table('alerts')
            ->join('alert_rules', 'alert_rules.id', '=', 'alerts.rule_id')
            ->whereIn('alerts.device_id', $deviceIds)
            ->whereNotIn('alerts.state', [AlertState::RECOVERED, AlertState::ACKNOWLEDGED])
            ->select('alert_rules.severity', DB::raw('count(*) as n'))
            ->groupBy('alert_rules.severity')
            ->pluck('n', 'severity');

        $critical = (int) ($rows['critical'] ?? 0);
        $warning = (int) ($rows['warning'] ?? 0);

        return ['total' => (int) $rows->sum(), 'critical' => $critical, 'warning' => $warning, 'other' => (int) $rows->sum() - $critical - $warning];
    }

    private static function traffic(User $user): array
    {
        $sum = Port::hasAccess($user)
            ->where('ports.deleted', 0)
            ->selectRaw('COALESCE(SUM(ifInOctets_rate),0)*8 as bits_in, COALESCE(SUM(ifOutOctets_rate),0)*8 as bits_out')
            ->first();

        $in = (float) ($sum->bits_in ?? 0);
        $out = (float) ($sum->bits_out ?? 0);

        return [
            'total' => Number::formatSi($in + $out, 2, 0, 'bps'),
            'in' => Number::formatSi($in, 2, 0, 'bps'),
            'out' => Number::formatSi($out, 2, 0, 'bps'),
        ];
    }

    private static function poller(User $user): array
    {
        $frequency = (int) LibrenmsConfig::get('service_poller_frequency', 300) ?: 300;
        $base = Device::hasAccess($user)->isNotDisabled()->isUp();

        $avg = (clone $base)->avg('last_polled_timetaken');
        $late = (clone $base)->where(function ($q) use ($frequency) {
            $q->whereNull('last_polled')->orWhere('last_polled', '<', Carbon::now()->subSeconds($frequency * 2));
        })->count();

        return ['avg' => $avg === null ? null : round((float) $avg, 1), 'late' => $late, 'frequency' => $frequency];
    }

    private static function recentAlerts($deviceIds, int $limit = 5): array
    {
        return DB::table('alert_log')
            ->join('alert_rules', 'alert_rules.id', '=', 'alert_log.rule_id')
            ->join('devices', 'devices.device_id', '=', 'alert_log.device_id')
            ->whereIn('alert_log.device_id', $deviceIds)
            ->orderByDesc('alert_log.time_logged')
            ->limit($limit)
            ->get([
                'alert_log.device_id', 'alert_log.state', 'alert_log.time_logged',
                'alert_rules.name as rule', 'alert_rules.severity',
                'devices.hostname', 'devices.sysName', 'devices.display', 'devices.hardware',
            ])
            ->map(function ($row) {
                $recovered = (int) $row->state === AlertState::RECOVERED;

                return [
                    'device_id' => $row->device_id,
                    'title' => ($recovered ? 'Recovered – ' : '') . $row->rule,
                    'device' => $row->display ?: ($row->sysName ?: $row->hostname),
                    'hostname' => $row->hostname,
                    'hardware' => $row->hardware,
                    'level' => $recovered ? 'ok' : ($row->severity === 'critical' ? 'crit' : 'warn'),
                    'label' => $recovered ? 'Cleared' : ucfirst((string) $row->severity),
                    'ago' => Carbon::parse($row->time_logged)->diffForHumans(short: true),
                ];
            })->all();
    }

    /** Down devices first, then the busiest CPUs. */
    private static function health(User $user, int $limit = 6): array
    {
        $cpu = DB::table('processors')
            ->select('device_id', DB::raw('AVG(processor_usage) as cpu'))
            ->groupBy('device_id')
            ->pluck('cpu', 'device_id');

        return Device::hasAccess($user)->isNotDisabled()
            ->get(['device_id', 'hostname', 'sysName', 'display', 'hardware', 'status', 'uptime'])
            ->map(fn (Device $d) => [
                'device' => $d,
                'name' => self::label($d),
                'cpu' => isset($cpu[$d->device_id]) ? (int) round($cpu[$d->device_id]) : null,
                'uptime' => $d->uptime ? self::shortUptime((int) $d->uptime) : null,
                'up' => (bool) $d->status,
            ])
            ->sortBy([['up', 'asc'], [fn ($a, $b) => ($b['cpu'] ?? -1) <=> ($a['cpu'] ?? -1)]])
            ->take($limit)
            ->values()
            ->all();
    }

    private static function models(User $user): array
    {
        $palette = ['#1b2552', '#c9a227', '#2f6fde', '#1f9d55', '#8e6fd8', '#9aa3b5', '#d98a00', '#d64545'];

        $rows = Device::hasAccess($user)->isNotDisabled()
            ->select('hardware', DB::raw('count(*) as n'))
            ->groupBy('hardware')
            ->orderByDesc('n')
            ->get();

        // Keep the chart readable: top 7 models, the rest as "Other".
        $top = $rows->take(7)->map(fn ($r) => ['label' => $r->hardware ?: 'Unknown', 'count' => (int) $r->n]);
        $other = (int) $rows->slice(7)->sum('n');
        if ($other > 0) {
            $top->push(['label' => 'Other', 'count' => $other]);
        }

        $total = max($top->sum('count'), 1);
        $offset = 25; // start at 12 o'clock

        return $top->values()->map(function ($m, $i) use ($palette, $total, &$offset) {
            $pct = $m['count'] / $total * 100;
            $m['color'] = $palette[$i % count($palette)];
            $m['dash'] = round($pct, 2) . ' ' . round(100 - $pct, 2);
            $m['offset'] = round($offset, 2);
            $offset -= $pct;

            return $m;
        })->all();
    }

    private static function topPorts(User $user, int $limit = 5): array
    {
        return Port::hasAccess($user)
            ->where('ports.deleted', 0)
            ->with('device')
            ->orderByRaw('(COALESCE(ifInOctets_rate,0) + COALESCE(ifOutOctets_rate,0)) DESC')
            ->limit($limit)
            ->get()
            ->map(fn (Port $p) => [
                'port' => $p,
                'name' => $p->getShortLabel(),
                'device' => $p->device ? self::label($p->device) : null,
                'in' => Number::formatSi(($p->ifInOctets_rate ?? 0) * 8, 1, 0, 'bps'),
                'out' => Number::formatSi(($p->ifOutOctets_rate ?? 0) * 8, 1, 0, 'bps'),
            ])->all();
    }

    /** Display name, falling back to sysName when the display name is just the IP/hostname. */
    private static function label(Device $device): string
    {
        $name = $device->displayName();

        return ($name === $device->hostname && $device->sysName) ? $device->sysName : $name;
    }

    private static function shortUptime(int $seconds): string
    {
        if ($seconds >= 86400) {
            return intdiv($seconds, 86400) . ' d';
        }
        if ($seconds >= 3600) {
            return intdiv($seconds, 3600) . ' h';
        }

        return intdiv($seconds, 60) . ' m';
    }
}
