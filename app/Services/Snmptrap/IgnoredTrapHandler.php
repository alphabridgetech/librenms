<?php

namespace App\Services\Snmptrap;

use App\Models\Device;
use LibreNMS\Interfaces\SnmptrapHandler;
use LibreNMS\Snmptrap\Forwarder;
use LibreNMS\Snmptrap\Trap;

/**
 * Traps listed in TelequillTraps::IGNORED_TRAP_OIDS: only forwarded
 */
class IgnoredTrapHandler implements SnmptrapHandler
{
    public function handle(Device $device, Trap $trap): void
    {
        Forwarder::forward($trap);
    }
}
