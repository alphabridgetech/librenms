<?php

namespace App\Providers;

use App\Facades\LibrenmsConfig;
use App\Services\TelequillAboutInfo;
use App\Services\TelequillDefaults;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Telequill design overrides.
 * Views in resources/views/telequill/ are found before the stock LibreNMS views with the same name,
 * so the Telequill design can replace a page template without editing the LibreNMS file.
 * Delete a file from resources/views/telequill/ to go back to the stock view.
 *
 * Adding/removing this provider: delete bootstrap/cache/services.php and config.php,
 * run `php artisan config:cache`, reload php-fpm, then check /login returns 200.
 */
class TelequillViewServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $path = resource_path('views/telequill');
        if (is_dir($path)) {
            View::getFinder()->prependLocation($path);
        }

        // Always load the Telequill theme, whatever the database setting webui.custom_css holds.
        // ?v= is the CSS file's modified time, so browsers refetch it after every change.
        // NOTE: do not move this into config.d/ - the container start-up script
        // (/etc/cont-init.d/03-config.sh) runs `rm -f config.d/*` on every start/reboot.
        View::composer('layouts.librenmsv1', function () {
            $file = base_path('html/css/telequill-theme.css');
            if (! is_file($file)) {
                return;
            }
            $others = array_values(array_filter(
                (array) LibrenmsConfig::get('webui.custom_css', []),
                fn ($css) => ! str_contains((string) $css, 'telequill-theme.css')
            ));
            $others[] = 'css/telequill-theme.css?v=' . filemtime($file);
            LibrenmsConfig::set('webui.custom_css', $others);
        });

        // Telequill additions to LibreNMS' page layout, pushed onto its stacks instead of editing it:
        // Telequill favicons and the alert sound.
        View::composer('layouts.librenmsv1', function (\Illuminate\View\View $view): void {
            $factory = $view->getFactory();

            if (! LibrenmsConfig::get('favicon')) {
                $factory->startPush('styles', implode("\n", [
                    '<link rel="icon" type="image/png" href="' . e(asset('images/abfavicon-32x32.png')) . '" sizes="32x32">',
                    '<link rel="icon" type="image/png" href="' . e(asset('images/abfavicon-16x16.png')) . '" sizes="16x16">',
                    '<link rel="shortcut icon" href="' . e(asset('images/abfavicon.ico')) . '">',
                ]) . "\n");
            }

            $factory->startPush('scripts', view('telequill.partials.alert-sound')->render());
        });

        // Device Overview, System panel: the switch's own MAC address, after Serial (or at the end)
        View::composer('components.device.overview.system', function (\Illuminate\View\View $view): void {
            $device = $view->getData()['device'] ?? null;
            $rows = $view->getData()['rows'] ?? null;
            if (! $device instanceof \App\Models\Device || ! is_array($rows) || ! ($mac = \App\Services\TelequillDeviceMac::forDevice($device))) {
                return;
            }

            $serial = array_search(__('Serial'), array_column($rows, 'label'), true);
            $at = $serial === false ? count($rows) : $serial + 1;
            array_splice($rows, $at, 0, [['label' => __('MAC Address'), 'value' => $mac]]);
            $view->with('rows', $rows);
        });

        // Devices page: "Poll all now" button, for admins
        View::composer('device.list', function (\Illuminate\View\View $view): void {
            if (! auth()->user()?->can('admin')) {
                return;
            }
            $view->getFactory()->startPush('scripts', view('telequill.partials.devices-poll-all', [
                'url' => route('ajax.devices.poll-all'),
            ])->render());
        });

        // Event Log page: Syslog Forwarding and SNMP Trap Forwarding buttons, for admins
        View::composer('logs.eventlog', function (\Illuminate\View\View $view): void {
            if (! request()->user()?->can('admin')) {
                return;
            }

            $view->getFactory()->startPush('scripts', view('telequill.partials.eventlog-forwarding', [
                'forwarders' => [
                    [
                        'id' => 'forwardSyslog',
                        'field' => 'syslog',
                        'title' => __('Configure Eventlog Syslog Forwarding'),
                        'help' => __('Enter the IP address(es)/hostname(s) (separated by commas) and port of your external Syslog server(s). Once saved, all new event log entries will be forwarded to all configured servers automatically in real-time.'),
                        'host_label' => __('Syslog Server IP(s) / Hostname(s)'),
                        'host' => LibrenmsConfig::get('eventlog_forward_syslog_host', ''),
                        'port' => LibrenmsConfig::get('eventlog_forward_syslog_port', 514),
                        'save_url' => route('ajax.eventlog.forward'),
                        'test_url' => route('ajax.eventlog.forward.test'),
                    ],
                    [
                        'id' => 'forwardSnmpTrap',
                        'field' => 'snmptrap',
                        'title' => __('Configure SNMP Trap Forwarding'),
                        'help' => __('Enter the IP address(es)/hostname(s) (separated by commas) and port of your external SNMP Trap server(s)/receiver(s). Once saved, all incoming SNMP traps will be forwarded to all configured servers automatically in real-time.'),
                        'host_label' => __('SNMP Trap Server IP(s) / Hostname(s)'),
                        'host' => LibrenmsConfig::get('snmptrap_forward_host', ''),
                        'port' => LibrenmsConfig::get('snmptrap_forward_port', 162),
                        'save_url' => route('ajax.eventlog.forward-snmptrap'),
                        'test_url' => route('ajax.eventlog.forward-snmptrap.test'),
                    ],
                ],
            ])->render());
        });

        // Add Device page: SSH login of the switch, for its Ansible inventory file (Configuration tab)
        View::composer('device.add', function (\Illuminate\View\View $view): void {
            $view->getFactory()->startPush('scripts', view('telequill.partials.add-device-ssh')->render());
        });

        // a dashboard without widgets starts with the Telequill overview instead of one placeholder
        View::composer('overview.default', function (\Illuminate\View\View $view): void {
            $widgets = $view->getData()['dash_config'] ?? null;
            if (is_array($widgets) && count($widgets) === 1 && ($widgets[0]['user_widget_id'] ?? null) === 0 && ($widgets[0]['widget'] ?? null) === 'placeholder') {
                $view->with('dash_config', TelequillDefaults::dashboardWidgets());
            }
        });

        // About page: OS, container, Redis, Ansible, Composer and git details and the changelog
        View::composer('about.index', function (\Illuminate\View\View $view): void {
            $view->with(TelequillAboutInfo::data());
        });

        // network map popups show the port status grid
        View::composer('device.popup', function (\Illuminate\View\View $view): void {
            $view->with('showPorts', request()->routeIs('maps.*'));
        });

        // device tabs get the sub page of the URL (device/{device}/{tab}/{vars}), used by the configuration tab
        View::composer('device.tabs.*', function (\Illuminate\View\View $view): void {
            if (! array_key_exists('vars', $view->getData())) {
                $view->with('vars', (string) request()->route('vars', ''));
            }
        });
    }
}
