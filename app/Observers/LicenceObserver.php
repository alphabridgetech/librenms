<?php

namespace App\Observers;

use App\Models\Device;
use App\Models\User;
use App\Services\LicenceLimits;

/**
 * Licence limits on every path that creates users or devices (web, API,
 * lnms commands, auto-discovery, LDAP/RADIUS first login). See LicenceLimits.
 */
class LicenceObserver
{
    public function creating(Device|User $model): void
    {
        if ($model instanceof User) {
            LicenceLimits::assertCanAddUser();
        } else {
            LicenceLimits::assertCanAddDevice();
        }
    }

    /** A device the licence disabled stays disabled until the licence allows it. */
    public function updating(Device|User $model): void
    {
        if ($model instanceof Device && $model->isDirty('disabled') && ! $model->disabled
            && LicenceLimits::isBlocked($model)) {
            $model->disabled = 1;
        }
    }
}
