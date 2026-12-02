<?php

namespace App\Console\Commands;

use App\Services\LicenceLimits;
use Illuminate\Console\Command;

class LicenceEnforce extends Command
{
    protected $signature = 'licence:enforce {--dry-run : Only show what the licence allows}';

    protected $description = 'Apply the licence user/switch limits (disable switches over the limit, enable allowed ones)';

    public function handle(): int
    {
        $usage = LicenceLimits::usage();
        $this->line("Licence: {$usage['status']} - {$usage['message']}");
        $this->line('Users:    ' . $usage['users']['used'] . ' / ' . ($usage['users']['limit'] ?? 'no limit'));
        $this->line('Switches: ' . $usage['devices']['used'] . ' / ' . ($usage['devices']['limit'] ?? 'no limit'));
        foreach ($usage['models'] as $model => $m) {
            $this->line("  {$model}: {$m['used']} / {$m['limit']}");
        }

        if ($this->option('dry-run')) {
            $plan = LicenceLimits::plan();
            $this->line($plan ? 'Would be disabled:' : 'All switches allowed.');
            foreach ($plan as $id => $reason) {
                $this->line("  device $id: $reason");
            }

            return 0;
        }

        $result = LicenceLimits::enforce();
        foreach ($result['blocked'] as $id => $reason) {
            $this->warn("Disabled device $id: $reason");
        }
        foreach ($result['released'] as $id => $reason) {
            $this->info("Allowed device $id again");
        }
        if ($result['status'] !== 'valid') {
            $this->warn('Licence not valid: no switch was disabled or enabled; adding users and switches is blocked.');
        }

        return 0;
    }
}
