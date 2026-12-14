<?php

namespace App\Providers;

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
    }
}
