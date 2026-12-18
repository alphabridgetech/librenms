<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use LibreNMS\Util\Binaries;
use LibreNMS\Util\Version;
use Symfony\Component\Process\Process;

/**
 * Extra version details and the git changelog shown on the Telequill About page
 */
class TelequillAboutInfo
{
    /**
     * @return array<string, mixed>
     */
    public static function data(): array
    {
        $version = Version::get();

        return [
            'version_changelog' => self::changelog(),
            'version_os' => $version->os(),
            'version_kernel' => php_uname('r'),
            'version_docker' => file_exists('/.dockerenv') ? __('Yes (container)') : __('No'),
            'version_redis' => self::redisVersion(),
            'version_ansible' => preg_replace('/^ansible \[core (.+)\]$/', '$1', self::commandVersion(['ansible', '--version'])),
            'version_composer' => preg_replace('/^Composer version (\S+).*$/', '$1', self::commandVersion(['composer', '--version', '--no-ansi'])),
            'version_git' => str_replace('git version ', '', self::commandVersion(['git', '--version'])),
            'git_branch' => $version->git->branch(),
            'git_commit' => substr($version->git->commitHash(), 0, 10),
            'git_commit_date' => $version->git->commitDate(),
        ];
    }

    /** First line of a command's output, or '' if it isn't installed. */
    private static function commandVersion(array $command): string
    {
        $proc = new Process($command, base_path(), ['COMPOSER_ALLOW_SUPERUSER' => 1]);
        $proc->setTimeout(10);
        try {
            $proc->run();
        } catch (\Throwable) {
            return '';
        }

        return $proc->isSuccessful() ? trim(strtok($proc->getOutput(), "\n")) : '';
    }

    private static function redisVersion(): string
    {
        try {
            $info = Redis::connection()->info('server');

            // phpredis nests the result under the section name
            return $info['redis_version'] ?? $info['Server']['redis_version'] ?? '';
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Last 100 commits grouped by the version tag they belong to
     *
     * @return array<string, array{version: string, date: string, commits: list<array{sha: string, date: string, subject: string}>}>
     */
    public static function changelog(): array
    {
        if (! Version::get()->git->isAvailable()) {
            return [];
        }

        $process = new Process([resolve(Binaries::class)->path('git'), 'log', '-n', '100', '--date=short', '--pretty=format:%h|%d|%ad|%s'], base_path());
        $process->run();
        $lines = explode("\n", rtrim($process->getOutput()));

        $changelog = [];
        $currentVersion = 'Unreleased Changes';
        $currentDate = '';

        foreach ($lines as $line) {
            if (empty($line)) {
                continue;
            }

            $parts = explode('|', $line, 4);
            if (count($parts) < 4) {
                continue;
            }

            $sha = $parts[0];
            $decoration = trim($parts[1]);
            $date = $parts[2];
            $subject = $parts[3];

            // Check if this commit has a tag
            if (!empty($decoration)) {
                $decoration = trim($decoration, '()');
                $decParts = explode(',', $decoration);
                foreach ($decParts as $decPart) {
                    $decPart = trim($decPart);
                    if (Str::startsWith($decPart, 'tag: ')) {
                        $currentVersion = substr($decPart, 5);
                        $currentDate = $date;
                        break;
                    } elseif (preg_match('/^v?\d+\.\d+\.\d+/', $decPart)) {
                        $currentVersion = $decPart;
                        $currentDate = $date;
                        break;
                    }
                }
            }

            if (!isset($changelog[$currentVersion])) {
                $changelog[$currentVersion] = [
                    'version' => $currentVersion,
                    'date' => $currentDate,
                    'commits' => []
                ];
            }

            $changelog[$currentVersion]['commits'][] = [
                'sha' => $sha,
                'date' => $date,
                'subject' => $subject
            ];
        }

        return $changelog;
    }
}
