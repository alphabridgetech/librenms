<?php

namespace App\Http\Controllers\Traits;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use App\Models\Device;
use App\Models\Eventlog;
use LibreNMS\Enum\Severity;
use Symfony\Component\Yaml\Yaml;

trait HandlesPushConfiguration
{
    protected $venv;
    protected $pluginPath;

    protected function loadTemplateData(string $templateName, ?string $folder = null): ?array
    {
        $slug = Str::slug($templateName);
        $templatesDir = resource_path('templates');
        
        if (!empty($folder)) {
            $path = $templatesDir . DIRECTORY_SEPARATOR . Str::slug($folder) . DIRECTORY_SEPARATOR . $slug . '.json';
            if (file_exists($path)) {
                $content = file_get_contents($path);
                return json_decode($content, true);
            }
        }
        
        $path = $templatesDir . DIRECTORY_SEPARATOR . $slug . '.json';
        if (file_exists($path)) {
            $content = file_get_contents($path);
            return json_decode($content, true);
        }

        $path = $templatesDir . DIRECTORY_SEPARATOR . 'general' . DIRECTORY_SEPARATOR . $slug . '.json';
        if (file_exists($path)) {
            $content = file_get_contents($path);
            return json_decode($content, true);
        }

        // Fallback: search all files in templates directory
        if (is_dir($templatesDir)) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($templatesDir));
            foreach ($files as $file) {
                if ($file->isFile() && basename($file->getPathname()) === $slug . '.json') {
                    $content = file_get_contents($file->getPathname());
                    return json_decode($content, true);
                }
            }
        }

        return null;
    }

    protected function initAnsible()
    {
        $this->venv = base_path('librenms-ansible-inventory-plugin/bin/activate');
        $this->pluginPath = \App\Services\TelequillDefaults::ansiblePath();
    }

    protected function runAnsible(string $playbook, string $hosts, array $extraVars = []): array
    {
        $this->initAnsible();
        $extraVarsString = "";

        if (!empty($extraVars)) {
            $json = json_encode($extraVars);
            $extraVarsString = " --extra-vars '" . $json . "'";
        }

        $cmd = "source {$this->venv} && ansible-playbook -i {$hosts} {$playbook}{$extraVarsString} 2>&1";
        
        $output = [];
        $returnCode = 0;
        exec($cmd, $output, $returnCode);
        
        return [
            'output' => implode("\n", $output),
            'exit_code' => $returnCode
        ];
    }

    protected function generateInventoryYaml($hostname, $ip, $user, $pass, $community)
    {
        $inventory = [
            'alphabridge_devices' => [
                'hosts' => [
                    $hostname => [
                        'ansible_host' => $ip,
                        'ansible_user' => $user,
                        'ansible_password' => $pass,
                        'snmp_community' => $community
                    ]
                ]
            ]
        ];
        return Yaml::dump($inventory);
    }

    protected function logTemplatePush(Request $request, ?Device $device, string $ip, int $commandCount, bool $isFailed, ?string $errorMessage = null): void
    {
        $templateLabel = $request->input('loaded_template_name') ?: $request->input('template_name');
        $templateLabel = $templateLabel ?: 'Direct/Manual Commands';

        $username = Auth::check() ? Auth::user()->username : 'unknown';
        $status = $isFailed ? 'FAILED' : 'success';

        $message = "{$username} pushed template \"{$templateLabel}\" to {$ip} ({$commandCount} command(s)) - {$status}";
        if ($isFailed && $errorMessage) {
            $message .= ": {$errorMessage}";
        }

        Eventlog::log($message, $device, 'template_push', $isFailed ? Severity::Error : Severity::Ok);
    }

    /**
     * Remember what was submitted for this device+template so the Template
     * Push page can pre-fill the form next time the same combination is
     * loaded. Saved regardless of push success/failure - a bad SSH attempt
     * shouldn't cost the user their typed values. Never allowed to block
     * the actual push.
     */
    protected function saveTemplatePushValues(Request $request, Device $device): void
    {
        try {
            \App\Models\TemplatePushValue::upsertFor(
                $device->device_id,
                $request->input('loaded_template_name'),
                $request->input('template_folder'),
                [
                    'field_values' => $request->filled('field_values') ? json_decode($request->input('field_values'), true) : null,
                    'port_mode' => $request->input('port_mode'),
                    'pvid' => $request->input('pvid'),
                    'custom_commands' => $request->input('custom_commands'),
                    'selected_interfaces' => $request->input('selected_interfaces') ?: null,
                    'user_id' => Auth::check() ? Auth::user()->user_id : null,
                ]
            );
        } catch (\Exception $e) {
            Log::warning('Failed to save template push values: ' . $e->getMessage());
        }
    }

    protected function processPush(Request $request)
    {
        $this->initAnsible();
        $validIPs = [];
        if ($request->filled('valid_ips')) {
            $validIPs = json_decode($request->valid_ips, true);
        } else {
            $lines = explode("\n", $request->hostname);
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line && !str_starts_with($line, '#') && filter_var($line, FILTER_VALIDATE_IP)) {
                    $validIPs[] = $line;
                }
            }
        }

        if (empty($validIPs)) {
            return response()->json(['success' => false, 'message' => 'No valid IP addresses found'], 400);
        }

        // Persist a freshly uploaded file to temp/configs/ (so it shows up
        // under "Uploaded Files" next time) regardless of whether its
        // content ends up being used below - direct_commands may hold an
        // edited version of it and take priority, but the original upload
        // should still be saved either way.
        $uploadedFilePath = null;
        if ($request->hasFile('config_file')) {
            $configFile = $request->file('config_file');
            $dateFolder = now()->format('Y-m-d');
            $filename = time() . '_' . $configFile->getClientOriginalName();
            $storedPath = $configFile->storeAs('temp/configs/' . $dateFolder, $filename);
            $uploadedFilePath = storage_path('app/' . $storedPath);

            if (!file_exists($uploadedFilePath)) {
                return response()->json(['success' => false, 'message' => 'Config file upload failed'], 500);
            }
        }

        $commands = [];
        $selectedInterfaces = $request->input('selected_interfaces', []);

        if ($request->filled('direct_commands')) {
            $commands = explode("\n", trim($request->direct_commands));
            $commands = array_filter(array_map('trim', $commands), function ($cmd) {
                return !empty($cmd) && !str_starts_with($cmd, '#');
            });
            $commands = array_values($commands);
        } elseif ($request->has('use_template_commands')) {
            if ($request->filled('loaded_template_name')) {
                $data = $this->loadTemplateData($request->loaded_template_name, $request->input('template_folder'));
                if ($data) {
                    $commands = $data['commands'] ?? [];
                    if (empty($selectedInterfaces) && isset($data['interfaces'])) {
                        $selectedInterfaces = $data['interfaces'];
                    }
                }
            } elseif ($request->filled('loaded_filename')) {
                $filePath = $request->loaded_filename;
                if (Storage::disk('local')->exists($filePath)) {
                    $fileContent = file(storage_path('app/' . $filePath), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                    foreach ($fileContent as $line) {
                        $line = trim($line);
                        if ($line === '' || str_starts_with($line, '#')) continue;
                        $commands[] = $line;
                    }
                }
            }
        }

        if (empty($commands) && $uploadedFilePath) {
            $fileContent = file($uploadedFilePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach ($fileContent as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#')) continue;
                $commands[] = $line;
            }
        }

        if (empty($commands)) {
            return response()->json(['success' => false, 'message' => 'No valid commands found in config file or template'], 400);
        }

        $inventoryDir = \App\Services\TelequillDefaults::ansiblePath('hosts') . '/';
        if (!file_exists($inventoryDir)) {
            mkdir($inventoryDir, 0755, true);
        }

        $results = [];
        $successCount = 0;
        $failedCount = 0;

        foreach ($validIPs as $ip) {
            $hostnameip = trim($ip);
            $device = Device::where('hostname', $hostnameip)->orWhere('overwrite_ip', $hostnameip)->first();
            
            $reqUser = ($request->input('ansible_user') ?: \App\Services\TelequillDefaults::sshUser());
            $reqPass = ($request->input('ansible_password') ?: \App\Services\TelequillDefaults::sshPassword());
            $reqCommunity = ($request->input('snmp_community') ?: \App\Services\TelequillDefaults::snmpCommunity());
            
            $ansibleUser = ($device && !empty($device->ssh_user)) ? $device->ssh_user : $reqUser;
            $ansiblePassword = ($device && !empty($device->ssh_pass)) ? $device->ssh_pass : $reqPass;
            $snmpCommunity = ($device && !empty($device->community)) ? $device->community : $reqCommunity;

            $hostname = 'bridge_' . str_replace('.', '_', $hostnameip);
            $inventoryFile = $inventoryDir . $hostname . ".yml";

            $inventoryContent = $this->generateInventoryYaml($hostname, $hostnameip, $ansibleUser, $ansiblePassword, $snmpCommunity);
            file_put_contents($inventoryFile, $inventoryContent);

            $playbook = $this->pluginPath . "/playbooks/push/firstconfiguploadip.yml";
            $extraVars = [
                'cli_commands' => $commands,
            ];

            try {
                $ansibleResult = $this->runAnsible($playbook, $inventoryFile, $extraVars);
                $output = $ansibleResult['output'];
                $exitCode = $ansibleResult['exit_code'];
                $isFailed = ($exitCode !== 0) || (strpos($output, 'failed=1') !== false) || (strpos($output, 'unreachable=1') !== false) || (strpos($output, 'ERROR:') !== false);

                if ($isFailed) {
                    $results[] = ['ip' => $ip, 'hostname' => $hostname, 'status' => 'failed', 'ansible_output' => $output];
                    $failedCount++;
                } else {
                    $results[] = ['ip' => $ip, 'hostname' => $hostname, 'status' => 'success', 'ansible_output' => $output];
                    $successCount++;
                }

                $this->logTemplatePush($request, $device, $ip, count($commands), $isFailed);
            } catch (\Exception $e) {
                $results[] = ['ip' => $ip, 'hostname' => $hostname, 'status' => 'failed', 'error' => $e->getMessage()];
                $failedCount++;

                $this->logTemplatePush($request, $device, $ip, count($commands), true, $e->getMessage());
            }
        }

        return response()->json([
            'success' => ($failedCount === 0),
            'message' => ($failedCount === 0) ? "Successfully processed {$successCount} device(s)" : "Processed with {$failedCount} failure(s). Success: {$successCount}, Failed: {$failedCount}",
            'results' => $results,
            'summary' => ['total' => count($validIPs), 'success' => $successCount, 'failed' => $failedCount]
        ]);
    }

    protected function processPushNetworkCommand(Request $request)
    {
        $this->initAnsible();
        $validIPs = [];
        if ($request->filled('valid_ips')) {
            $validIPs = json_decode($request->valid_ips, true);
        } else {
            $lines = explode("\n", $request->hostname);
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line && !str_starts_with($line, '#') && filter_var($line, FILTER_VALIDATE_IP)) {
                    $validIPs[] = $line;
                }
            }
        }

        if (empty($validIPs)) {
            return response()->json(['success' => false, 'message' => 'No valid IP addresses found'], 400);
        }

        $commands = [];
        $selectedInterfaces = $request->input('selected_interfaces', []);
        
        if ($request->filled('direct_commands')) {
            $commands = explode("\n", trim($request->direct_commands));
            $commands = array_filter(array_map('trim', $commands), function ($cmd) {
                return !empty($cmd) && !str_starts_with($cmd, '#');
            });
            $commands = array_values($commands);
        } elseif ($request->has('use_template_commands')) {
            if ($request->filled('loaded_template_name')) {
                $data = $this->loadTemplateData($request->loaded_template_name, $request->input('template_folder'));
                if ($data) {
                    $commands = $data['commands'] ?? [];
                    if (empty($selectedInterfaces) && isset($data['interfaces'])) {
                        $selectedInterfaces = $data['interfaces'];
                    }
                }
            } elseif ($request->filled('loaded_filename')) {
                $filePath = $request->loaded_filename;
                if (Storage::disk('local')->exists($filePath)) {
                    $fileContent = file(storage_path('app/' . $filePath), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                    foreach ($fileContent as $line) {
                        $line = trim($line);
                        if ($line === '' || str_starts_with($line, '#')) continue;
                        $commands[] = $line;
                    }
                }
            }
        }

        if (empty($commands) && $request->hasFile('config_file')) {
            $configFile = $request->file('config_file');
            $dateFolder = now()->format('Y-m-d');
            $filename = time() . '_' . $configFile->getClientOriginalName();
            $storedPath = $configFile->storeAs('temp/configs/' . $dateFolder, $filename);
            $fullPath = storage_path('app/' . $storedPath);

            if (!file_exists($fullPath)) {
                return response()->json(['success' => false, 'message' => 'Config file upload failed'], 500);
            }

            $fileContent = file($fullPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach ($fileContent as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#')) continue;
                $commands[] = $line;
            }
        }

        if (empty($commands)) {
            return response()->json(['success' => false, 'message' => 'No valid commands found in config file or template'], 400);
        }

        $inventoryDir = \App\Services\TelequillDefaults::ansiblePath('hosts') . '/';
        if (!file_exists($inventoryDir)) {
            mkdir($inventoryDir, 0755, true);
        }

        $results = [];
        $successCount = 0;
        $failedCount = 0;

        foreach ($validIPs as $ip) {
            $hostnameip = trim($ip);
            $device = Device::where('hostname', $hostnameip)->orWhere('overwrite_ip', $hostnameip)->first();

            if ($device && $request->filled('loaded_template_name')) {
                $this->saveTemplatePushValues($request, $device);
            }

            $reqUser = ($request->input('ansible_user') ?: \App\Services\TelequillDefaults::sshUser());
            $reqPass = ($request->input('ansible_password') ?: \App\Services\TelequillDefaults::sshPassword());
            $reqCommunity = ($request->input('snmp_community') ?: \App\Services\TelequillDefaults::snmpCommunity());

            $ansibleUser = ($device && !empty($device->ssh_user)) ? $device->ssh_user : $reqUser;
            $ansiblePassword = ($device && !empty($device->ssh_pass)) ? $device->ssh_pass : $reqPass;
            $snmpCommunity = ($device && !empty($device->community)) ? $device->community : $reqCommunity;

            $hostname = 'bridge_' . str_replace('.', '_', $hostnameip);
            $inventoryFile = $inventoryDir . $hostname . ".yml";

            $inventoryContent = $this->generateInventoryYaml($hostname, $hostnameip, $ansibleUser, $ansiblePassword, $snmpCommunity);
            file_put_contents($inventoryFile, $inventoryContent);

            $playbook = $this->pluginPath . "/playbooks/push/pushconfigtempuploadip.yml";
            $extraVars = [
                'cli_commands' => $commands,
            ];

            try {
                $ansibleResult = $this->runAnsible($playbook, $inventoryFile, $extraVars);
                $output = $ansibleResult['output'];
                $exitCode = $ansibleResult['exit_code'];
                $isFailed = ($exitCode !== 0) || (strpos($output, 'failed=1') !== false) || (strpos($output, 'unreachable=1') !== false) || (strpos($output, 'ERROR:') !== false);

                if ($isFailed) {
                    $results[] = ['ip' => $ip, 'hostname' => $hostname, 'status' => 'failed', 'ansible_output' => $output];
                    $failedCount++;
                } else {
                    $results[] = ['ip' => $ip, 'hostname' => $hostname, 'status' => 'success', 'ansible_output' => $output];
                    $successCount++;
                }

                $this->logTemplatePush($request, $device, $ip, count($commands), $isFailed);
            } catch (\Exception $e) {
                $results[] = ['ip' => $ip, 'hostname' => $hostname, 'status' => 'failed', 'error' => $e->getMessage()];
                $failedCount++;

                $this->logTemplatePush($request, $device, $ip, count($commands), true, $e->getMessage());
            }
        }

        return response()->json([
            'success' => ($failedCount === 0),
            'message' => ($failedCount === 0) ? "Successfully processed {$successCount} device(s)" : "Processed with {$failedCount} failure(s). Success: {$successCount}, Failed: {$failedCount}",
            'results' => $results,
            'summary' => ['total' => count($validIPs), 'success' => $successCount, 'failed' => $failedCount]
        ]);
    }
}
