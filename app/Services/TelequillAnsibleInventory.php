<?php

namespace App\Services;

use App\Models\Device;
use Symfony\Component\Yaml\Yaml;

/**
 * The per device Ansible inventory file (hosts/<hostname>.yml) the Configuration playbooks log in to the switch with.
 * It exists while the device has an SSH login (ssh_user and ssh_pass), see App\Services\SwitchSsh.
 */
class TelequillAnsibleInventory
{
    public static function file(Device $device): string
    {
        return TelequillDefaults::ansiblePath('hosts') . '/' . basename((string) $device->hostname) . '.yml';
    }

    /**
     * Writes the inventory file when the device has an SSH login, removes it when it has none.
     */
    public static function sync(Device $device): void
    {
        $file = self::file($device);

        if (! $device->ssh_user || ! $device->ssh_pass) {
            if (is_file($file)) {
                unlink($file);
            }

            return;
        }

        file_put_contents($file, Yaml::dump(self::inventory($device), 10, 2));
    }

    /**
     * @return array{all: array{children: array{alphabridge_devices: array{hosts: array{bridge1: array<string, string>}}}}}
     */
    private static function inventory(Device $device): array
    {
        return [
            'all' => [
                'children' => [
                    'alphabridge_devices' => [
                        'hosts' => [
                            'bridge1' => [
                                'ansible_host' => (string) ($device->ip ?: $device->hostname),
                                'ansible_user' => (string) $device->ssh_user,
                                'ansible_password' => (string) $device->ssh_pass,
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
