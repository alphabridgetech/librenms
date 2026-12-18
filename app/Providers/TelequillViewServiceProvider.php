<?php

namespace App\Providers;

use App\Facades\LibrenmsConfig;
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
    }
}
