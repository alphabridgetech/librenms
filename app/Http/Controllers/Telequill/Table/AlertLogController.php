<?php

namespace App\Http\Controllers\Telequill\Table;

use App\Http\Controllers\Table\AlertLogController as LibrenmsAlertLogController;
use Illuminate\Database\Eloquent\Model;

/**
 * Telequill alert history table: management IP of the device.
 * TelequillServiceProvider makes the LibreNMS table route use this class.
 */
class AlertLogController extends LibrenmsAlertLogController
{
    use AddsTelequillColumns;

    public function formatItem(Model $model): array
    {
        return $this->insertAfter(parent::formatItem($model), 'hostname', [
            'device_ip' => e($this->deviceIp($model->device)),
        ]);
    }
}
