<?php

declare(strict_types=1);

namespace LibreNMS\Tests\Unit;

use App\Services\TelequillAnsibleOutput;
use LibreNMS\Tests\TestCase;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Telequill: the reason a backup playbook failed')]
final class TelequillAnsibleOutputTest extends TestCase
{
    private const WARNINGS = "/usr/lib/python3.14/site-packages/ansible/_internal/_ssh/_ssh_agent.py:17: CryptographyDeprecationWarning: DSA is deprecated and support will be removed in a future release.\n"
        . "  from cryptography.hazmat.primitives.asymmetric import dsa\n"
        . "[WARNING]: provided hosts list is empty\n";

    #[TestDox('The failed task\'s stdout is the reason, not the Python warnings on stderr')]
    public function testReasonIsTaskStdout(): void
    {
        $stdout = "TASK [Execute TFTP export script] ****\n"
            . 'fatal: [bridge1]: FAILED! => {"changed": true, "rc": 1, "stderr": "", "stdout": "FAILED: Not in enable mode\nswitch>", "stdout_lines": []}' . "\n";

        $text = TelequillAnsibleOutput::errorText($stdout, self::WARNINGS);

        $this->assertStringNotContainsString('DeprecationWarning', $text);
        $this->assertStringNotContainsString('hazmat', $text);
        $this->assertStringStartsWith('FAILED: Not in enable mode', TelequillAnsibleOutput::reason($text));
    }

    #[TestDox('Without a task result the last lines of the output are the reason')]
    public function testReasonFallsBackToLastLines(): void
    {
        $text = TelequillAnsibleOutput::errorText("ERROR! the playbook: tftpexport.yml could not be found\n", self::WARNINGS);

        $this->assertSame('ERROR! the playbook: tftpexport.yml could not be found', TelequillAnsibleOutput::reason($text));
    }
}
