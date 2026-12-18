<?php

namespace App\Http\Requests\Telequill;

use App\Http\Requests\AlertRuleRequest as LibrenmsAlertRuleRequest;

/**
 * Alert rule form plus the Telequill SNMP trap forwarding toggle.
 * TelequillServiceProvider makes LibreNMS resolve this class.
 */
class AlertRuleRequest extends LibrenmsAlertRuleRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $this->merge([
            'snmp_forward' => match ($this->input('snmp_forward')) {
                'on', '1', 1, true => true,
                default => false
            },
        ]);
    }

    public function ruleAttributes(): array
    {
        $attributes = parent::ruleAttributes();
        // template values (count) win, as for the LibreNMS options
        $attributes['extra'] += [
            'snmp_forward' => $this->boolean('snmp_forward'),
            'count' => '-1',
        ];

        return $attributes;
    }
}
