<?php

namespace App\Http\Controllers\Telequill\Table;

use App\Http\Controllers\Table\AlertsController as LibrenmsAlertsController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Telequill alarms table: hostname filter and management IP of the device.
 * TelequillServiceProvider makes the LibreNMS table route use this class.
 */
class AlertsController extends LibrenmsAlertsController
{
    use AddsTelequillColumns;

    protected function rules(): array
    {
        return $this->insertAfter(parent::rules(), 'device_id', ['hostname' => 'nullable|string']);
    }

    protected function filterFields(Request $request): array
    {
        return $this->insertAfter(parent::filterFields($request), 'device_id', [
            'hostname' => fn (Builder $q, ?string $hostname) => $hostname ? $q->whereHas('device', fn ($d) => $d->where('hostname', $hostname)->orWhere('sysName', $hostname)) : null,
        ]);
    }

    public function formatItem(Model $model): array
    {
        return $this->insertAfter(parent::formatItem($model), 'hostname', [
            'device_ip' => e($this->deviceIp($model->device)),
        ]);
    }
}
