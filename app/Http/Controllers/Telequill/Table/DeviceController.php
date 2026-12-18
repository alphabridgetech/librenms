<?php

namespace App\Http\Controllers\Telequill\Table;

use App\Facades\LibrenmsConfig;
use App\Http\Controllers\Table\DeviceController as LibrenmsDeviceController;
use App\Models\Device;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\View;
use LibreNMS\Util\Rewrite;

/**
 * Telequill device list: serial number under the hardware, OS version always shown
 * and an extra plain http browser link in the actions.
 * TelequillServiceProvider makes the LibreNMS table route use this class.
 */
class DeviceController extends LibrenmsDeviceController
{
    private ?Device $actionsDevice = null;

    private bool $actionsComposerRegistered = false;

    /**
     * @param  Device  $model
     */
    public function formatItem(Model $model): array
    {
        $this->registerActionsComposer();
        $this->actionsDevice = $model;

        return array_replace(parent::formatItem($model), [
            'hardware' => $this->getHardwareText($model),
            'os' => $this->getOsText($model),
        ]);
    }

    private function getHardwareText(Device $device): string
    {
        $hardwareText = htmlspecialchars((string) Rewrite::ciscoHardware($device));
        if (! empty($device->serial)) {
            $hardwareText .= '<br /><small class="text-muted"><i class="fa fa-barcode"></i> S/N: ' . htmlspecialchars((string) $device->serial) . '</small>';
        }

        return $hardwareText;
    }

    private function getOsText(Device $device): string
    {
        $os_name = LibrenmsConfig::getOsSetting($device->os, 'text', $device->os);
        $os_text = '<strong>' . htmlspecialchars((string) $os_name) . '</strong>';

        if (! empty($device->version) || ! empty($device->features)) {
            $os_text .= '<br /><small class="text-muted"><i class="fa fa-code-fork"></i> Ver: ' . htmlspecialchars((string) ($device->version ?: 'N/A')) . ($device->features ? ' (' . htmlspecialchars((string) $device->features) . ')' : '') . '</small>';
        }

        return $os_text;
    }

    /**
     * Add "http://hostname" right after the LibreNMS https browser link of the device being formatted
     */
    private function registerActionsComposer(): void
    {
        if ($this->actionsComposerRegistered) {
            return;
        }
        $this->actionsComposerRegistered = true;

        View::composer('device.actions', function (\Illuminate\View\View $view): void {
            $device = $this->actionsDevice;
            $actions = $view->getData()['actions'] ?? null;
            if (! $device instanceof Device || ! is_array($actions) || empty($actions)) {
                return;
            }

            $httpAction = [
                'title' => 'Launch browser to ' . $device->hostname,
                'href' => 'http://' . $device->hostname,
                'onclick' => 'http_fallback(this); return false;',
                'icon' => 'fa-link',
            ];

            foreach ($actions as $rowIndex => $row) {
                foreach ($row as $index => $action) {
                    if (($action['icon'] ?? null) === 'fa-globe' && str_starts_with((string) ($action['href'] ?? ''), 'https://')) {
                        array_splice($actions[$rowIndex], $index + 1, 0, [$httpAction]);
                        $view->with('actions', $actions);

                        return;
                    }
                }
            }
        });
    }
}
