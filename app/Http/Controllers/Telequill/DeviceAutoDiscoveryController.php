<?php

namespace App\Http\Controllers\Telequill;

use App\Actions\Device\AddFoundDeviceResult;
use App\Facades\LibrenmsConfig;
use App\Http\Controllers\FirstRunController;
use App\Jobs\AddScannedHost;
use App\Models\Device;
use App\Models\Secret;
use App\Services\TelequillAnsibleInventory;
use App\Services\TelequillProbeScanner;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use LibreNMS\Enum\DeviceAddOutcome;
use LibreNMS\Enum\SecretType;
use LibreNMS\Scan\LocalNetworks;
use LibreNMS\Scan\NetworkScanner;
use LibreNMS\Scan\ScanOptions;
use LibreNMS\Util\Binaries;
use LibreNMS\Util\IP;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Devices > Auto Discovery: scan a subnet, list the devices found, then add the ones the user picks.
 *
 * The page and the SNMP credentials step are LibreNMS' first run (FirstRunController). Unlike the
 * first run, the scan adds nothing (App\Services\TelequillProbeScanner) and the networks come with
 * the request, so the nets setting is not changed. add() then adds the chosen hosts a few at a time
 * with LibreNMS' own AddScannedHost job, the way a first run scan adds them.
 */
class DeviceAutoDiscoveryController extends FirstRunController
{
    /** hosts added per add() request, the page sends the selection in batches and shows progress */
    public const ADD_BATCH = 5;

    public function index(Request $request, LocalNetworks $localNetworks): View
    {
        /** @var \Illuminate\View\View $firstRun */
        $firstRun = parent::index($request, $localNetworks);
        $data = $firstRun->getData();

        $data['config']['networks'] = [];
        $data['config']['networks_suggested'] = false;
        $data['config']['add_batch'] = self::ADD_BATCH;
        $data['config']['urls'] = [
            'credentials' => route('first-run.credentials'),
            'scan' => route('telequill.auto-discovery.scan'),
            'add' => route('telequill.auto-discovery.add'),
        ];

        return view('telequill.device.auto-discovery', $data);
    }

