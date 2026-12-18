<?php

namespace App\Services\Snmptrap;

use App\Models\Device;
use LibreNMS\Interfaces\SnmptrapHandler;
use LibreNMS\Snmptrap\Trap;

class TelequillTrapHandler implements SnmptrapHandler
{
    public function __construct(private readonly SnmptrapHandler $handler)
    {
    }

    public function handle(Device $device, Trap $trap): void
    {
        TelequillTraps::handle($this->handler, $device, $trap, false);
    }
}
