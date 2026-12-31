<?php

namespace App\Services;

use App\Facades\LibrenmsConfig;
use Illuminate\Support\Facades\Cache;
use phpseclib4\Net\SSH2;

/**
 * GlusterFS Dashboard (Settings menu > Gluster Dashboard, when Settings > Gluster > enabled is on).
 *
 * Logs in to one Gluster node over SSH (Settings > Gluster) and reads the cluster with the gluster CLI's --xml output:
 * peers, volumes, bricks, self-heal and geo-replication. Nothing is installed on Telequill or on the node.
 */
class TelequillGluster
{
    public static function enabled(): bool
    {
        return (bool) LibrenmsConfig::get('gluster.enabled');
    }

    /**
     * The dashboard data, cached for gluster.cache_seconds.
     *
     * @return array{ok: bool, error?: string, host?: string, fetched_at: string, version?: string, peers?: array, volumes?: array, geo?: array, summary?: array}
     */
    public static function status(bool $refresh = false): array
    {
        $key = 'telequill:gluster:status';
        if ($refresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, max(0, (int) LibrenmsConfig::get('gluster.cache_seconds', 30)), fn (): array => self::collect(self::sshRunner()));
    }

    /**
     * @param  callable(string): array{0: int, 1: string}  $run  runs a gluster command, returns [exit code, output]
     */
    public static function collect(callable $run): array
    {
        $result = ['ok' => false, 'host' => (string) LibrenmsConfig::get('gluster.host'), 'fetched_at' => now()->toDateTimeString()];

        try {
            [$code, $out] = $run('gluster --version');
            if ($code !== 0) {
                return $result + ['error' => self::cliError($out, 'gluster --version')];
            }
            $result['version'] = trim(strtok($out, "\n") ?: '');

            [$code, $out] = $run('gluster pool list --xml');
            if ($code !== 0 || ! ($pool = self::xml($out))) {
                return $result + ['error' => self::cliError($out, 'gluster pool list')];
            }
            $peers = self::peers($pool);

            [$code, $out] = $run('gluster volume info all --xml');
            $volumes = ($code === 0 && ($info = self::xml($out))) ? self::volumes($info) : [];

            [$code, $out] = $run('gluster volume status all detail --xml');
            if ($code === 0 && ($status = self::xml($out))) {
                self::addBrickStatus($volumes, $status);
            }

            foreach ($volumes as &$volume) {
                $volume['heal'] = null;
                if ($volume['started'] && preg_match('/Replicate|Disperse/i', $volume['type'])) {
                    [$code, $out] = $run('gluster volume heal ' . escapeshellarg($volume['name']) . ' info summary --xml');
                    $volume['heal'] = ($code === 0 && ($heal = self::xml($out))) ? self::heal($heal) : null;
                }
            }
            unset($volume);

            [$code, $out] = $run('gluster volume geo-replication status --xml');
            $geo = ($code === 0 && ($geoXml = self::xml($out))) ? self::geoReplication($geoXml) : [];
        } catch (\Throwable $e) {
            return $result + ['error' => $e->getMessage()];
        }

        return array_merge($result, [
            'ok' => true,
            'peers' => $peers,
            'volumes' => $volumes,
            'geo' => $geo,
            'summary' => self::summary($peers, $volumes, $geo),
        ]);
    }

    /**
     * Runs commands on the node set in Settings > Gluster.
     */
    private static function sshRunner(): callable
    {
        $ssh = null;

        return function (string $command) use (&$ssh): array {
            if ($ssh === null) {
                $host = trim((string) LibrenmsConfig::get('gluster.host'));
                $user = (string) LibrenmsConfig::get('gluster.ssh_user');
                if ($host === '' || $user === '') {
                    throw new \RuntimeException(__('Set the Gluster node and its SSH user in Global Settings > Gluster.'));
                }

                $ssh = new SSH2($host, (int) LibrenmsConfig::get('gluster.ssh_port', 22), 10);
                if (! $ssh->login($user, (string) LibrenmsConfig::get('gluster.ssh_pass'))) {
                    throw new \RuntimeException(__('SSH login to :host as :user failed. Check the SSH user and password in Global Settings > Gluster.', ['host' => $host, 'user' => $user]));
                }
                $ssh->setTimeout(30);
                $ssh->enableQuietMode(); // stderr apart from stdout, so it does not break the XML
            }

            $prefix = LibrenmsConfig::get('gluster.sudo') ? 'sudo -n ' : '';
            $out = (string) $ssh->exec($prefix . $command . ' 2>&1');

            return [(int) ($ssh->getExitStatus() ?? 1), $out];
        };
    }

    private static function cliError(string $output, string $command): string
    {
        $output = trim($output);
        if (preg_match('/command not found|No such file/i', $output)) {
            return __('The gluster command was not found on the node. Is GlusterFS installed there?');
        }
        if (preg_match('/password is required|not in the sudoers|permission denied|must be run as root/i', $output)) {
            return __('The gluster command needs root. Log in as root, or turn on "Use sudo" and allow the SSH user to run gluster with sudo without a password.') . ' (' . mb_substr($output, 0, 200) . ')';
        }
        if (preg_match('/Connection failed|glusterd/i', $output)) {
            return __('glusterd is not running on the node, or the node cannot reach it.') . ' (' . mb_substr($output, 0, 200) . ')';
        }

        return "$command: " . mb_substr($output !== '' ? $output : __('no output'), 0, 300);
    }

