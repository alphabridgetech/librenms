<?php

declare(strict_types=1);

return [
    App\Providers\ConfigServiceProvider::class,
    App\Providers\AppServiceProvider::class,
    App\Providers\TelequillViewServiceProvider::class,
    App\Providers\LicenceServiceProvider::class,
    App\Providers\TelequillScanScheduleProvider::class,
    App\Providers\CliServiceProvider::class,
    App\Providers\ComposerServiceProvider::class,
    App\Providers\DatastoreServiceProvider::class,
    App\Providers\SnmptrapProvider::class,
    App\Providers\PluginProvider::class,
    App\Providers\QueueServiceProvider::class,
];
