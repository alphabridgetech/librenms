<?php

namespace App\Providers;

use App\Actions\Alerts\RunAlertRulesAction;
use App\Actions\Alerts\TelequillRunAlertRulesAction;
use App\Api\Controllers\TelequillLegacyApiController;
use App\Http\Controllers;
use App\Http\Controllers\Telequill;
use App\Http\Middleware\AjaxRedirectToJson;
use App\Http\Middleware\CheckLicense;
use App\Http\Middleware\TelequillGuestSiteStyle;
use App\Http\Middleware\TelequillLicenseGate;
use App\Http\Parsers\AlertLogDetailParser;
use App\Http\Parsers\TelequillAlertLogDetailParser;
use App\Http\Requests;
use App\Models\AlertLog;
use App\Models\Device;
use App\Models\Eventlog;
use App\Models\Port;
use App\Models\TelequillEventlog;
use App\Models\Transceiver;
use App\Services\Snmptrap\TelequillTraps;
use App\Services\TelequillAlertForwarder;
use App\Services\TelequillAnsibleInventory;
use App\Services\TelequillConfigRepository;
use App\View\Components\Device\PageTabs;
use App\View\Components\Device\TelequillEditTabs;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Routing\Router;
use Illuminate\Support\Arr;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use LibreNMS\Interfaces\SnmptrapHandler;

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
 *  - LibreNMS classes:     Telequill subclasses (CLASSES) that the container hands out instead,
 *                          or a Telequill copy of the whole file (OVERRIDE_FILES)
 *  - models:               extra relations and cleanup on delete
 *  - alerts:               fault changes forwarded as SNMP traps (TelequillAlertForwarder),
 *                          one alert rule check per device at a time (TelequillAlertLock)
 *  - SNMP traps:           TelequillTraps around the LibreNMS trap handlers
 *  - the other Telequill providers (theme/views, licence, network scan schedule)
 *
 * LibreNMS' files need nothing: config/telequill.php adds this provider to app.providers.
 */
class TelequillServiceProvider extends ServiceProvider
{
    /**
     * LibreNMS class => the Telequill subclass used in its place (LibreNMS asks the container for these)
     *
     * @var array<class-string, class-string>
     */
    private const CLASSES = [
        Controllers\Table\AlertLogController::class => Telequill\Table\AlertLogController::class,
        Controllers\Table\AlertsController::class => Telequill\Table\AlertsController::class,
        Controllers\Table\DeviceController::class => Telequill\Table\DeviceController::class,
        Controllers\Table\EventlogController::class => Telequill\Table\EventlogController::class,
        Controllers\Table\InventoryController::class => Telequill\Table\InventoryController::class,
        Controllers\Table\PortsController::class => Telequill\Table\PortsController::class,
        Controllers\Select\DeviceController::class => Telequill\Select\DeviceController::class,
        Controllers\Device\EditDeviceController::class => Telequill\Device\EditDeviceController::class,
        Requests\UpdateDeviceRequest::class => Requests\Telequill\UpdateDeviceRequest::class,
        Controllers\Device\AddDeviceController::class => Telequill\Device\AddDeviceController::class,
        Requests\StoreDeviceRequest::class => Requests\Telequill\StoreDeviceRequest::class,
        Requests\AlertRuleRequest::class => Requests\Telequill\AlertRuleRequest::class,
        AlertLogDetailParser::class => TelequillAlertLogDetailParser::class,
        Eventlog::class => TelequillEventlog::class,
        RunAlertRulesAction::class => TelequillRunAlertRulesAction::class,
    ];

    /**
     * LibreNMS classes replaced by a Telequill copy of the whole file (no hook to change them).
     * Telequill's loader runs before Composer's, so these files are used instead.
     *
     * @var array<class-string, string>
     */
    private const OVERRIDE_FILES = [
        \LibreNMS\Alert\RunAlerts::class => 'resources/telequill-overrides/LibreNMS/Alert/RunAlerts.php',
    ];

    public function register(): void
    {
        spl_autoload_register(function (string $class): void {
            if (isset(self::OVERRIDE_FILES[$class])) {
                require base_path(self::OVERRIDE_FILES[$class]);
            }
        }, true, true);

        foreach (self::CLASSES as $librenmsClass => $telequillClass) {
            $this->app->bind($librenmsClass, $telequillClass);
        }

        // Telequill settings definitions on top of LibreNMS' (config is created lazily, on first use).
        // Bound once every provider is registered, so it replaces LibreNMS' ConfigServiceProvider binding.
        $this->app->registered(function (): void {
            $this->app->singleton('librenms-config', fn (): TelequillConfigRepository => new TelequillConfigRepository);
        });

        $this->app->register(TelequillViewServiceProvider::class);
        $this->app->register(LicenceServiceProvider::class);
        $this->app->register(TelequillScanScheduleProvider::class);
    }

