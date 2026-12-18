<?php

namespace App\Http\Parsers;

/**
 * Alert details with Telequill section titles.
 * TelequillServiceProvider makes LibreNMS resolve this class.
 */
class TelequillAlertLogDetailParser extends AlertLogDetailParser
{
    private const TITLES = [
        'Modifications' => 'Changes',
        'All current items' => 'All currently down items',
    ];

    public function parse(array $alert_details): array
    {
        $parsed = parent::parse($alert_details);
        foreach ($parsed['sections'] as &$section) {
            if (isset($section['title'], self::TITLES[$section['title']])) {
                $section['title'] = self::TITLES[$section['title']];
            }
        }

        return $parsed;
    }
}
