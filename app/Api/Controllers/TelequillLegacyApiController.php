<?php

namespace App\Api\Controllers;

use App\Http\Controllers\Api\V0\LegacyApiController;

/**
 * LibreNMS' API v0 pass-through, with Telequill's versions of some functions.
 * TelequillServiceProvider points the routes named in OVERRIDES at this controller;
 * a function telequill_<name>() in includes/html/telequill_api_functions.inc.php is
 * called instead of LibreNMS' <name>(). Route URLs, names and permissions stay LibreNMS'.
 */
class TelequillLegacyApiController extends LegacyApiController
{
    /** LibreNMS API route names (= function names) that Telequill replaces. */
    public const OVERRIDES = ['get_device_ports', 'get_port_info'];

    /**
     * @param  array<int|string, mixed>  $arguments
     */
    public function __call(string $method_name, array $arguments): mixed
    {
        require base_path('/includes/init.php');
        require_once base_path('includes/html/api_functions.inc.php');
        require_once base_path('includes/html/telequill_api_functions.inc.php');

        $telequill = 'telequill_' . $method_name;

        return app()->call(function_exists($telequill) ? $telequill : $method_name, $arguments);
    }
}
