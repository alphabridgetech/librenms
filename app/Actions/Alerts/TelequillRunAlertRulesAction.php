<?php

namespace App\Actions\Alerts;

use App\Models\Device;
use App\Services\TelequillAlertLock;
use LibreNMS\Alert\AlertRules;

/**
 * Alert rule check of the poller and ping checks, one process per device at a time.
 * TelequillServiceProvider makes LibreNMS resolve this class.
 */
readonly class TelequillRunAlertRulesAction extends RunAlertRulesAction
{
    private int $deviceId;

    public function __construct(Device $device, ?AlertRules $rules = null)
    {
        parent::__construct($device, $rules);
        $this->deviceId = $device->device_id;
    }

    public function execute(): void
    {
        TelequillAlertLock::run($this->deviceId, fn () => parent::execute());
    }
}
