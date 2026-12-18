<?php

namespace App\Http\Controllers\Telequill\Device;

use App\Http\Controllers\Device\EditDeviceController as LibrenmsEditDeviceController;
use App\Http\Requests\UpdateDeviceRequest;
use App\Models\Device;
use App\Services\TelequillDefaults;
use Illuminate\Http\RedirectResponse;

/**
 * Device settings: also saves the SSH login of the device and keeps its
 * ansible inventory file in step with it.
 * TelequillServiceProvider makes the LibreNMS route use this class.
 */
class EditDeviceController extends LibrenmsEditDeviceController
{
    public function update(UpdateDeviceRequest $request, Device $device): RedirectResponse
    {
        $device->mergeFillable(['ssh_user', 'ssh_pass']);

        $response = parent::update($request, $device);

        $file = TelequillDefaults::ansiblePath('hosts') . '/' . $device->hostname . '.yml';
        if ($device->ssh_user && $device->ssh_pass) {
            file_put_contents($file, $this->generateInventoryYaml($device->hostname, $device->ip, $device->ssh_user, $device->ssh_pass, $device->community));
        } elseif (file_exists($file)) {
            // SSH login removed, remove its inventory file
            unlink($file);
        }

        return $response;
    }

    private function generateInventoryYaml($hostname, $ip, $username, $password, $community)
    {
        return <<<YAML
    all:
      children:
        alphabridge_devices:
          hosts:
            bridge1:
              ansible_host: {$ip}
              ansible_user: {$username}
              ansible_password: {$password}
              ansible_connection: local
              ansible_python_interpreter: /usr/bin/python3
              os: switchv1alphabridge
              snmpver: v2c
              community: {$community}
    
    YAML;
    }
}
