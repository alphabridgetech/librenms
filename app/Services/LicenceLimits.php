<?php

namespace App\Services;

use App\Exceptions\LicenceLimitException;
use App\Models\Device;
use App\Models\Eventlog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use LibreNMS\Enum\Severity;

/**
 * User and switch limits from the licence file (base_path('license.key'),
 * the same file the License page uploads).
 *
 * Licence "data" fields used here (all optional, null/missing = no limit):
 *   max_users     int   - users that may exist
 *   max_devices   int   - devices (switches) that may be monitored
 *   model_limits  {key: int} - per model; key is the device hardware
 *                 ("AS300/56/XC") or family/speed ("switchv1alphabridge/100g").
 *                 A device whose model is not listed counts only toward
 *                 max_devices.
 *
 * The signature is checked against resources/licence/vendor_public.key,
 * which ships with the code: a public key uploaded through the web page
 * does not count here, so a self-signed licence can't lift the limits.
 *
 * - No, bad or expired licence: nothing new can be added; what exists
 *   keeps working (nothing is disabled).
 * - Valid licence: devices beyond a limit (newest first, by device_id) are
 *   disabled and marked with the device attrib licence_blocked; they are
 *   enabled again (back to their earlier state) when a licence allows them.
 *   Runs every 5 minutes from the scheduler, after a licence upload, and
 *   with `lnms licence:enforce`.
 */
class LicenceLimits
{
    public const BLOCK_ATTRIB = 'licence_blocked';

    private static ?array $state = null;

    public static function licencePath(): string
    {
        return base_path('license.key');
    }

    public static function vendorKeyPath(): string
    {
        return resource_path('licence/vendor_public.key');
    }

    /** The installed licence, read once per request. */
    public static function state(): array
    {
        if (self::$state === null) {
            $file = self::licencePath();
            $key = self::vendorKeyPath();
            self::$state = self::read(
                is_file($file) ? (string) file_get_contents($file) : null,
                is_file($key) ? (string) file_get_contents($key) : null,
            );
        }

        return self::$state;
    }

    /** Test hook / after an upload. */
    public static function use(?array $state): void
    {
        self::$state = $state;
    }

    /**
     * Parse and check a licence. status: valid | missing | invalid | expired.
     */
    public static function read(?string $licence, ?string $publicKey, ?Carbon $now = null): array
    {
        $state = [
            'status' => 'missing',
            'message' => 'No licence file is installed.',
            'data' => [],
            'max_users' => null,
            'max_devices' => null,
            'models' => [],
        ];

        if ($licence === null || trim($licence) === '') {
            return $state;
        }

        $json = json_decode($licence, true);
        if (! is_array($json) || ! is_array($json['data'] ?? null) || ! is_string($json['signature'] ?? null)) {
            return ['status' => 'invalid', 'message' => 'The licence file is not in the expected format.'] + $state;
        }

        $key = $publicKey ? @openssl_pkey_get_public($publicKey) : false;
        $signature = base64_decode($json['signature'], true);
        if (! $key || $signature === false
            || openssl_verify(json_encode($json['data']), $signature, $key, OPENSSL_ALGO_SHA256) !== 1) {
            return ['status' => 'invalid', 'message' => 'The licence file is not signed by the vendor.'] + $state;
        }

        $data = $json['data'];
        $state['data'] = $data;
        $state['max_users'] = self::limitValue($data['max_users'] ?? null);
        $state['max_devices'] = self::limitValue($data['max_devices'] ?? null);
        foreach ((array) ($data['model_limits'] ?? []) as $model => $count) {
            $model = trim((string) $model);
            if ($model !== '' && ($count = self::limitValue($count)) !== null) {
                $state['models'][$model] = $count;
            }
        }

        try {
            $expiry = empty($data['expiry']) ? null : Carbon::parse($data['expiry'])->endOfDay();
        } catch (\Throwable) {
            $expiry = null;
        }
        if ($expiry === null) {
            return ['status' => 'invalid', 'message' => 'The licence has no valid expiry date.'] + $state;
        }
        if ($expiry->lt($now ?? Carbon::now())) {
            return ['status' => 'expired', 'message' => 'The licence expired on ' . $expiry->toDateString() . '.'] + $state;
        }

        return ['status' => 'valid', 'message' => 'Licence valid until ' . $expiry->toDateString() . '.'] + $state;
    }

