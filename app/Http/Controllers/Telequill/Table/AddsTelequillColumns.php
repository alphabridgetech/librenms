<?php

namespace App\Http\Controllers\Telequill\Table;

use App\Models\Device;
use LibreNMS\Util\IP;

/**
 * Helpers for adding Telequill columns to LibreNMS table rows
 */
trait AddsTelequillColumns
{
    /**
     * Insert $insert into $row right after the key (or list value) $after; append when it is missing.
     *
     * @param  array<array-key, mixed>  $row
     * @param  array<array-key, mixed>  $insert
     * @return array<array-key, mixed>
     */
    protected function insertAfter(array $row, string $after, array $insert): array
    {
        $result = [];
        $inserted = false;
        foreach ($row as $key => $value) {
            is_int($key) ? $result[] = $value : $result[$key] = $value;
            if (! $inserted && ($key === $after || (is_int($key) && $value === $after))) {
                $result = $this->append($result, $insert);
                $inserted = true;
            }
        }

        return $inserted ? $result : $this->append($result, $insert);
    }

    /**
     * Add entries keeping string keys and numbering list entries on
     *
     * @param  array<array-key, mixed>  $row
     * @param  array<array-key, mixed>  $entries
     * @return array<array-key, mixed>
     */
    private function append(array $row, array $entries): array
    {
        foreach ($entries as $key => $value) {
            is_int($key) ? $row[] = $value : $row[$key] = $value;
        }

        return $row;
    }

    /**
     * Management IP of a device: the overwrite IP, the hostname when it is an IP, otherwise the resolved IP
     */
    protected function deviceIp(?Device $device): string
    {
        if (! $device) {
            return '';
        }

        return (string) ($device->overwrite_ip ?: (IP::isValid($device->hostname) ? $device->hostname : $device->ip));
    }
}
