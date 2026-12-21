<?php

namespace App\Services;

use App\Models\Device;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Yaml\Yaml;
use Throwable;

/**
 * The per device Ansible inventory file (hosts/<hostname>.yml) the Configuration playbooks log in to the switch with,
 * see App\Services\SwitchSsh.
 *
 * Every device gets one, however it was added: TelequillServiceProvider writes it when a device is created or its
 * address or SSH login changes. The SSH login is the device's own, or else the default one
 * (Settings > Default SNMP > SSH user / password).
 */
class TelequillAnsibleInventory
{
    public static function file(Device $device): string
    {
        return self::fileFor((string) $device->hostname);
    }

    public static function fileFor(string $hostname): string
    {
        return TelequillDefaults::ansiblePath('hosts') . '/' . basename($hostname) . '.yml';
    }

    /**
     * Writes the inventory file, or removes it when there is no SSH login at all (neither the device's nor a default one).
     */
    public static function sync(Device $device): void
    {
        $file = self::file($device);
        [$user, $password] = self::login($device);

        if ($user === '' || $password === '') {
            if (is_file($file)) {
                unlink($file);
            }

            return;
        }

        File::ensureDirectoryExists(dirname($file));
        file_put_contents($file, Yaml::dump(self::inventory($device, $user, $password), 10, 2));
    }

    /**
     * sync() for model events: a file that cannot be written is logged, it never stops a device being added or saved.
     */
    public static function syncQuietly(Device $device): void
    {
        try {
            self::sync($device);
        } catch (Throwable $exception) {
            Log::error("Could not write the Ansible inventory file of {$device->hostname}: " . $exception->getMessage());
        }
    }

    /**
     * @return array{0: string, 1: string} the device's own SSH login, or the default one
     */
    private static function login(Device $device): array
    {
        if ($device->ssh_user && $device->ssh_pass) {
            return [(string) $device->ssh_user, (string) $device->ssh_pass];
        }

        return [TelequillDefaults::sshUser(), TelequillDefaults::sshPassword()];
    }

    /**
     * @return array{all: array{children: array{alphabridge_devices: array{hosts: array{bridge1: array<string, string>}}}}}
     */
    private static function inventory(Device $device, string $user, string $password): array
    {
        return [
            'all' => [
                'children' => [
                    'alphabridge_devices' => [
                        'hosts' => [
                            'bridge1' => [
                                'ansible_host' => (string) ($device->ip ?: $device->hostname),
                                'ansible_user' => $user,
                                'ansible_password' => $password,
                                'ansible_connection' => 'local',
                                'ansible_python_interpreter' => '/usr/bin/python3',
                                'os' => (string) $device->os,
                                'snmpver' => 'v2c',
                                'community' => (string) $device->community,
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
