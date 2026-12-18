<?php

namespace App\View\Components\Device;

use App\Models\Device;

/**
 * Device edit tabs plus the Telequill MIB upload tab.
 * TelequillServiceProvider makes LibreNMS resolve this class.
 */
class TelequillEditTabs extends EditTabs
{
    public function __construct(Device $device, ?string $tab = null)
    {
        parent::__construct($device, $tab);

        $this->tabs['mibsupload'] = [
            'text' => __('MibsUpload'),
            'link' => url('/device/device=' . $this->device->device_id . '/tab=edit/section=mibsupload/'),
        ];
    }
}
