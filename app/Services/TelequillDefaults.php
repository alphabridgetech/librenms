<?php

namespace App\Services;

use App\Facades\LibrenmsConfig;
use Illuminate\Support\Facades\DB;

/**
 * One place for the values Telequill used to hard-code: the default switch login,
 * the TFTP server address and the Ansible folder. Each comes from a setting an admin
 * can change (Settings > Default SNMP, the Backup page) or from config/telequill.php.
 */
class TelequillDefaults
{
    /** SSH user for a device that has none of its own (Settings > Default SNMP > SSH user). */
    public static function sshUser(): string
    {
        return (string) LibrenmsConfig::get('default_snmp.ssh_user', '');
    }

    /** SSH password for a device that has none of its own (Settings > Default SNMP > SSH password). */
    public static function sshPassword(): string
    {
        return (string) LibrenmsConfig::get('default_snmp.ssh_pass', '');
    }

    /** SNMP community for a device that has none of its own (Settings > Default SNMP > Community). */
    public static function snmpCommunity(): string
    {
        return (string) LibrenmsConfig::get('default_snmp.community', '');
    }

    /**
     * Address switches use to reach this server's TFTP service: the TFTP server IP saved on the
     * Backup page, otherwise the host the browser used, otherwise the host in APP_URL.
     * Null when none of them is a real network address, so the caller can ask for it instead of guessing.
     */
    public static function tftpServer(): ?string
    {
        $candidates = [
            DB::table('config')->where('config_name', 'tftp_server_ip')->value('config_value'),
            app()->runningInConsole() ? null : request()->getHost(),
            parse_url((string) config('app.url'), PHP_URL_HOST),
        ];

        foreach ($candidates as $candidate) {
            $candidate = trim((string) $candidate);
            if ($candidate !== '' && ! in_array(strtolower($candidate), ['localhost', '127.0.0.1', '::1'], true)) {
                return $candidate;
            }
        }

        return null;
    }

    /** Path inside the Ansible folder (config telequill.ansible_dir). */
    public static function ansiblePath(string $file = ''): string
    {
        $dir = rtrim((string) config('telequill.ansible_dir'), '/');

        return $file === '' ? $dir : $dir . '/' . ltrim($file, '/');
    }

    /**
     * Widgets of a dashboard that has none yet (LibreNMS shows one "Add a widget" placeholder)
     *
     * @return list<array<string, int|string>>
     */
    public static function dashboardWidgets(): array
    {
        return [
            [
                'user_widget_id' => 8,
                'title' => 'Add a widget',
                'widget' => 'worldmap',
                'col' => 13,
                'row' => 1,
                'size_x' => 8,
                'size_y' => 6,
                'refresh' => 60,
            ],
            [
                'user_widget_id' => 9,
                'title' => 'Add a widget',
                'widget' => 'device-summary-horiz',
                'col' => 6,
                'row' => 1,
                'size_x' => 7,
                'size_y' => 3,
                'refresh' => 60,
            ],
            [
                'user_widget_id' => 10,
                'title' => 'Add a widget',
                'widget' => 'availability-map',
                'col' => 1,
                'row' => 1,
                'size_x' => 5,
                'size_y' => 3,
                'refresh' => 60,
            ],
            [
                'user_widget_id' => 12,
                'title' => 'Add a widget',
                'widget' => 'component-status',
                'col' => 1,
                'row' => 4,
                'size_x' => 12,
                'size_y' => 3,
                'refresh' => 60,
            ],
            [
                'user_widget_id' => 13,
                'title' => 'Add a widget',
                'widget' => 'eventlog',
                'col' => 10,
                'row' => 7,
                'size_x' => 11,
                'size_y' => 4,
                'refresh' => 60,
            ],
            [
                'user_widget_id' => 14,
                'title' => 'Add a widget',
                'widget' => 'alerts',
                'col' => 1,
                'row' => 7,
                'size_x' => 9,
                'size_y' => 4,
                'refresh' => 60,
            ],
        ];
    }
}