    private static function limitValue($v): ?int
    {
        return is_numeric($v) && (int) $v >= 0 ? (int) $v : null;
    }

    // ---------------------------------------------------------------- adding

    /** Null when a user may be added, otherwise why not. */
    public static function userBlockReason(): ?string
    {
        $count = User::count();
        if ($count === 0) {
            return null;                    // first admin of a fresh install
        }

        $state = self::state();
        if ($state['status'] !== 'valid') {
            return "New users can't be added: " . $state['message'];
        }
        if ($state['max_users'] !== null && $count >= $state['max_users']) {
            return "User limit reached: {$count} of {$state['max_users']} users allowed by the licence.";
        }

        return null;
    }

    /** Null when a device may be added, otherwise why not. */
    public static function deviceBlockReason(): ?string
    {
        $state = self::state();
        if ($state['status'] !== 'valid') {
            return "New switches can't be added: " . $state['message'];
        }

        if ($state['max_devices'] !== null) {
            $count = self::devices()->reject(fn (Device $d) => self::isBlocked($d))->count();
            if ($count >= $state['max_devices']) {
                return "Switch limit reached: {$count} of {$state['max_devices']} switches allowed by the licence.";
            }
        }

        return null;
    }

    public static function assertCanAddUser(): void
    {
        if ($reason = self::userBlockReason()) {
            throw new LicenceLimitException($reason);
        }
    }

    public static function assertCanAddDevice(): void
    {
        if ($reason = self::deviceBlockReason()) {
            throw new LicenceLimitException($reason);
        }
    }

    // ---------------------------------------------------------------- models

    /**
     * The licence model key $device counts against, null while it isn't
     * known yet (not discovered), false when its model isn't in the licence.
     */
    public static function modelKey(Device $device, array $models): string|false|null
    {
        if (! $models) {
            return null;
        }

        $hardware = trim((string) $device->hardware);
        if ($hardware !== '') {
            foreach (array_keys($models) as $key) {
                if (strcasecmp($key, $hardware) === 0) {
                    return $key;
                }
            }
        }

        $caps = DeviceCapabilities::for($device);
        $family = (string) ($caps['family'] ?? '');
        $speed = (string) ($caps['speed_slug'] ?? '');
        if ($family !== '' && $speed !== '') {
            foreach (array_keys($models) as $key) {
                if (strcasecmp($key, "$family/$speed") === 0) {
                    return $key;
                }
            }
        }

        // Not discovered far enough to tell: no hardware, or speed (ports)
        // still unknown while the licence has a family/speed key for it.
        if ($hardware === '' && $speed === '') {
            return null;
        }
        if ($speed === '' && $family !== '') {
            foreach (array_keys($models) as $key) {
                if (stripos($key, "$family/") === 0) {
                    return null;
                }
            }
        }

        return false;
    }

    public static function modelLabel(Device $device): string
    {
        $caps = DeviceCapabilities::for($device);
        $parts = array_filter([$device->hardware, $caps['family'] && $caps['speed_slug'] ? "{$caps['family']}/{$caps['speed_slug']}" : null]);

        return $parts ? implode(' / ', $parts) : 'not discovered yet';
    }

    /**
     * Devices the licence does not allow: [device_id => reason].
     * Oldest devices (lowest device_id) keep their place.
     */
    public static function plan(?array $state = null, ?Collection $devices = null): array
    {
        $state ??= self::state();
        if ($state['status'] !== 'valid') {
            return [];
        }

        $devices ??= self::devices();
        $models = $state['models'];
        $used = array_fill_keys(array_keys($models), 0);
        $total = 0;
        $blocked = [];

        foreach ($devices->sortBy('device_id') as $device) {
            if ($state['max_devices'] !== null && $total >= $state['max_devices']) {
                $blocked[$device->device_id] = "Switch limit reached (licence allows {$state['max_devices']}).";
                continue;
            }

            // unlisted model (false) or not discovered yet (null): total limit only
            $key = self::modelKey($device, $models);
            if (is_string($key)) {
                if ($used[$key] >= $models[$key]) {
                    $blocked[$device->device_id] = "Model limit reached for {$key} (licence allows {$models[$key]}).";
                    continue;
                }
                $used[$key]++;
            }

            $total++;
        }

        return $blocked;
    }

