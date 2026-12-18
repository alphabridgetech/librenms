<?php

namespace App\Services;

use App\ConfigRepository;

/**
 * LibreNMS' config repository plus Telequill's own settings definitions
 * (resources/definitions/telequill_config_definitions.json), so Telequill settings
 * get defaults, validation and a place on the Settings page without editing
 * LibreNMS' config_definitions.json. Bound by App\Providers\TelequillServiceProvider.
 */
class TelequillConfigRepository extends ConfigRepository
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function getDefinitions(): array
    {
        $file = dirname(__DIR__, 2) . '/resources/definitions/telequill_config_definitions.json';
        $telequill = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return array_replace(parent::getDefinitions(), $telequill['config'] ?? []);
    }
}