    public function boot(Router $router): void
    {
        // inherited by every ansible-playbook / python3 process PHP starts: exec and shell_exec take putenv,
        // Symfony Process only passes variables that are in $_SERVER or $_ENV too
        if (($pythonWarnings = (string) config('telequill.python_warnings')) !== '' && getenv('PYTHONWARNINGS') === false) {
            putenv('PYTHONWARNINGS=' . $pythonWarnings);
            $_SERVER['PYTHONWARNINGS'] = $_ENV['PYTHONWARNINGS'] = $pythonWarnings;
        }

        $router->aliasMiddleware('license', CheckLicense::class);
        $router->aliasMiddleware('ajax.redirect', AjaxRedirectToJson::class);
        $router->pushMiddlewareToGroup('web', TelequillLicenseGate::class);
        $router->pushMiddlewareToGroup('web', TelequillGuestSiteStyle::class);

        require_once base_path('includes/html/telequill_functions.inc.php');

        $this->loadSettingsLabels();
        $this->loadRoutes();
        $this->extendModels();
        $this->extendSnmptraps();

        // <x-device.edit-tabs> with the MIB upload tab (Blade builds components with `new` when given
        // every constructor argument, so a container binding would not be enough)
        Blade::component('device.edit-tabs', TelequillEditTabs::class);

        // device configuration tab, after the latency tab
        if (! isset(PageTabs::$tabsClasses['configuration'])) {
            $position = array_search('latency', array_keys(PageTabs::$tabsClasses), true);
            $position = $position === false ? count(PageTabs::$tabsClasses) : $position + 1;
            PageTabs::$tabsClasses = array_slice(PageTabs::$tabsClasses, 0, $position, true)
                + ['configuration' => Controllers\Device\Tabs\ConfigurationController::class]
                + array_slice(PageTabs::$tabsClasses, $position, null, true);
        }

        // also outside the console: web pages run these commands with Artisan::call (Backup page: backup:startup-configs)
        $this->app->make(ConsoleKernel::class)->addCommandRoutePaths([base_path('routes/telequill-console.php')]);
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

    private function extendModels(): void
    {
        Port::resolveRelationUsing('devicename', fn (Port $port) => $port->belongsTo(Device::class, 'device_id', 'device_id'));
        Transceiver::resolveRelationUsing('device', fn (Transceiver $transceiver) => $transceiver->belongsTo(Device::class, 'device_id', 'device_id'));

        Device::deleting(fn (Device $device) => $device->transceivers()->delete());

        // every device gets its Ansible inventory file (Configuration tab), whichever way it was added:
        // Add Device, Auto Discovery, the first run, LibreNMS' discovery, the API or lnms device:add
        Device::created(fn (Device $device) => TelequillAnsibleInventory::syncQuietly($device));
        Device::updated(function (Device $device): void {
            if ($device->wasChanged('hostname') && is_file($old = TelequillAnsibleInventory::fileFor((string) $device->getOriginal('hostname')))) {
                unlink($old); // the file is named after the hostname
            }
            if ($device->wasChanged(['hostname', 'ip', 'ssh_user', 'ssh_pass', 'os'])) {
                TelequillAnsibleInventory::syncQuietly($device);
            }
        });
        Port::deleting(fn (Port $port) => $port->transceivers()->delete());

        AlertLog::created(fn (AlertLog $log) => TelequillAlertForwarder::alertLogCreated($log));
    }

    /**
     * Wrap the handler LibreNMS picks for each trap (its binding is in SnmptrapProvider)
     */
    private function extendSnmptraps(): void
    {
        $librenmsHandler = $this->app->getBindings()[SnmptrapHandler::class]['concrete'] ?? null;
        if (! $librenmsHandler instanceof \Closure) {
            return;
        }

        $this->app->bind(SnmptrapHandler::class, fn ($app, array $options) => TelequillTraps::handlerFor($librenmsHandler($app, $options), (string) reset($options)));

        if ($this->app->runningInConsole()) {
            Event::listen(MessageLogged::class, fn (MessageLogged $log) => TelequillTraps::forwardUnhandled((string) $log->message, $log->context));
        }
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

            $translator->load('*', 'install', 'en');
            $translator->addLines([
                'install.finish.thanks' => 'Thank you for setting up Telequill.',
                'install.title' => 'Telequill Install',
            ], 'en');
        });
    }
}