    /**
     * Disable devices the licence doesn't allow, enable the ones it allows
     * again. Does nothing unless the licence is valid.
     *
     * @return array{status: string, blocked: array, released: array}
     */
    public static function enforce(): array
    {
        $state = self::state();
        $result = ['status' => $state['status'], 'blocked' => [], 'released' => []];
        if ($state['status'] !== 'valid') {
            return $result;
        }

        $devices = self::devices();
        $plan = self::plan($state, $devices);

        foreach ($devices as $device) {
            $mark = self::blockMark($device);

            if (isset($plan[$device->device_id])) {
                $reason = $plan[$device->device_id];
                if ($mark === null || $mark['reason'] !== $reason) {
                    $device->setAttrib(self::BLOCK_ATTRIB, json_encode([
                        'reason' => $reason,
                        'was_disabled' => $mark['was_disabled'] ?? (bool) $device->disabled,
                    ]));
                }
                if (! $device->disabled) {
                    $device->disabled = 1;
                    $device->save();
                }
                if ($mark === null) {
                    Eventlog::log("Disabled by licence: $reason", $device, 'system', Severity::Warning);
                    $result['blocked'][$device->device_id] = $reason;
                }
            } elseif ($mark !== null) {
                $device->forgetAttrib(self::BLOCK_ATTRIB);
                $device->disabled = $mark['was_disabled'] ? 1 : 0;
                $device->save();
                Eventlog::log('Allowed by licence again' . ($mark['was_disabled'] ? '' : ', enabled'), $device, 'system', Severity::Ok);
                $result['released'][$device->device_id] = $mark['reason'];
            }
        }

        return $result;
    }

    // ---------------------------------------------------------------- state

    /** {reason, was_disabled} when the licence disabled $device, else null. */
    public static function blockMark(Device $device): ?array
    {
        $raw = $device->getAttrib(self::BLOCK_ATTRIB);
        if ($raw === null) {
            return null;
        }
        $mark = json_decode((string) $raw, true);

        return [
            'reason' => (string) ($mark['reason'] ?? $raw),
            'was_disabled' => (bool) ($mark['was_disabled'] ?? false),
        ];
    }

    public static function isBlocked(Device $device): bool
    {
        return $device->getAttrib(self::BLOCK_ATTRIB) !== null;
    }

    /** Counts for the License page and API. */
    public static function usage(): array
    {
        $state = self::state();
        $devices = self::devices();
        $blocked = $devices->filter(fn (Device $d) => self::isBlocked($d));
        $active = $devices->reject(fn (Device $d) => self::isBlocked($d));

        $models = [];
        foreach ($state['models'] as $key => $limit) {
            $models[$key] = ['limit' => $limit, 'used' => 0];
        }
        foreach ($active as $device) {
            $key = self::modelKey($device, $state['models']);
            if (is_string($key)) {
                $models[$key]['used']++;
            }
        }

        return [
            'status' => $state['status'],
            'message' => $state['message'],
            'users' => ['used' => User::count(), 'limit' => $state['max_users']],
            'devices' => ['used' => $active->count(), 'limit' => $state['max_devices']],
            'models' => $models,
            'blocked' => $blocked->sortBy('device_id')->map(fn (Device $d) => [
                'device_id' => $d->device_id,
                'hostname' => $d->hostname,
                'display' => $d->displayName(),
                'model' => self::modelLabel($d),
                'reason' => self::blockMark($d)['reason'],
            ])->values()->all(),
            'can_add_user' => self::userBlockReason(),
            'can_add_device' => self::deviceBlockReason(),
        ];
    }

    private static function devices(): Collection
    {
        return Device::with('attribs')->orderBy('device_id')->get();
    }
}
