<?php

namespace App\Http\Controllers\Telequill\Device;

use App\Http\Controllers\Device\EditDeviceController as LibrenmsEditDeviceController;
use App\Http\Requests\UpdateDeviceRequest;
use App\Models\Device;
use App\Services\TelequillAnsibleInventory;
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

        TelequillAnsibleInventory::sync($device);

        return $response;
    }
}
