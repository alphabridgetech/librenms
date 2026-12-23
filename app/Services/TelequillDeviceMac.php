<?php

namespace App\Services;

use App\Models\Device;
use Illuminate\Support\Facades\DB;
use LibreNMS\Util\Mac;

/**
 * A switch's own MAC address, for the device Overview page.
 *
 * It is the MAC of the interface that holds the address Telequill polls the device on (the management VLAN). On the
 * Alphabridge switches this is the bridge's base MAC (BRIDGE-MIB dot1dBaseBridgeAddress); it is read from the ports
 * discovery already stored, so the page does not query the switch.
 */
class TelequillDeviceMac
{
    public static function forDevice(Device $device): ?string
    {
        $addresses = array_values(array_filter([$device->overwrite_ip, $device->ip, $device->hostname]));
        if ($addresses === []) {
            return null;
        }

        $mac = DB::table('ipv4_addresses')
            ->join('ports', 'ports.port_id', '=', 'ipv4_addresses.port_id')
            ->where('ports.device_id', $device->device_id)
            ->whereIn('ipv4_addresses.ipv4_address', $addresses)
            ->whereNotNull('ports.ifPhysAddress')
            ->where('ports.ifPhysAddress', '!=', '')
            ->value('ports.ifPhysAddress');

        return $mac ? Mac::parse($mac)->readable() : null;
    }
}
