<?php

namespace App\Services\Snmptrap;

use App\Models\Device;
use LibreNMS\Snmptrap\Handlers\Fallback;
use LibreNMS\Snmptrap\Trap;

/**
 * Still a Fallback, so LibreNMS logs unhandled traps as before
 */
class TelequillFallbackTrapHandler extends Fallback
{
    public function __construct(private readonly Fallback $handler)
    {
    }

    public function handle(Device $device, Trap $trap): void
    {
        TelequillTraps::handle($this->handler, $device, $trap, true);
    }
}
