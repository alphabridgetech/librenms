<?php

namespace App\Services;

/**
 * The useful part of a failed ansible-playbook run, for the messages the Backup page shows.
 *
 * Python prints deprecation warnings (paramiko, cryptography) on stderr on every run, while the playbook's own
 * reason ("FAILED: Not in enable mode", "FAILED: TFTP transfer failed or timed out") is in the failed task's
 * stdout, so stderr alone only ever showed a warning.
 */
class TelequillAnsibleOutput
{
    /**
     * stdout and stderr together, without Python and Ansible warnings.
     */
    public static function errorText(string $stdout, string $stderr): string
    {
        $lines = preg_split('/\R/', $stdout . "\n" . $stderr) ?: [];
        $kept = [];
        $skipNextIndented = false;

        foreach ($lines as $line) {
            if (preg_match('/^\S+\.py:\d+: \w*Warning: /', $line)) {
                $skipNextIndented = true; // the warning's source line follows, indented

                continue;
            }
            if ($skipNextIndented && preg_match('/^\s+\S/', $line)) {
                $skipNextIndented = false;

                continue;
            }
            $skipNextIndented = false;

            if (preg_match('/^\[(DEPRECATION )?WARNING\]/', $line) || trim($line) === '') {
                continue;
            }
            $kept[] = $line;
        }

        return trim(implode("\n", $kept));
    }

    /**
     * The failed task's stdout or msg ("FAILED: Not in enable mode ..."), or the last lines of the output.
     */
    public static function reason(string $errorText, int $length = 300): string
    {
        foreach (['stdout', 'msg'] as $field) {
            if (preg_match('/"' . $field . '":\s*"((?:[^"\\\\]|\\\\.)+)"/', $errorText, $matches)) {
                return mb_substr(trim(stripcslashes($matches[1])), 0, $length);
            }
        }

        $lastLines = array_slice(preg_split('/\R/', strip_tags($errorText)) ?: [], -3);

        return mb_substr(trim(implode(' ', $lastLines)), 0, $length);
    }
}
