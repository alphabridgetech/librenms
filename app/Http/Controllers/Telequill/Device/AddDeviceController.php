<?php

namespace App\Http\Controllers\Telequill\Device;

use App\Actions\Device\BuildDefaultPollingMethods;
use App\Actions\Device\ValidateDeviceAndCreate;
use App\Http\Controllers\Device\AddDeviceController as LibrenmsAddDeviceController;
use App\Http\Interfaces\ToastInterface;
use App\Http\Requests\StoreDeviceRequest;
use App\Models\Device;
use App\Services\TelequillAnsibleInventory;
use Illuminate\Http\JsonResponse;

/**
 * Add Device: also saves the SSH login of the new device and writes its Ansible inventory file,
 * so the Configuration tab works for it straight away.
 * TelequillServiceProvider makes the LibreNMS route use this class; the SSH fields are
 * added to LibreNMS' page by resources/views/telequill/partials/add-device-ssh.blade.php.
 */
class AddDeviceController extends LibrenmsAddDeviceController
{
    public function store(StoreDeviceRequest $request, ToastInterface $toast, BuildDefaultPollingMethods $buildMethods, ValidateDeviceAndCreate $createDevice): JsonResponse
    {
        $response = parent::store($request, $toast, $buildMethods, $createDevice);

        $sshUser = $request->validated('ssh_user');
        $sshPass = $request->validated('ssh_pass');

        if ($response->isSuccessful() && $sshUser && $sshPass) {
            // LibreNMS rejects a duplicate hostname, so the hostname finds the device just added
            $device = Device::where('hostname', $request->validated('hostname'))->first();
            if ($device) {
                $device->forceFill(['ssh_user' => $sshUser, 'ssh_pass' => $sshPass])->save();
                TelequillAnsibleInventory::sync($device);
            }
        }

        return $response;
    }
}
