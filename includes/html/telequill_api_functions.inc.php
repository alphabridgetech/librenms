<?php

/*
 * Telequill versions of LibreNMS API v0 functions (includes/html/api_functions.inc.php).
 * App\Api\Controllers\TelequillLegacyApiController sends the get_device_ports and get_port_info
 * routes here, so LibreNMS' api_functions.inc.php stays untouched.
 * When LibreNMS changes the original functions, compare them with these.
 */

use App\Actions\Device\UpdateLegacySnmpFields;
use App\Casts\CompressedJson;
use App\Data\Graphing\GraphParameters;
use App\Facades\DeviceCache;
use App\Facades\LibrenmsConfig;
use App\Graphs\GraphFactory;
use App\Http\Resources\Api\V0\DeviceResource;
use App\Models\Alert;
use App\Models\AlertFault;
use App\Models\AlertLog;
use App\Models\AlertTemplate;
use App\Models\AlertTemplateMap;
use App\Models\AuthLog;
use App\Models\BgpPeer;
use App\Models\BgpPeerCbgp;
use App\Models\Device;
use App\Models\DeviceGroup;
use App\Models\DeviceRelatedModel;
use App\Models\Eventlog;
use App\Models\Ipv4Address;
use App\Models\Ipv4Mac;
use App\Models\Ipv4Network;
use App\Models\Ipv6Address;
use App\Models\Ipv6Network;
use App\Models\Link;
use App\Models\Location;
use App\Models\MplsSap;
use App\Models\MplsService;
use App\Models\OspfNbr;
use App\Models\OspfPort;
use App\Models\Ospfv3Nbr;
use App\Models\Ospfv3Port;
use App\Models\Poller;
use App\Models\PollerCluster;
use App\Models\PollerGroup;
use App\Models\Port;
use App\Models\PortGroup;
use App\Models\PortSecurity;
use App\Models\PortsFdb;
use App\Models\PortsNac;
use App\Models\Route;
use App\Models\Sensor;
use App\Models\Service;
use App\Models\Syslog;
use App\Models\UserPref;
use App\Models\Vlan;
use App\Models\Vrf;
use App\Models\WirelessSensor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LibreNMS\Alert\AlertData;
use LibreNMS\Alert\AlertRules;
use LibreNMS\Alert\AlertUtil;
use LibreNMS\Alerting\QueryBuilderParser;
use LibreNMS\Billing;
use LibreNMS\Enum\AlertState;
use LibreNMS\Enum\MaintenanceBehavior;
use LibreNMS\Enum\Severity;
use LibreNMS\Exceptions\GraphException;
use LibreNMS\Exceptions\HostRenameException;
use LibreNMS\Exceptions\InvalidIpException;
use LibreNMS\Exceptions\InvalidTableColumnException;
use LibreNMS\Syslog\Entry;
use LibreNMS\Syslog\Processor;
use LibreNMS\Util\IP;
use LibreNMS\Util\IPv4;
use LibreNMS\Util\Mac;
use LibreNMS\Util\Number;
use LibreNMS\Util\Time;

// Telequill: port_id is always returned with the ports
function telequill_get_device_ports(Request $request): JsonResponse
{
    $device = DeviceCache::get($request->route('hostname'));
    $columns = validate_column_list($request->input('columns'), 'ports', ['port_id', 'ifName']);

    // Add with parameter support for eager loading relationships
    $with = $request->input('with');
    $allowed = ['vlans'];

    // Ensure port_id is included when eager loading relationships (required for foreign key matching)
    if (in_array($with, $allowed) && ! in_array('port_id', $columns)) {
        $columns[] = 'port_id';
    }

    $ports = $device->ports()->isNotDeleted()->hasAccess(Auth::user())
        ->when(in_array($with, $allowed), fn ($q) => $q->with($with))
        ->select($columns)->orderBy('ifIndex')->get();

    if ($ports->isEmpty()) {
        return api_error(404, 'No ports found');
    }

    // Hide the 'port' relationship from vlans to prevent bloated response
    // (the port is lazy-loaded by PortVlan's getUntaggedAttribute accessor)
    if ($with === 'vlans') {
        $ports->each(fn ($port) => $port->vlans->each->makeHidden('port'));
    }

    return api_success($ports, 'ports');
}

