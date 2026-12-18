<?php

namespace App\Http\Requests\Telequill;

use App\Http\Requests\UpdateDeviceRequest as LibrenmsUpdateDeviceRequest;

/**
 * Device settings form plus the Telequill SSH login of the device.
 * TelequillServiceProvider makes LibreNMS resolve this class.
 */
class UpdateDeviceRequest extends LibrenmsUpdateDeviceRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'ssh_user' => 'nullable|string',
            'ssh_pass' => 'nullable|string',
        ];
    }
}
