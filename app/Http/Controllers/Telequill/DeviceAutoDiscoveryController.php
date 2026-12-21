<?php

namespace App\Http\Controllers\Telequill;

use App\Facades\LibrenmsConfig;
use App\Http\Controllers\FirstRunController;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use LibreNMS\Scan\LocalNetworks;
use LibreNMS\Scan\NetworkScanner;
use LibreNMS\Util\Binaries;
use LibreNMS\Util\IP;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Devices > Auto Discovery: scan a subnet for devices and add the ones that reply to SNMP,
 * like the LibreNMS first run page, at any time.
 *
 * The SNMP credentials step and the scan itself are LibreNMS' FirstRunController. The differences:
 * the networks to scan come with the scan request and are used for that scan only, the nets setting
 * (used by auto-discovery from neighbours) is not changed, and nothing marks the first run finished.
 */
class DeviceAutoDiscoveryController extends FirstRunController
{
    public function index(Request $request, LocalNetworks $localNetworks): View
    {
        /** @var \Illuminate\View\View $firstRun */
        $firstRun = parent::index($request, $localNetworks);
        $data = $firstRun->getData();

        $data['config']['networks'] = [];
        $data['config']['networks_suggested'] = false;
        $data['config']['urls'] = [
            'credentials' => route('first-run.credentials'),
            'scan' => route('telequill.auto-discovery.scan'),
        ];

        return view('telequill.device.auto-discovery', $data);
    }

    /**
     * Scan the networks of the request; the results stream as lines of JSON like the first run scan.
     */
    public function scan(Request $request, NetworkScanner $scanner, Binaries $binaries): StreamedResponse
    {
        // the same checks as the first run, before the request is looked at
        $this->authorize('settings.update');
        $this->authorize('create', \App\Models\Device::class);
        $this->authorize('create', \App\Models\Secret::class);

        $validated = $request->validate([
            'networks' => ['required', 'array', 'min:1', 'max:32'],
            'networks.*' => ['required', 'string', 'distinct', function (string $attribute, mixed $value, \Closure $fail): void {
                if (IP::parse((string) $value, true) === null || ! str_contains((string) $value, '/')) {
                    $fail(__('first_run.networks.invalid', ['network' => $value]));
                }
            }],
        ]);

        // for this request only: the first run scan reads the networks from the nets setting
        LibrenmsConfig::set('nets', array_values($validated['networks']));

        return parent::scan($request, $scanner, $binaries);
    }
}