// Telequill: adds port_id=all, the device hostname and an 'sfp' block (transceiver sensors)
function telequill_get_port_info(Illuminate\Http\Request $request)
    {
        $port_id = $request->route('portid');
        $with = $request->input('with');
        $allowed = ['vlans', 'device', 'statistics'];

        // Common formatter
        $formatPort = function ($port) {

        /*
        |--------------------------------------------------------------------------
        | Base Response
        |--------------------------------------------------------------------------
        */

        $data = array_merge(
            [
                'hostname' => $port->device->hostname ?? null,
                'device'   => $port->device,
            ],
            $port->toArray()
        );

        /*
        |--------------------------------------------------------------------------
        | Get Main SFP Sensor Using entPhysicalIndex
        |--------------------------------------------------------------------------
        */

        $sensor = DB::table('sensors')
            ->where('device_id', $port->device_id)

            // exact port mapping
            ->where('entPhysicalIndex', $port->ifIndex)

            ->where('group', 'LIKE', 'Transceiver:%')

            ->whereIn('sensor_class', [
                'dbm',
                'temperature',
                'voltage',
                'current'
            ])

            ->first();

        /*
        |--------------------------------------------------------------------------
        | No SFP Connected
        |--------------------------------------------------------------------------
        */

        if (!$sensor) {
            return $data;
        }

        /*
        |--------------------------------------------------------------------------
        | Extract Vendor / Model / Serial / Wavelength
        |--------------------------------------------------------------------------
        */

        $group = $sensor->group ?? '';

        preg_match('/Vendor:\s*([^\s]+)/i', $group, $vendor);
        preg_match('/PN:\s*([^\s]+)/i', $group, $model);
        preg_match('/S\/N:\s*([^\s]+)/i', $group, $serial);
        preg_match('/(\d+nm)/i', $group, $wave);

        /*
        |--------------------------------------------------------------------------
        | RX Power
        |--------------------------------------------------------------------------
        */

        $rx = DB::table('sensors')
            ->where('device_id', $port->device_id)
            ->where('entPhysicalIndex', $port->ifIndex)
            ->where('sensor_class', 'dbm')
            ->where('sensor_descr', 'LIKE', '%rxPower%')
            ->value('sensor_current');

        /*
        |--------------------------------------------------------------------------
        | TX Power
        |--------------------------------------------------------------------------
        */

        $tx = DB::table('sensors')
            ->where('device_id', $port->device_id)
            ->where('entPhysicalIndex', $port->ifIndex)
            ->where('sensor_class', 'dbm')
            ->where('sensor_descr', 'LIKE', '%txPower%')
            ->value('sensor_current');

        /*
        |--------------------------------------------------------------------------
        | Temperature
        |--------------------------------------------------------------------------
        */

        $temp = DB::table('sensors')
            ->where('device_id', $port->device_id)
            ->where('entPhysicalIndex', $port->ifIndex)
            ->where('sensor_class', 'temperature')
            ->value('sensor_current');

        /*
        |--------------------------------------------------------------------------
        | Voltage
        |--------------------------------------------------------------------------
        */

        $voltage = DB::table('sensors')
            ->where('device_id', $port->device_id)
            ->where('entPhysicalIndex', $port->ifIndex)
            ->where('sensor_class', 'voltage')
            ->value('sensor_current');

        /*
        |--------------------------------------------------------------------------
        | Current
        |--------------------------------------------------------------------------
        */

        $current = DB::table('sensors')
            ->where('device_id', $port->device_id)
            ->where('entPhysicalIndex', $port->ifIndex)
            ->where('sensor_class', 'current')
            ->value('sensor_current');

        /*
        |--------------------------------------------------------------------------
        | LOS Status
        |--------------------------------------------------------------------------
        */

        $los = DB::table('sensors')
            ->where('device_id', $port->device_id)
            ->where('entPhysicalIndex', $port->ifIndex)
            ->where('sensor_class', 'state')
            ->where('sensor_descr', 'LIKE', '%LOS%')
            ->value('sensor_current');

        /*
        |--------------------------------------------------------------------------
        | Final SFP Object
        |--------------------------------------------------------------------------
        */

        $data['sfp'] = [
            'connected'   => true,
            'vendor'      => $vendor[1] ?? null,
            'part-number' => $model[1] ?? null,
            'serial'      => $serial[1] ?? null,
            'wavelength'  => $wave[1] ?? null,
            'rx_power'    => $rx,
            'tx_power'    => $tx,
            'temperature' => $temp,
            'voltage'     => $voltage,
            'current'     => $current,
            'los_status'  => $los,
        ];

        return $data;
    };



    /*
    |--------------------------------------------------------------------------
    | ALL PORTS
    |--------------------------------------------------------------------------
    */

    if ($port_id === 'all') {

        $ports = Port::query()
            ->hasAccess(Auth::user())
            ->with(['device:device_id,hostname'])
            ->when(in_array($with, $allowed), fn ($q) => $q->with($with))
            ->get()
            ->map($formatPort);

        return api_success($ports, 'ports');
    }

    /*
    |--------------------------------------------------------------------------
    | SINGLE PORT
    |--------------------------------------------------------------------------
    */

    return check_port_permission($port_id, null, function ($port_id) use ($with, $allowed, $formatPort) {

        $port = Port::where('port_id', $port_id)
            ->with(['device:device_id,hostname'])
            ->when(in_array($with, $allowed), fn ($q) => $q->with($with))
            ->first();

        if (!$port) {
            return api_error(404, 'Port not found');
        }

        return api_success($formatPort($port), 'port');
    });
}
