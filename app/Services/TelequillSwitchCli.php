<?php

namespace App\Services;

use App\Models\Device;
use phpseclib4\Net\SSH2;
use Symfony\Component\Yaml\Yaml;

/**
 * An interactive CLI session on a switch, with the login of its Ansible inventory file (Configuration tab).
 *
 * Every command waits for the prompt ("<name>#" or "<name>>"), pages through "--More--", and returns what the switch
 * printed without the echoed command and the prompt.
 */
class TelequillSwitchCli
{
    /** what the Alphabridge CLIs print when they refuse a command */
    public const REFUSED = '/\^\s*$|Unknown command|Bad parameter|Invalid input|Incomplete command|Command incomplete|Too many parameters|% ?Error|error:/mi';

    private const PROMPT = '/(?:^|\n)([^\s#>()]+)(?:\([^)]*\))?([#>])\s*$/';

    private SSH2 $ssh;
    private string $prompt = '';

    public function __construct(public readonly Device $device, private int $timeout = 20)
    {
        [$host, $user, $password] = self::login($device);

        $this->ssh = new SSH2($host, 22, 10);
        if (! $this->ssh->login($user, $password)) {
            throw new \RuntimeException("SSH login to $host as $user failed.");
        }
        $this->ssh->setWindowSize(200, 24);
        $this->ssh->setTimeout($this->timeout);

        $this->readToPrompt();
        if ($this->mode() === '>') {
            $out = $this->send('enable', '/assword:\s*$|[#>]\s*$/');
            if (preg_match('/assword:\s*$/', $out)) {
                $this->send($password);
            }
        }
        if ($this->mode() !== '#') {
            throw new \RuntimeException("Could not enter enable mode on $host.");
        }
        $this->send('terminal length 0');
    }

    /**
     * @return array{0: string, 1: string, 2: string} host, user, password from the inventory file
     */
    public static function login(Device $device): array
    {
        $file = TelequillAnsibleInventory::file($device);
        if (! is_file($file)) {
            throw new \RuntimeException("This switch has no inventory file ($file).");
        }
        $hosts = Yaml::parseFile($file)['all']['children']['alphabridge_devices']['hosts'] ?? [];
        $host = reset($hosts) ?: [];
        if (empty($host['ansible_host']) || empty($host['ansible_user'])) {
            throw new \RuntimeException("The inventory file $file has no SSH login.");
        }

        return [(string) $host['ansible_host'], (string) $host['ansible_user'], (string) ($host['ansible_password'] ?? '')];
    }

    /** the switch's name, from its prompt (config modes add "_config...": "Switch_config#", "Switch_config_ge1/1#") */
    public function name(): string
    {
        return preg_match(self::PROMPT, $this->prompt, $m) ? preg_replace('/_config.*$/', '', $m[1]) : '';
    }

    /** '#' (enable or config mode), '>' (user mode) */
    public function mode(): string
    {
        return preg_match(self::PROMPT, $this->prompt, $m) ? $m[2] : '';
    }

    public function inConfigMode(): bool
    {
        return (bool) preg_match('/_config[^\s#>]*#\s*$|\([^)]*config[^)]*\)#\s*$/i', $this->prompt);
    }

    /** back to enable mode: "exit" leaves one config level ("end" is not a command on these switches) */
    public function leaveConfigMode(): void
    {
        for ($i = 0; $i < 5 && $this->inConfigMode(); $i++) {
            $this->send('exit');
        }
    }

    /**
     * Sends one line and returns the switch's answer (without the echo and the prompt).
     */
    public function send(string $line, string $until = self::PROMPT, ?int $timeout = null): string
    {
        $this->ssh->write($line . "\n");
        $out = $this->readToPrompt($until, $timeout ?? $this->timeout);

        $lines = preg_split('/\n/', $out);
        if ($lines && str_contains($lines[0], trim($line)) && trim($line) !== '') {
            array_shift($lines);
        }

        return trim(implode("\n", $lines));
    }

    /** sends a line and says whether the switch refused it */
    public function refused(string $output): bool
    {
        return (bool) preg_match(self::REFUSED, $output);
    }

    public function close(): void
    {
        $this->ssh->disconnect();
    }

    private function readToPrompt(string $until = self::PROMPT, ?int $timeout = null): string
    {
        $buffer = '';
        $end = microtime(true) + ($timeout ?? $this->timeout);
        $this->ssh->setTimeout(1);

        while (microtime(true) < $end) {
            $chunk = $this->ssh->read('', SSH2::READ_NEXT);
            if ($chunk === true || $chunk === '' || $this->ssh->isTimeout()) {
                $chunk = ''; // nothing new within the 1 s read timeout
            } elseif ($chunk === false || ! $this->ssh->isConnected()) {
                throw new \RuntimeException('The switch closed the SSH session.');
            }
            if ($chunk === '') {
                if ($buffer !== '' && preg_match($until, self::clean($buffer))) {
                    break;
                }
                continue;
            }
            $buffer .= $chunk;
            if (preg_match('/-+ ?more ?-+\s*$/i', self::clean($buffer))) {
                $this->ssh->write(' ');
            }
        }

        $this->ssh->setTimeout($this->timeout);
        $clean = self::clean($buffer);
        if (! preg_match($until, $clean)) {
            throw new \RuntimeException('The switch did not answer in time.');
        }

        if (preg_match('/([^\n]*)$/', $clean, $m) && preg_match(self::PROMPT, $m[1])) {
            $this->prompt = $m[1];
            $clean = substr($clean, 0, -strlen($m[1]));
        }

        return $clean;
    }

    private static function clean(string $text): string
    {
        $text = preg_replace('/\x1b\[[0-9;?]*[A-Za-z]/', '', $text);
        while (preg_match('/[^\x08]\x08/', $text)) {
            $text = preg_replace('/[^\x08]\x08/', '', $text);
        }
        $text = preg_replace('/\s*-+ ?more ?-+ */i', "\n", $text);

        return str_replace(["\r\n", "\r"], "\n", $text);
    }
}
