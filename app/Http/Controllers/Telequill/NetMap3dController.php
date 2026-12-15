<?php

namespace App\Http\Controllers\Telequill;

use App\Http\Controllers\Controller;
use App\Models\Device;
use Illuminate\Http\Request;
use LibreNMS\Config;

/**
 * Telequill 3D network topology view.
 *
 * Reuses the existing map AJAX endpoints (maps.getdevices / maps.getdevicelinks)
 * and renders them with three.js. Also passes a per-device physical-port status
 * map so each switch shows its real ports (active = green, inactive = red).
 * Isolated from LibreNMS core: new route, new controller, new view, vendored JS.
 */
class NetMap3dController extends Controller
{
    public function show(Request $request)
    {
        $physical = ['ethernetCsmacd', 'gigabitEthernet', 'fastEther', 'fastEtherFX', 'infiniband'];

        $devices = Device::with(['ports' => function ($q) use ($physical) {
            $q->whereIn('ifType', $physical)->orderBy('ifIndex');
        }])->get(['device_id', 'hardware', 'sysName', 'status']);

        $portMap = [];
        $modelMap = [];
        foreach ($devices as $d) {
            $list = [];
            // A down device is no longer polled, so its ports keep a stale
            // ifOperStatus of 'up'. Treat every port of a down device as inactive.
            foreach ($d->ports as $p) {
                preg_match('/(\d+)\s*$/', $p->ifName ?? $p->ifDescr ?? '', $m);
                $list[] = [
                    'num' => isset($m[1]) ? (int) $m[1] : (int) $p->ifIndex,
                    'up' => $d->status && $p->ifOperStatus === 'up',
                    'name' => $p->ifName ?: $p->ifDescr,
                ];
            }
            $portMap[$d->device_id] = $list;
            $modelMap[$d->device_id] = $d->hardware ?: $d->sysName;
        }

        return view('map.netmap3d', [
            'group_id' => $request->get('group'),
            'group_name' => null,
            'link_types' => Config::get('network_map_items', ['xdp', 'mac']),
            'page_refresh' => Config::get('page_refresh', 300),
            'port_map' => $portMap,
            'model_map' => $modelMap,
        ]);
    }
}
