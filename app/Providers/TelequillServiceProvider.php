<?php

namespace App\Providers;

use App\Api\Controllers\TelequillLegacyApiController;
use App\Http\Middleware\AjaxRedirectToJson;
use App\Http\Middleware\CheckLicense;
use App\Http\Middleware\TelequillGuestSiteStyle;
use App\Http\Middleware\TelequillLicenseGate;
use App\Services\TelequillConfigRepository;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Routing\Router;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Plugs Telequill into LibreNMS without editing LibreNMS' own files, so pulling
 * LibreNMS does not conflict with Telequill:
 *  - settings definitions: resources/definitions/telequill_config_definitions.json
 *  - settings labels:      lang/en/telequill_settings.php
 *  - routes:               routes/telequill-web.php, telequill-api.php, telequill-console.php
 *  - API v0 functions:     includes/html/telequill_api_functions.inc.php (TelequillLegacyApiController)
 *  - web helpers:          includes/html/telequill_functions.inc.php
 *  - middleware:           'license', 'ajax.redirect', the licence gate on web pages and no
 *                          site style saving before login
 *  - the other Telequill providers (theme/views, licence, network scan schedule)
 *
 * The only line LibreNMS' files need is this provider in bootstrap/providers.php.
 */
class TelequillServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Telequill settings definitions on top of LibreNMS' (config is created lazily, on first use)
        $this->app->singleton('librenms-config', fn (): TelequillConfigRepository => new TelequillConfigRepository);

        $this->app->register(TelequillViewServiceProvider::class);
        $this->app->register(LicenceServiceProvider::class);
        $this->app->register(TelequillScanScheduleProvider::class);
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('license', CheckLicense::class);
        $router->aliasMiddleware('ajax.redirect', AjaxRedirectToJson::class);
        $router->pushMiddlewareToGroup('web', TelequillLicenseGate::class);
        $router->pushMiddlewareToGroup('web', TelequillGuestSiteStyle::class);

        require_once base_path('includes/html/telequill_functions.inc.php');

        $this->loadSettingsLabels();
        $this->loadRoutes();

        if ($this->app->runningInConsole()) {
            $this->app->make(ConsoleKernel::class)->addCommandRoutePaths([base_path('routes/telequill-console.php')]);
        }
    }

    /**
     * Registered now, before LibreNMS' own route files (those load after every provider has booted),
     * so Telequill URLs are matched before LibreNMS' catch-all routes.
     */
    private function loadRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware('web')->group(base_path('routes/telequill-web.php'));
        Route::middleware('api')->prefix('api')->group(base_path('routes/telequill-api.php'));

        // after LibreNMS' routes are loaded: send some API v0 routes to Telequill's version of the function
        $this->app->booted(function (): void {
            $routes = Route::getRoutes();
            $routes->refreshNameLookups(); // names given with ->name() are only indexed by Laravel later
            foreach (TelequillLegacyApiController::OVERRIDES as $name) {
                $routes->getByName($name)?->uses([TelequillLegacyApiController::class, $name]);
            }
            $routes->refreshActionLookups();
        });
    }

    /**
     * Add Telequill's labels to the 'settings' translation group. The LibreNMS file is loaded first:
     * once a group has lines, the translator would not read its file any more.
     */
    private function loadSettingsLabels(): void
    {
        $this->callAfterResolving('translator', function ($translator): void {
            $translator->load('*', 'settings', 'en');
            $lines = require lang_path('en/telequill_settings.php');
            $translator->addLines(Arr::dot(['settings' => $lines]), 'en');
        });
    }
}