    private static function xml(string $output): ?\SimpleXMLElement
    {
        $start = strpos($output, '<?xml');
        if ($start === false) {
            $start = strpos($output, '<cliOutput');
        }
        if ($start === false) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string(substr($output, $start), \SimpleXMLElement::class, LIBXML_NONET);
        libxml_use_internal_errors($previous);

        if ($xml === false || (int) $xml->opRet !== 0) {
            return null;
        }

        return $xml;
    }

    public static function peers(\SimpleXMLElement $pool): array
    {
        $peers = [];
        foreach ($pool->peerStatus->peer ?? [] as $peer) {
            $peers[] = [
                'uuid' => (string) $peer->uuid,
                'hostname' => (string) $peer->hostname,
                'connected' => (string) $peer->connected === '1',
                'state' => (string) ($peer->stateStr ?: $peer->state),
            ];
        }

        return $peers;
    }

    public static function volumes(\SimpleXMLElement $info): array
    {
        $volumes = [];
        foreach ($info->volInfo->volumes->volume ?? [] as $volume) {
            $bricks = [];
            foreach ($volume->bricks->brick ?? [] as $brick) {
                $name = (string) ($brick->name ?? $brick);
                $bricks[$name] = ['name' => $name, 'arbiter' => (string) $brick->isArbiter === '1', 'online' => null, 'port' => null, 'size_total' => null, 'size_free' => null];
            }
            $volumes[] = [
                'name' => (string) $volume->name,
                'type' => (string) $volume->typeStr,
                'status' => (string) $volume->statusStr,
                'started' => (string) $volume->statusStr === 'Started',
                'replica' => (int) $volume->replicaCount,
                'brick_count' => (int) $volume->brickCount,
                'transport' => ['tcp', 'rdma', 'tcp,rdma'][(int) $volume->transport] ?? (string) $volume->transport,
                'bricks' => $bricks,
            ];
        }

        return $volumes;
    }

    public static function addBrickStatus(array &$volumes, \SimpleXMLElement $status): void
    {
        $byName = [];
        foreach ($volumes as $i => $volume) {
            $byName[$volume['name']] = $i;
        }

        foreach ($status->volStatus->volumes->volume ?? [] as $volume) {
            $i = $byName[(string) $volume->volName] ?? null;
            if ($i === null) {
                continue;
            }
            foreach ($volume->node ?? [] as $node) {
                $path = (string) $node->path;
                if ($path === '' || $path[0] !== '/') {
                    continue; // self-heal daemon, NFS server, ...: not bricks
                }
                $name = (string) $node->hostname . ':' . $path;
                $volumes[$i]['bricks'][$name] = array_merge($volumes[$i]['bricks'][$name] ?? ['name' => $name, 'arbiter' => false], [
                    'online' => (string) $node->status === '1',
                    'port' => (string) $node->port ?: null,
                    'size_total' => isset($node->sizeTotal) ? (int) $node->sizeTotal : null,
                    'size_free' => isset($node->sizeFree) ? (int) $node->sizeFree : null,
                ]);
            }
        }

        foreach ($volumes as &$volume) {
            $volume['bricks'] = array_values($volume['bricks']);
        }
    }

    public static function heal(\SimpleXMLElement $heal): array
    {
        $bricks = [];
        foreach ($heal->healInfo->bricks->brick ?? [] as $brick) {
            $bricks[] = [
                'name' => (string) $brick->name,
                'status' => (string) $brick->status,
                'pending' => (int) ($brick->totalNumberOfEntries ?? $brick->numberOfEntries),
                'split_brain' => (int) $brick->numberOfEntriesInSplitBrain,
            ];
        }

        return [
            'bricks' => $bricks,
            'pending' => array_sum(array_column($bricks, 'pending')),
            'split_brain' => array_sum(array_column($bricks, 'split_brain')),
        ];
    }

    public static function geoReplication(\SimpleXMLElement $geo): array
    {
        $pairs = [];
        foreach ($geo->geoRep->volume ?? [] as $volume) {
            foreach ($volume->sessions->session ?? [] as $session) {
                foreach ($session->pair ?? [] as $pair) {
                    $field = fn (string ...$names): string => (string) (array_values(array_filter(array_map(fn ($n) => (string) $pair->{$n}, $names)))[0] ?? '');
                    $pairs[] = [
                        'volume' => (string) $volume->name,
                        'primary_node' => $field('primary_node', 'master_node'),
                        'primary_brick' => $field('primary_brick', 'master_brick'),
                        'secondary' => $field('secondary', 'slave'),
                        'secondary_node' => $field('secondary_node', 'slave_node'),
                        'status' => (string) $pair->status,
                        'crawl_status' => (string) $pair->crawl_status,
                        'last_synced' => (string) $pair->last_synced,
                    ];
                }
            }
        }

        return $pairs;
    }

    public static function summary(array $peers, array $volumes, array $geo): array
    {
        $bricks = array_merge(...array_map(fn ($v) => $v['bricks'], $volumes ?: [['bricks' => []]]));

        return [
            'peers' => count($peers),
            'peers_connected' => count(array_filter($peers, fn ($p) => $p['connected'])),
            'volumes' => count($volumes),
            'volumes_started' => count(array_filter($volumes, fn ($v) => $v['started'])),
            'bricks' => count($bricks),
            'bricks_online' => count(array_filter($bricks, fn ($b) => $b['online'] === true)),
            'heal_pending' => array_sum(array_map(fn ($v) => $v['heal']['pending'] ?? 0, $volumes)),
            'split_brain' => array_sum(array_map(fn ($v) => $v['heal']['split_brain'] ?? 0, $volumes)),
            'geo_faulty' => count(array_filter($geo, fn ($g) => strcasecmp($g['status'], 'Faulty') === 0)),
        ];
    }
}
