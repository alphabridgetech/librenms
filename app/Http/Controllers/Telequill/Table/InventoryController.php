<?php

namespace App\Http\Controllers\Telequill\Table;

use App\Http\Controllers\Table\InventoryController as LibrenmsInventoryController;
use App\Models\EntPhysical;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use LibreNMS\Util\StringHelpers;

/**
 * Telequill inventory table: device IP, hostname, manufacturer and firmware / software revision columns.
 * TelequillServiceProvider makes the LibreNMS table route use this class.
 */
class InventoryController extends LibrenmsInventoryController
{
    protected function searchFields(Request $request): array
    {
        return [
            'entPhysicalDescr',
            'entPhysicalModelName',
            'entPhysicalSerialNum',
            'entPhysicalMfgName',
            'entPhysicalFirmwareRev',
            'entPhysicalSoftwareRev',
        ];
    }

    protected function sortFields(Request $request): array
    {
        return [
            'device_ip' => 'device_id',
            'hostname' => 'device_id',
            'mfg' => 'entPhysicalMfgName',
            'name' => 'entPhysicalName',
            'descr' => 'entPhysicalDescr',
            'serial' => 'entPhysicalSerialNum',
            'fw_rev' => 'entPhysicalFirmwareRev',
            'sw_rev' => 'entPhysicalSoftwareRev',
            'type' => 'part_type',
        ];
    }

    /**
     * The LibreNMS rows plus manufacturer and revisions: from entPhysical for physical rows,
     * from the transceiver (vendor, revision) for transceiver rows.
     */
    protected function baseQuery(Request $request): Builder
    {
        $rows = parent::baseQuery($request)
            ->leftJoin('entPhysical as tq_physical', function (JoinClause $join): void {
                $join->on('tq_physical.entPhysical_id', '=', 'entPhysical.entPhysical_id')->where('entPhysical.inventory_source', '=', 0);
            })
            ->leftJoin('transceivers as tq_transceiver', function (JoinClause $join): void {
                $join->on('tq_transceiver.id', '=', 'entPhysical.entPhysical_id')->where('entPhysical.inventory_source', '=', 1);
            })
            ->select('entPhysical.*')
            ->selectRaw('coalesce(tq_physical.entPhysicalMfgName, tq_transceiver.vendor) as entPhysicalMfgName')
            ->selectRaw('coalesce(tq_physical.entPhysicalFirmwareRev, tq_transceiver.revision) as entPhysicalFirmwareRev')
            ->selectRaw('tq_physical.entPhysicalSoftwareRev as entPhysicalSoftwareRev');

        return EntPhysical::query()->fromSub($rows->toBase(), 'entPhysical')->with('device');
    }

    /**
     * @param  EntPhysical  $model
     * @return array<string, scalar>
     */
    public function formatItem(Model $model): array
    {
        $device = $model->device;
        $deviceIp = $device
            ? htmlspecialchars((string) ($device->overwrite_ip ?: (\LibreNMS\Util\IP::isValid($device->hostname) ? $device->hostname : $device->ip)))
            : '';
        $hostnameLink = $device
            ? '<a href="' . route('device.legacy', ['device' => $device->device_id]) . '">' . htmlspecialchars((string) ($device->sysName ?: $device->hostname)) . '</a>'
            : '';

        return [
            'device_ip' => $deviceIp,
            'hostname' => $hostnameLink,
            'mfg' => htmlspecialchars((string) ($model->entPhysicalMfgName ?: '')),
            'descr' => htmlspecialchars((string) ($model->entPhysicalDescr ?? '')),
            'name' => htmlspecialchars((string) ($model->entPhysicalName ?? '')),
            'model' => htmlspecialchars((string) ($model->entPhysicalModelName ?? '')),
            'serial' => htmlspecialchars((string) ($model->entPhysicalSerialNum ?: '')),
            'fw_rev' => htmlspecialchars((string) ($model->entPhysicalFirmwareRev ?: '')),
            'sw_rev' => htmlspecialchars((string) ($model->entPhysicalSoftwareRev ?: '')),
            'type' => __('inventory.' . $model->getAttribute('part_type')),
        ];
    }

    /**
     * Get headers for CSV export
     */
    protected function getExportHeaders(): array
    {
        return [
            'Device IP',
            'Hostname',
            'Manufacturer',
            'Description',
            'Name',
            'Serial Number',
            'FW Revision',
            'SW Revision',
            'Type',
        ];
    }

    /**
     * Format a row for CSV export
     *
     * @param  EntPhysical  $entPhysical
     */
    protected function formatExportRow(Model $entPhysical): array
    {
        $device = $entPhysical->device;

        return [
            ...array_map(StringHelpers::neutralizeCsvFormula(...), [
                $device ? ($device->overwrite_ip ?: (\LibreNMS\Util\IP::isValid($device->hostname) ? $device->hostname : $device->ip)) : '',
                $device ? ($device->sysName ?: $device->hostname) : '',
                $entPhysical->entPhysicalMfgName ?: '',
                $entPhysical->entPhysicalDescr ?: '',
                $entPhysical->entPhysicalName ?: '',
                $entPhysical->entPhysicalSerialNum ?: '',
                $entPhysical->entPhysicalFirmwareRev ?: '',
                $entPhysical->entPhysicalSoftwareRev ?: '',
            ]),
            __('inventory.' . $entPhysical->getAttribute('part_type')),
        ];
    }
}
