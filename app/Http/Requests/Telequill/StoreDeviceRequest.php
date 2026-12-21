<?php

namespace App\Http\Requests\Telequill;

use App\Http\Requests\StoreDeviceRequest as LibrenmsStoreDeviceRequest;
use LibreNMS\Polling\Method\PollingMethodRegistry;

/**
 * Add Device form plus the Telequill SSH login of the device, checked before the device is added.
 * TelequillServiceProvider makes LibreNMS resolve this class.
 */
class StoreDeviceRequest extends LibrenmsStoreDeviceRequest
{
    public function rules(PollingMethodRegistry $pollingMethods): array
    {
        return [
            ...parent::rules($pollingMethods),
            'ssh_user' => 'nullable|string|max:255|required_with:ssh_pass',
            'ssh_pass' => 'nullable|string|max:255|required_with:ssh_user',
        ];
    }
}
