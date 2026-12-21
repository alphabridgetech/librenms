<?php

namespace App\Services;

use App\Actions\Device\AddFoundDeviceResult;
use App\Jobs\AddScannedHost;
use Generator;
use LibreNMS\Enum\DeviceAddOutcome;
use LibreNMS\Scan\HostProbe;
use LibreNMS\Scan\KnownAddresses;
use LibreNMS\Scan\NetworkScanner;
use LibreNMS\Scan\PingBatch;
use LibreNMS\Scan\ScanOptions;
use LibreNMS\Util\IP;

/**
 * Scan networks like LibreNMS\Scan\NetworkScanner::scan(), but add nothing: a host that can be
 * added is reported with the AddScannedHost job that would add it, so the user picks the hosts first.
 * Used by Devices > Auto Discovery (App\Http\Controllers\Telequill\DeviceAutoDiscoveryController).
 *
 * The loop follows NetworkScanner (LibreNMS 4216a38ce4), whose helpers are private:
 * compare with it when LibreNMS changes how a scan probes.
 */
class TelequillProbeScanner
{
    private const int BATCH_SIZE = 256;

    public function __construct(
        private readonly NetworkScanner $networkScanner,
        private readonly KnownAddresses $knownAddresses,
    ) {
    }

    /**
     * @param  IP[]  $networks
     * @param  callable(string, AddScannedHost|AddFoundDeviceResult): void  $onResult  called once for every address
     */
    public function probe(array $networks, ScanOptions $options, callable $onResult): void
    {
        /** @var HostProbe[] $probes */
        $probes = [];
        /** @var PingBatch[] $pings */
        $pings = [];

        $check = function () use (&$probes, &$pings, $onResult): void {
            $finished = false;

            foreach ($pings as $key => $ping) {
                if ($ping->poll()) {
                    unset($pings[$key]);
                }
            }

            foreach ($probes as $key => $probe) {
                $result = $probe->result();
                if ($result !== null) {
                    unset($probes[$key]);
                    $finished = true;
                    $onResult($probe->ip, $result instanceof AddScannedHost ? $result : new AddFoundDeviceResult($result));
                }
            }

            if (! $finished) {
                usleep(10000);
            }
        };

        foreach ($this->batches($this->networkScanner->withoutOverlaps($networks)) as $batch) {
            $batch = $this->withoutSkipped($batch, $options, $onResult);
            $ping = $options->icmpEnabled && $batch !== [] ? new PingBatch($batch) : null;
            if ($ping instanceof PingBatch) {
                $pings[] = $ping;
            }

            foreach ($batch as $ip) {
                while (count($probes) >= $options->concurrency) {
                    $check();
                }

                $probes[] = new HostProbe($ip, $options, $ping);
            }
        }

        while ($probes !== []) {
            $check();
        }
    }

    /**
     * Report the excluded and known addresses instead of probing them.
     *
     * @param  string[]  $batch
     * @return string[] the addresses to probe
     */
    private function withoutSkipped(array $batch, ScanOptions $options, callable $onResult): array
    {
        $probe = $batch;
        if ($options->excludedNetworks !== []) {
            $probe = [];
            foreach ($batch as $ip) {
                if (IP::parse($ip)->inNetworks($options->excludedNetworks)) {
                    $onResult($ip, new AddFoundDeviceResult(DeviceAddOutcome::Excluded));
                } else {
                    $probe[] = $ip;
                }
            }
        }

        $known = $probe === [] ? [] : $this->knownAddresses->find($probe);
        foreach ($known as $ip => $hostname) {
            $onResult($ip, new AddFoundDeviceResult(DeviceAddOutcome::Known, trans('exceptions.host_exists.hostname_exists', ['hostname' => $hostname])));
        }

        return array_values(array_diff($probe, array_keys($known)));
    }

    /**
     * @param  IP[]  $networks
     * @return Generator<int, string[]>
     */
    private function batches(array $networks): Generator
    {
        $batch = [];

        foreach ($networks as $network) {
            foreach ($network as $ip) {
                $batch[] = $ip;

                if (count($batch) === self::BATCH_SIZE) {
                    yield $batch;
                    $batch = [];
                }
            }
        }

        if ($batch !== []) {
            yield $batch;
        }
    }
}
