<?php

namespace App\Http\Controllers\Telequill\Select;

use App\Http\Controllers\Select\DeviceController as LibrenmsDeviceController;
use App\Models\Device;
use Illuminate\Database\Eloquent\Model;

/**
 * Telequill device select: shows the sysName when devices are picked by hostname.
 * TelequillServiceProvider makes the LibreNMS select route use this class.
 */
class DeviceController extends LibrenmsDeviceController
{
    /**
     * @param  Device  $model
     */
    public function formatItem(Model $model): array
    {
        $item = parent::formatItem($model);
        if (request()->input('key') === 'hostname') {
            $item['text'] = $model->sysName ?: $model->hostname;
        }

        return $item;
    }
}
