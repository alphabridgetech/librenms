<?php

namespace App\Providers;

use App\Facades\LibrenmsConfig;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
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

        // The Event Log table on a device's Logs tab sends its first request before the page has
        // added the hidden device field, so the first page showed events of ALL devices (a reload
        // fixed it). If the request has no device, take it from the device Logs page it came from.
        // (The files that build that table are root-owned, so this is handled here instead.)
        Event::listen(RouteMatched::class, function (RouteMatched $event) {
            $request = $event->request;
            if (! $request->isMethod('POST') || $request->path() !== 'ajax/table/eventlog' || $request->filled('device')) {
                return;
            }
            $path = (string) parse_url((string) $request->headers->get('referer'), PHP_URL_PATH);
            if (preg_match('#^/device/(?:device=)?(\d+)/(?:tab=)?logs#', $path, $m)) {
                $request->merge(['device' => $m[1]]);
            }
        });

        // Same problem on a device's Alerts tab: its table (ajax_table.php, id=alerts) sends
        // device_id = -1 ("all devices") unless a device is picked in the filter, so the tab listed
        // alerts of every device. Use the device of the Alerts page the request came from.
        // The files behind it are root-owned, so this is done here, before the table code reads it.
        $this->forceDeviceForAlertsTable();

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
    }

    private function forceDeviceForAlertsTable(): void
    {
        if (PHP_SAPI === 'cli' || ! str_ends_with((string) ($_SERVER['SCRIPT_NAME'] ?? ''), 'ajax_table.php')) {
            return;
        }
        if (($_REQUEST['id'] ?? '') !== 'alerts' || ! in_array((string) ($_REQUEST['device_id'] ?? ''), ['', '-1'], true)) {
            return;
        }
        $path = (string) parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH);
        if (preg_match('#^/device/(?:device=)?(\\d+)/(?:tab=)?alerts#', $path, $m)) {
            $_POST['device_id'] = $_REQUEST['device_id'] = $m[1];
        }
    }
}
