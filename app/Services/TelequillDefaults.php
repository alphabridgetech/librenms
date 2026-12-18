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
}