    /**
     * Probe the networks of the request; every address is streamed as a line of JSON, nothing is added.
     */
    public function scan(Request $request, NetworkScanner $scanner, Binaries $binaries): StreamedResponse
    {
        $this->authorizeDiscovery();

        $validated = $request->validate([
            'networks' => ['required', 'array', 'min:1', 'max:32'],
            'networks.*' => ['required', 'string', 'distinct', function (string $attribute, mixed $value, \Closure $fail): void {
                if (IP::parse((string) $value, true) === null || ! str_contains((string) $value, '/')) {
                    $fail(__('first_run.networks.invalid', ['network' => $value]));
                }
            }],
            'ping_fallback' => ['boolean'],
        ]);

        $networks = $scanner->withoutOverlaps(array_map(fn (string $network): IP => IP::parse($network, true), $validated['networks']));
        $total = array_sum(array_map(fn (IP $network): int|float => $network->addressCount(), $networks));
        if ($total > self::MAX_ADDRESSES) {
            throw ValidationException::withMessages(['networks' => __('first_run.networks.too_large', [
                'count' => number_format($total),
                'max' => number_format(self::MAX_ADDRESSES),
            ])]);
        }

        $options = ScanOptions::fromConfig(
            excludedNetworks: $this->excludedNetworks(),
            pollerGroup: (int) LibrenmsConfig::get('default_poller_group', 0),
            pingFallback: $request->boolean('ping_fallback'),
        );
        $missing = array_keys(array_filter([
            'fping' => $options->icmpEnabled,
            'snmpget' => $options->snmpConfigs !== [],
        ], fn (bool $required, string $binary): bool => $required && $binaries->find($binary) === null, ARRAY_FILTER_USE_BOTH));
        if ($missing !== []) {
            throw ValidationException::withMessages(['networks' => __('first_run.scan.missing_binary', ['binary' => implode(', ', $missing)])]);
        }

        $probeScanner = app(TelequillProbeScanner::class);

        return new StreamedResponse(function () use ($probeScanner, $networks, $options, $total): void {
            set_time_limit(0);
            while (ob_get_level() > 0) {
                ob_end_flush();
            }

            $start = microtime(true);
            $this->sendLine(['type' => 'start', 'total' => $total, 'icmp' => $options->icmpEnabled]);

            try {
                $probeScanner->probe($networks, $options, function (string $ip, AddScannedHost|AddFoundDeviceResult $result): void {
                    $this->sendLine($result instanceof AddScannedHost ? [
                        'type' => 'result',
                        'ip' => $ip,
                        'outcome' => 'Found',
                        'message' => $result->snmpSecretId === null ? __('Replies to ping only') : 'SNMP ' . ($result->snmpVersion ?? ''),
                        'host' => [
                            'ip' => $ip,
                            'secret_id' => $result->snmpSecretId,
                            'snmp_version' => $result->snmpVersion,
                            'pingable' => $result->pingable,
                        ],
                    ] : $this->outcomeLine($ip, $result));
                });
                $this->sendLine(['type' => 'done', 'seconds' => round(microtime(true) - $start, 1)]);
            } catch (Throwable $throwable) {
                Log::error('Auto discovery scan failed: ' . $throwable->getMessage(), ['exception' => $throwable]);
                $this->sendLine(['type' => 'error', 'message' => $throwable->getMessage()]);
            }
        }, 200, [
            'Content-Type' => 'application/x-ndjson',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * Add hosts a scan found, with the credential the scan found them with.
     */
    public function add(Request $request): JsonResponse
    {
        $this->authorizeDiscovery();

        $validated = $request->validate([
            'hosts' => ['required', 'array', 'min:1', 'max:' . self::ADD_BATCH],
            'hosts.*.ip' => ['required', 'ip'],
            'hosts.*.secret_id' => ['nullable', 'integer'],
            'hosts.*.snmp_version' => ['nullable', 'in:v1,v2c,v3'],
            'hosts.*.pingable' => ['boolean'],
            'ssh_user' => ['nullable', 'string', 'max:255', 'required_with:ssh_pass'],
            'ssh_pass' => ['nullable', 'string', 'max:255', 'required_with:ssh_user'],
        ]);

        // only a default SNMP credential, the scan tries no other
        $defaults = array_map(intval(...), (array) LibrenmsConfig::get('snmp.default_credentials', []));
        foreach ($validated['hosts'] as $index => $host) {
            if (isset($host['secret_id'])) {
                if (! in_array((int) $host['secret_id'], $defaults, true)) {
                    throw ValidationException::withMessages(["hosts.$index.secret_id" => __('The SNMP credential is not one of the default credentials, scan again.')]);
                }
                Secret::resolveForTypes((int) $host['secret_id'], [SecretType::SnmpCommunity, SecretType::SnmpV3], $request->user(), "hosts.$index.secret_id");
            }
        }

        set_time_limit(0);
        $pollerGroup = (int) LibrenmsConfig::get('default_poller_group', 0);
        $results = [];
        foreach ($validated['hosts'] as $host) {
            $job = new AddScannedHost(
                ip: $host['ip'],
                snmpSecretId: isset($host['secret_id']) ? (int) $host['secret_id'] : null,
                pingable: (bool) ($host['pingable'] ?? false),
                pollerGroup: $pollerGroup,
                snmpVersion: $host['snmp_version'] ?? null,
            );

            try {
                $result = Bus::dispatchNow($job);
            } catch (Throwable $exception) {
                Log::error("Auto discovery failed to add {$host['ip']}: " . $exception->getMessage(), ['exception' => $exception]);
                $result = new AddFoundDeviceResult(DeviceAddOutcome::Error, $exception->getMessage());
            }

            // the SSH login and Ansible inventory file the Configuration tab needs, as on the Add Device page
            if ($result->added() && $result->device instanceof Device && ! empty($validated['ssh_user']) && ! empty($validated['ssh_pass'])) {
                $result->device->forceFill(['ssh_user' => $validated['ssh_user'], 'ssh_pass' => $validated['ssh_pass']])->save();
                TelequillAnsibleInventory::sync($result->device);
            }

            $results[] = $this->outcomeLine($host['ip'], $result);
        }

        return response()->json(['results' => $results]);
    }

    private function authorizeDiscovery(): void
    {
        $this->authorize('settings.update');
        $this->authorize('create', Device::class);
        $this->authorize('create', Secret::class);
    }

    /**
     * @return array<string, mixed> like the first run result lines
     */
    private function outcomeLine(string $ip, AddFoundDeviceResult $result): array
    {
        $line = ['type' => 'result', 'ip' => $ip, 'outcome' => $result->outcome->name];

        if ($result->outcome === DeviceAddOutcome::Unreachable && $result->message !== '') {
            $line['outcome'] = DeviceAddOutcome::Error->name;
            $line['message'] = implode(' ', array_filter(array_map(trim(...), explode(PHP_EOL, $result->message))));
        } elseif (in_array($result->outcome, [DeviceAddOutcome::Added, DeviceAddOutcome::Known, DeviceAddOutcome::Error], true)) {
            $line['message'] = strtok($result->message, PHP_EOL) ?: $result->outcome->description();
        }

        $device = $result->device;
        if ($device instanceof Device) {
            $line['device'] = [
                'name' => $device->display,
                'sysName' => $device->sysName,
                'os' => LibrenmsConfig::getOsSetting($device->os, 'text', $device->os),
                'hardware' => $device->hardware,
                'logo' => $device->logo(),
                'url' => route('device.overview', ['device' => $device]),
            ];
        }

        return $line;
    }

    /**
     * @param  array<string, mixed>  $line
     */
    private function sendLine(array $line): void
    {
        echo json_encode($line, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
        flush();
    }

    /**
     * @return string[] autodiscovery.nets-exclude, like a LibreNMS scan
     */
    private function excludedNetworks(): array
    {
        return array_values(array_filter((array) LibrenmsConfig::get('autodiscovery.nets-exclude', []), fn ($network): bool => IP::parse((string) $network, true) !== null));
    }
}
