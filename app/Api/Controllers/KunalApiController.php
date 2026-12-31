<?php

namespace App\Api\Controllers;

use Illuminate\Http\Request;
use App\Models\Device;


class KunalApiController
{
    private string $venv;
    private string $pluginPath;
    private string $tftpPath;

    public function __construct()
    {
        $this->venv = base_path('librenms-ansible-inventory-plugin/bin/activate');
        $this->pluginPath = \App\Services\TelequillDefaults::ansiblePath();
        $this->tftpPath = '/tftpboot';
    }

    public function __call($method_name, $arguments)
    {
        require base_path('/includes/init.php');
        require_once base_path('includes/html/api_functions.inc.php');
        return app()->call($method_name, $arguments);
    }

    public function testFunction()
    {
        return "Test function called.";
    }

    #------------------------------------------------------------
    #               REUSABLE ANSIBLE EXECUTION WRAPPER
    #------------------------------------------------------------
    private function runAnsible(string $playbook, string $hosts, array $extraVars = []): string
    {
        $extraVarsString = "";

        if (!empty($extraVars)) {
            foreach ($extraVars as $key => $value) {
                $extraVarsString .= " --extra-vars \"{$key}={$value}\"";
            }
        }

        $cmd = "source {$this->venv} && ansible-playbook -i {$hosts} {$playbook}{$extraVarsString} 2>&1";
        return shell_exec($cmd);
    }

    private function runAnsibleJson(string $playbook, string $hosts, array $extraVars = []): string
    {
        $extraVarsString = "";

        if (!empty($extraVars)) {
            foreach ($extraVars as $key => $value) {
                if (is_array($value)) {
                    $value = json_encode($value);
                }
                $extraVarsString .= " --extra-vars '{$key}={$value}'";
            }
        }

        $cmd = "source {$this->venv} && ansible-playbook -i {$hosts} {$playbook}{$extraVarsString} 2>&1";
        return shell_exec($cmd);
    }

    private function runAnsiblejs(string $playbook, string $hosts, array $extraVars = []): string
    {
        $extraVarsString = "";

        if (!empty($extraVars)) {
            // ✅ Convert to JSON (BEST PRACTICE)
            $json = json_encode($extraVars);
            $extraVarsString = " --extra-vars '" . $json . "'";
        }

        $cmd = "source {$this->venv} && ansible-playbook -i {$hosts} {$playbook}{$extraVarsString} 2>&1";

        return shell_exec($cmd);
    }

    /**
     * PHP's ext-yaml (libyaml) resolves a bare comma-grouped digit scalar
     * like `12,23,111` as an integer (stripping the commas to `1223111`)
     * instead of the string YAML's own spec implies - this corrupts VLAN
     * range values such as "switchport trunk vlan-allowed 12,23,111".
     * Symfony's YAML component isn't installed to fall back on, so quote
     * any such bare value before handing the file to yaml_parse().
     */
    private function parseYamlSafely(string $path): ?array
    {
        if (!file_exists($path)) {
            return null;
        }

        $content = file_get_contents($path);
        $content = preg_replace('/^(\s*(?:-\s*)?[A-Za-z_][A-Za-z0-9_]*:\s*)([0-9]+(?:,[0-9]+)+)\s*$/m', '$1"$2"', $content);

        $data = yaml_parse($content);

        return is_array($data) ? $data : null;
    }

    #------------------------------------------------------------
    #                       SYSTEM INFO
    #------------------------------------------------------------
    public function systeminfo($hostname)
{
    
    $playbook = "{$this->pluginPath}/playbooks/device/devicedetails.yml";
    $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

    $yamlFile = "{$this->pluginPath}/output/{$hostname}_devicedetails.yml";

    // Remove the previous answer first: Ansible does not rewrite a file whose content is
    // unchanged (e.g. the same error twice), so an old file could not be told apart from a
    // fresh one. Whatever exists after the run is this run's answer.
    if (file_exists($yamlFile)) {
        @unlink($yamlFile);
    }

    // Run Ansible
    $ansibleOutput = $this->runAnsible($playbook, $hosts);

    clearstatcache(true, $yamlFile);
    if (!file_exists($yamlFile)) {
        return $this->error(
            "Could not read system info from the switch (the playbook gave no answer)",
            $ansibleOutput
        );
    }

    // YAML extension check (Alpine issue safe)
    if (!function_exists('yaml_parse_file')) {
        return $this->error(
            "PHP YAML extension missing (php-yaml not installed)",
            null
        );
    }

    $data = yaml_parse_file($yamlFile);

    if (empty($data['show_version'])) {
        return $this->error(
            "show_version not found in YAML",
            json_encode($data)
        );
    }

    $raw = trim($data['show_version']);

    // When the switch can't be reached the playbook saves its error here
    // ("ERROR: timed out") instead of the "show version" output.
    if (str_starts_with($raw, 'ERROR')) {
        $reason = trim(substr($raw, strlen('ERROR')), ": \n");
        if (stripos($reason, 'authentication') !== false) {
            return $this->error(
                'SSH login to the switch failed (' . $reason . '). Check SSH User / SSH Password on the device Edit page.',
                $ansibleOutput
            );
        }

        return $this->error('The switch did not answer: ' . $reason, $ansibleOutput);
    }

    // ---------- Extract system info ----------
    $info = [
    "device_type" => $this->extract(
        $raw,
        '([A-Za-z0-9\/\-\.]+)\s+Software, Version' // model names contain "-" (AS200/12/XTS-2AC)
    ),

    "bios_version" => $this->extract(
        $raw,
        'Bootstrap, Version ([0-9\.]+)'
    ),

    "firmware" => $this->extract(
        $raw,
        'Software, Version ([^,]+), RELEASE'
    ),

    "serial" => $this->extract(
        $raw,
        'Serial num:\s*([^,\r\n]+)' // stop at a comma or the end of the line
    ),

    "mac" => $this->extract(
        $raw,
        'Base ethernet MAC Address:\s*([0-9a-fA-F:]+)'
    ),

    
    "current_time" => $this->extract(
    $raw,
        'The current time:\s*([0-9\-: ]+)'
    ),


    "uptime" => $this->extract(
        $raw,
        'uptime is ([^,]+)'
    ),

    "model" => $this->extract(
        $raw,
        'ABTPL\s+([A-Z0-9\/\-]+)'
    ),
];


    return $this->success([
        "ip"   => $data['ip'] ?? $hostname,
        "data" => $info,
        "raw"  => $raw
    ]);
}


    public function interfacereset(Request $request, $hostname)
    {
        $new = $request->validate([
            'interface' => 'required|string'
        ])['interface'];

        $playbook = "{$this->pluginPath}/playbooks/interface/interfacereset.yml";
        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $output = $this->runAnsible($playbook, $hosts, [
            "interface" => $new
        ]);

        return $this->success([
            "message" => "Interface reset successfully",
            "raw"     => $output
        ]);
    }   

    #------------------------------------------------------------
    #                       CHANGE PORT STATUS
    #------------------------------------------------------------

    public function cngportstatus(Request $request, $hostname)
{
    
    $validated = $request->validate([
        'interface'  => 'required|string',
        'status' => 'required|string'
    ]);

    $playbook = "{$this->pluginPath}/playbooks/interface/cngportstatus.yml";
    $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

    $output = $this->runAnsible($playbook, $hosts, [
        "interface"  => $validated['interface'],
        "status" => $validated['status']
    ]);

    return $this->success([
        "message" => "Port status changed successfully",
        "raw"     => $output
    ]);
}

    #------------------------------------------------------------
    #                       GET HOSTNAME
    #------------------------------------------------------------


public function gethostname($hostname)
{
    $playbook = $this->devicePlaybook('hostname/gethostname.yml', $hostname);
    $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

    // Run ansible
    $output = $this->runAnsible($playbook, $hosts);

    // Expected output file
    $yamlFile = "{$this->pluginPath}/output/{$hostname}_gethostname.yml";
    
    if (!file_exists($yamlFile)) {
        return $this->error("Hostname output file not found", $output);
    }
    
    

    $data = yaml_parse_file($yamlFile);

    if (empty($data['hostname'])) {
        return $this->error("Hostname not found in YAML", $data);
    }

    return $this->success([
        "ip"       => $data['ip'] ?? $hostname,
        "hostname" => $data['hostname'],
        "raw"      => $data
    ]);
}

    #------------------------------------------------------------
    #                       GET MTU
    #------------------------------------------------------------
public function getmtu($hostname)
{
    $playbook = "{$this->pluginPath}/playbooks/mtu/getmtu.yml";
    $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
    // Run ansible
    $output = $this->runAnsible($playbook, $hosts);

    // Expected output file
    $yamlFile = "{$this->pluginPath}/output/{$hostname}_getmtu.yml";

    if (!file_exists($yamlFile)) {
        return $this->error("MTU output file not found", $output);
    }

    $data = yaml_parse_file($yamlFile);

    if (empty($data['mtu'])) {
        return $this->error("MTU not found in YAML", $data);
    }

    return $this->success([
        "ip"   => $data['ip'] ?? $hostname,
        "mtu"  => $data['mtu'],
        "raw"  => $data
    ]);
}

    #------------------------------------------------------------
    #                       DEVICE REBOOT
    #------------------------------------------------------------

    public function devicereboot(Request $request, $hostname)
    {
        $playbook = "{$this->pluginPath}/playbooks/device/rebootdevice.yml";
        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $output = $this->runAnsible($playbook, $hosts);

        return $this->success([
            "message" => "Device reboot initiated successfully",
            "raw"     => $output
        ]);
    }

    #------------------------------------------------------------
    #                     CHANGE HOSTNAME
    #------------------------------------------------------------
    public function changehostname(Request $request, $hostname)
    {
        $new = $request->validate([
            'hostname' => 'required|string'
        ])['hostname'];

        // the switch's own rule: one word (it ends its prompt), printable, no '#' or '>'
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9_.\-]{0,62}$/', $new)) {
            return $this->error("Hostname must be 1-63 letters, digits, '-', '_' or '.', starting with a letter or digit.");
        }

        $device = \App\Models\Device::where('hostname', $hostname)->first();
        if (! $device) {
            return $this->error("Device {$hostname} not found");
        }

        // Telequill change guard: snapshot, change, check the prompt shows the new name, then save; else undo
        $oldName = null;
        $result = \App\Services\TelequillChangeGuard::apply(
            $device,
            "the hostname to {$new}",
            function (string $before, \App\Services\TelequillSwitchCli $cli) use ($new, &$oldName): array {
                $oldName = $cli->name();

                return ["hostname {$new}"];
            },
            fn (\App\Services\TelequillSwitchCli $cli): ?string => $cli->name() === $new ? null : "the switch still calls itself '{$cli->name()}'",
            function (string $before) use (&$oldName): array {
                // a switch on its default name has no hostname line: "no hostname" brings the default back
                return preg_match('/^hostname (\S+)/m', $before, $m) ? ["hostname {$m[1]}"] : ['no hostname'];
            },
        );

        if (! $result['ok']) {
            return response()->json([
                'status'  => 'error',
                'outcome' => $result['outcome'],
                'message' => $result['message'],
                'raw'     => $result['details'],
            ]);
        }

        return $this->success([
            "outcome" => $result['outcome'],
            "message" => $result['message'],
            "raw"     => $result['details'],
        ]);
    }

    #------------------------------------------------------------
    #                     vlan configure
    #------------------------------------------------------------
    public function vlanconfigure(Request $request, $hostname)
    {
        $data = $request->validate([
            'vlan_id' => 'required|integer',
            'interface' => 'required|string',
        ]);

        $playbook = "{$this->pluginPath}/playbooks/vlan/vlanconfigure.yml";
        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $output = $this->runAnsible($playbook, $hosts, [
            "vlan_id"   => $data['vlan_id'],
            "interface" => $data['interface'],
        ]);

        // Telequill: the playbook exits non-zero when the switch refuses a command or the save fails
        if ($this->ansiblePlaybookFailed((string) $output)) {
            return $this->error(\App\Services\TelequillAnsibleOutput::reason((string) $output) ?: "The switch did not accept the change", $output);
        }

        return $this->success([
            "message" => "VLAN configured successfully",
            "raw"     => $output
        ]);
    }

    #------------------------------------------------------------
    #                     vlan configure trunk
    #------------------------------------------------------------

    public function vlanconfiguretrunk(Request $request, $hostname)
    {
        $data = $request->validate([
            'vlan_ids' => 'required|string',
            'interface' => 'required|string',
        ]);

        $playbook = "{$this->pluginPath}/playbooks/vlan/vlanconfiguretrunk.yml";
        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $output = $this->runAnsible($playbook, $hosts, [
            "vlan_ids"  => $data['vlan_ids'],
            "interface" => $data['interface'],
        ]);

        // Telequill: the playbook exits non-zero when the switch refuses a command or the save fails
        if ($this->ansiblePlaybookFailed((string) $output)) {
            return $this->error(\App\Services\TelequillAnsibleOutput::reason((string) $output) ?: "The switch did not accept the change", $output);
        }

        return $this->success([
            "message" => "Trunk VLANs configured successfully",
            "raw"     => $output
        ]);
    }

    #------------------------------------------------------------
    #                     NTP
    #------------------------------------------------------------
    public function ntp(Request $request, $hostname)
    {

    $playbook = "{$this->pluginPath}/playbooks/ntp/ntp.yml";
    $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";

    $output = $this->runAnsible($playbook, $hosts);

    $yamlFile = "{$this->pluginPath}/output/{$hostname}_ntp.yml";
    if (!file_exists($yamlFile)) {
        return $this->error("NTP output file not found", $output);
    }
    $data = yaml_parse_file($yamlFile);
    if (empty($data['ntp'])) {
        return $this->error("NTP data not found in YAML", $data);
    }

    return $this->success([
        "ip"   => $data['ip'] ?? $hostname,
        "ntp" => $data['ntp'],
        "raw"  => $data
    ]);
    }


    #------------------------------------------------------------
    #                       NETWORK INTERFACE CONFIG (QinQ)
    #------------------------------------------------------------

    public function network_interface_config(Request $request, $hostname)
    {
        $data = $request->validate([
            'interfaces' => 'required|array|min:1',
        ]);

        $interfaces = $data['interfaces'];

        $configJson = json_encode([
            'hostname' => $hostname,
            'interfaces' => $interfaces
        ], JSON_UNESCAPED_SLASHES);

        $playbook = "{$this->pluginPath}/playbooks/interface/network_interface_config.yml";
        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";

        // Telequill: quote the JSON for the shell (a description with ' broke the command)
        $cmd = "source {$this->venv} && ansible-playbook -i {$hosts} {$playbook} --extra-vars " . escapeshellarg("config_json={$configJson}") . " 2>&1";
        $output = shell_exec($cmd);

        if ($this->ansiblePlaybookFailed((string) $output)) {
            return $this->error(\App\Services\TelequillAnsibleOutput::reason((string) $output) ?: "The switch did not accept the interface configuration", $output);
        }

        return $this->success([
            "message" => "Network interface(s) configured successfully",
            "configured" => count($interfaces),
            "raw" => $output
        ]);
    }

    #------------------------------------------------------------
    #                     NETWORK CMD CONFIG
    #------------------------------------------------------------
    public function network_cmd_config(Request $request, $hostname)
    {
        
        $data = $request->validate([
            'config' => 'required|min:1',
        ]);

        $config = $data['config'];
        //$cliCommandsJson = json_encode($config);
        // Convert string to array line by line
        $commands = preg_split('/\r\n|\r|\n/', $config);

        // Trim each line and remove empty ones
        $commands = array_values(array_filter(array_map('trim', $commands)));

        
        
        // print_r($commands); // Debug commands
        // die;
        
        $playbook = "{$this->pluginPath}/playbooks/push/network_cmd_config.yml";
        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";


        // $cmd = "source {$this->venv} && ansible-playbook -i {$hosts} {$playbook}  --extra-vars 'cli_commands={$cliCommandsJson}' 2>&1";
        // $output = shell_exec($cmd);

        $output = $this->runAnsibleJson($playbook, $hosts, [
            "cli_commands" => $commands
        ]);

        return $this->success([
            "message" => "Network config executed successfully",
            "raw"     => $output
        ]);
    }

    #------------------------------------------------------------
    #                     NETWORK INTERFACE SHOW
    #------------------------------------------------------------
    public function network_interface_show(Request $request, $hostname)
    {
        $new = $request->validate([
            'interface' => 'required'
        ])['interface'];

        $playbook = "{$this->pluginPath}/playbooks/interface/network_interface_show.yml";
        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";

        
        $output = $this->runAnsiblejs($playbook, $hosts, [
            "interface" => $new
        ]);

       

        $yamlFile = "{$this->pluginPath}/output/{$hostname}_network_interface_show.yml";

        if (!file_exists($yamlFile)) {
            return $this->error("Interface show output file not found", $output);
        }

        $data = yaml_parse_file($yamlFile);

        // ✅ FIX: Check correct key
        if (empty($data['config'])) {
            return $this->error("Interface config not found in YAML", $data);
        }

        return $this->success([
            "ip" => $data['ip'] ?? $hostname,
            "interface" => $data['interface'] ?? null,
            "config" => explode("\n", $data['config']), // 👈 split lines
        ]);
    }

    #------------------------------------------------------------
    #                     CHANGE MTU
    #------------------------------------------------------------
    public function changemtu(Request $request, $hostname)
    {
        $new = $request->validate([
            'mtu' => 'required|integer|min:1518|max:9216'
        ])['mtu'];
        $playbook = "{$this->pluginPath}/playbooks/mtu/changemtu.yml";
        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $output = $this->runAnsible($playbook, $hosts, [
            "new_mtu" => $new
        ]);
        // Telequill: the playbook exits non-zero when the switch refuses a command or the save fails
        if ($this->ansiblePlaybookFailed((string) $output)) {
            return $this->error(\App\Services\TelequillAnsibleOutput::reason((string) $output) ?: "The switch did not accept the change", $output);
        }

        return $this->success([
            "message" => "MTU changed successfully",
            "raw"     => $output
        ]);
    }

    

    #------------------------------------------------------------
    #                       GET LLDP
    #------------------------------------------------------------
    public function getlldp($hostname)
{
    $playbook = "{$this->pluginPath}/playbooks/lldp/getlldp.yml";
    $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
    $yamlFile = "{$this->pluginPath}/output/{$hostname}_getlldp.yml";

    // If we already have a result from a previous run, serve it immediately
    // and kick off a fresh SSH fetch in the background for next time -
    // avoids making every page load wait on a live SSH round-trip.
    if (file_exists($yamlFile)) {
        $cached = yaml_parse_file($yamlFile);

        if (!empty($cached['lldp'])) {
            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "ip"     => $cached['ip'] ?? $hostname,
                "lldp"   => $cached['lldp'],
                "raw"    => $cached,
                "cached" => true,
            ]);
        }
    }

    // No usable cached result yet (first load) - fetch synchronously.
    $output = $this->runAnsible($playbook, $hosts);

    if (!file_exists($yamlFile)) {
        return $this->error("LLDP output file not found", $output);
    }
    $data = yaml_parse_file($yamlFile);
    if (empty($data['lldp'])) {
        return $this->error("LLDP data not found in YAML", $data);
    }
    return $this->success([
        "ip"     => $data['ip'] ?? $hostname,
        "lldp"   => $data['lldp'],
        "raw"    => $data,
        "cached" => false,
    ]);
}

    #------------------------------------------------------------
    #                   GET LLDP INTERFACE
    #------------------------------------------------------------
    // getlldpinterface.yml requires an explicit comma-separated `interface`
    // list (it doesn't auto-discover like the PDP/VLAN interface playbooks
    // do) - source that list from LibreNMS's own port table rather than
    // hardcoding or requiring the frontend to supply it.
    public function getlldpinterface($hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $interfaces = $this->getEligibleLldpPorts($hostname);
        if (empty($interfaces)) {
            return $this->error("No eligible LLDP interfaces (GigaEthernet0/1-10) found for this device in LibreNMS", null);
        }

        $playbook = "{$this->pluginPath}/playbooks/lldp/getlldpinterface.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_lldp_interface_configuration.yml";
        $extraVars = ['interface' => implode(',', $interfaces)];

        // If we already have a result from a previous run, serve it immediately
        // and kick off a fresh SSH fetch in the background for next time -
        // avoids making every page load wait on a live SSH round-trip.
        if (file_exists($yamlFile)) {
            $cached = yaml_parse_file($yamlFile);

            $this->runAnsibleAsync($playbook, $hosts, $extraVars);

            return $this->success([
                "ip"              => $cached['ip'] ?? $hostname,
                "lldp_interfaces" => is_array($cached['lldp_interfaces'] ?? null) ? $cached['lldp_interfaces'] : [],
                "cached"          => true,
            ]);
        }

        // No usable cached result yet (first load) - fetch synchronously.
        $output = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        if (!file_exists($yamlFile)) {
            return $this->error("LLDP Interface output file not found", $output);
        }

        $data = yaml_parse_file($yamlFile);

        return $this->success([
            "ip"              => $data['ip'] ?? $hostname,
            "lldp_interfaces" => is_array($data['lldp_interfaces'] ?? null) ? $data['lldp_interfaces'] : [],
            "cached"          => false,
        ]);
    }

    /**
     * All of this device's GigaEthernet0/1-10 port names, straight from
     * LibreNMS's own `ports` table - setlldpinterfaceconfiguration.yml only
     * accepts interfaces in that exact range, so both GET and SET are
     * scoped to the same eligible list.
     */
    private function getEligibleLldpPorts(string $hostname): array
    {
        $device = Device::where('hostname', $hostname)->first();
        if (!$device) {
            return [];
        }

        return $device->ports()
            ->pluck('ifName')
            ->filter(fn ($name) => is_string($name) && preg_match('/^GigaEthernet0\/([1-9]|10)$/i', $name))
            ->values()
            ->all();
    }

    #------------------------------------------------------------
    #                   SET LLDP INTERFACE
    #------------------------------------------------------------
    public function setlldpinterface(Request $request, $hostname)
    {
        $data = $request->validate([
            'interface'    => ['required', 'string', 'regex:/^GigaEthernet0\/([1-9]|10)$/i'],
            'admin_status' => 'required|string|in:enable,disable',
            'tlv'          => 'required|string|in:enable,disable',
        ]);

        $playbook = "{$this->pluginPath}/playbooks/lldp/setlldpinterfaceconfiguration.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $output = $this->runAnsiblejs($playbook, $hosts, [
            'interface'    => $data['interface'],
            'admin_status' => strtolower($data['admin_status']),
            'tlv'          => strtolower($data['tlv']),
        ]);

        if (stripos($output, 'FAILED!') !== false) {
            return $this->error("LLDP interface configuration failed", $output);
        }

        // Refresh the full interface list synchronously so the frontend's
        // reload afterward reflects the change - getlldpinterface.yml needs
        // the complete interface list (it doesn't auto-discover), so pull
        // it from LibreNMS the same way the initial GET does.
        $interfaces = $this->getEligibleLldpPorts($hostname);
        if (!empty($interfaces)) {
            $this->runAnsiblejs(
                "{$this->pluginPath}/playbooks/lldp/getlldpinterface.yml",
                $hosts,
                ['interface' => implode(',', $interfaces)]
            );
        }

        return $this->success([
            "message" => "LLDP interface configuration updated for {$data['interface']}",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #                     CHANGE LLDP
    #------------------------------------------------------------
    public function changelldp(Request $request, $hostname)
    {
        $data = $request->validate([
            'protocol_state' => 'required|string|in:open,close',
            'holdtime' => 'nullable|integer|max:65535',
            'timer' => 'nullable|integer|min:5|max:65534',
            'reinit' => 'nullable|integer|min:2|max:5',
        ]);
        $playbook = "{$this->pluginPath}/playbooks/lldp/changelldp.yml";
        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $output = $this->runAnsible($playbook, $hosts, [
            "protocol_state" => $data['protocol_state'],
            "holdtime" => $data['holdtime'] ?? '',
            "timer" => $data['timer'] ?? '',
            "reinit" => $data['reinit'] ?? '',
        ]);

        // Refresh both getlldp caches synchronously - the global protocol
        // state also drives the interface table's enable/disable toggles,
        // so both need to be fresh before the frontend reloads them.
        // getlldpinterface.yml requires an explicit interface list (it
        // doesn't auto-discover), sourced from LibreNMS's own port table.
        $this->runAnsible("{$this->pluginPath}/playbooks/lldp/getlldp.yml", $hosts);
        $lldpInterfaces = $this->getEligibleLldpPorts($hostname);
        if (!empty($lldpInterfaces)) {
            $this->runAnsiblejs(
                "{$this->pluginPath}/playbooks/lldp/getlldpinterface.yml",
                $hosts,
                ['interface' => implode(',', $lldpInterfaces)]
            );
        }

        return $this->success([
            "message" => "LLDP configuration changed successfully",
            "raw"     => $output
        ]);
    }

    #------------------------------------------------------------
    #                    PORT CONFIGURATION (GET)
    #------------------------------------------------------------
    public function getportconfiguration($hostname)
    {
        $playbook = $this->devicePlaybook('port_configuration/getportconfigurationinterfacedata.yml', $hostname);
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_port_configuration.yml";

        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        // If we already have a result from a previous run, serve it immediately
        // and kick off a fresh SSH fetch in the background for next time -
        // avoids making every page load wait on a live SSH round-trip.
        if (file_exists($yamlFile)) {
            $cached = yaml_parse_file($yamlFile);
            $interfaces = $this->formatPortConfigInterfaces($cached);

            if (!empty($interfaces)) {
                $this->runAnsibleAsync($playbook, $hosts);

                return $this->success([
                    "ip"         => $cached['IP'] ?? $cached['device_ip'] ?? $hostname,
                    "interfaces" => $interfaces,
                    "cached"     => true,
                    "playbook"   => $this->playbookName($playbook),
                ]);
            }
        }

        // No usable cached result yet (first load) - fetch synchronously.
        $output = $this->runAnsible($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("Port Configuration output file not found", $output);
        }

        $data = yaml_parse_file($yamlFile);
        $interfaces = $this->formatPortConfigInterfaces($data);

        if (empty($interfaces)) {
            return $this->error("Port Configuration data invalid", $data);
        }

        return $this->success([
            "ip"         => $data['IP'] ?? $data['device_ip'] ?? $hostname,
            "interfaces" => $interfaces,
            "cached"     => false,
            "playbook"   => $this->playbookName($playbook),
        ]);
    }

    /**
     * Normalize the raw {IP, "GigaEthernet0/1": {...}, ...} YAML shape into a
     * flat list of interface rows for the DataTable, and tag each row with
     * its interface type so the frontend knows which fields are editable
     * (see setportconfigurationinterfacedata.yml's GigaEthernet/TGigaEthernet
     * field rules).
     */
    private function formatPortConfigInterfaces(?array $data): array
    {
        if (!is_array($data)) {
            return [];
        }

        // List shape (e.g. switchv1alphabridge/100g playbook):
        //   interfaces: [ {port: tg0/0/1, port_desc, enable, auto_nego, fiber_auto, speed: 10000Mb, duplex, flow_control} ]
        if (isset($data['interfaces']) && is_array($data['interfaces'])) {
            return $this->formatPortAttributeList($data['interfaces']);
        }

        $interfaces = [];
        foreach ($data as $key => $value) {
            if ($key === 'IP' || !is_array($value)) {
                continue;
            }

            if (stripos($key, 'tgigaethernet') === 0) {
                $type = 'TGigaEthernet';
            } elseif (stripos($key, 'gigaethernet') === 0) {
                $type = 'GigaEthernet';
            } else {
                $type = 'Other';
            }

            $interfaces[] = [
                'interface'    => $key,
                'type'         => $type,
                'status'       => $this->normalizePortConfigWord($value['status'] ?? null),
                'speed'        => $this->normalizePortConfigSpeed($value['speed'] ?? null),
                'duplex'       => $this->normalizePortConfigWord($value['duplex'] ?? null),
                'flow_control' => $this->normalizePortConfigWord($value['flow_control'] ?? null),
                'medium'       => $this->normalizePortConfigWord($value['medium'] ?? null),
                'fiber_auto'   => $this->normalizePortConfigWord($value['fiber_auto'] ?? null),
            ];
        }

        return $interfaces;
    }

    /**
     * Rows of the list-shaped output. "format" => "attribute" tells the page
     * which fields/editor to show; type is the port's speed class from its
     * name prefix (tg = 10G, wg = 25G, cg = 100G).
     */
    private function formatPortAttributeList(array $list): array
    {
        $classes = ['tg' => '10G', 'wg' => '25G', 'cg' => '100G'];
        $rows    = [];

        foreach ($list as $p) {
            if (!is_array($p) || empty($p['port'])) {
                continue;
            }

            $port   = (string) $p['port'];
            $prefix = strtolower(preg_replace('/\d.*$/', '', $port));
            $speed  = $p['speed'] ?? null;
            if (is_string($speed) && preg_match('/^(\d+)\s*mb?$/i', $speed, $m)) {
                $speed = $m[1];                 // "10000Mb" -> "10000", the value the SET playbook takes
            }

            $rows[] = [
                'format'       => 'attribute',
                'interface'    => $port,
                'type'         => $classes[$prefix] ?? 'Other',
                'description'  => ($p['port_desc'] ?? '') !== '' ? (string) $p['port_desc'] : null,
                'status'       => $this->normalizePortConfigWord($p['enable'] ?? null),
                'speed'        => $speed !== null && $speed !== 'unknown' ? (string) $speed : null,
                'duplex'       => $this->normalizePortConfigWord($p['duplex'] ?? null),
                'flow_control' => $this->normalizePortConfigWord($p['flow_control'] ?? null),
                'fiber_auto'   => $this->normalizePortConfigWord($p['fiber_auto'] ?? null),
                'auto_nego'    => $this->normalizePortConfigWord($p['auto_nego'] ?? null),
            ];
        }

        return $rows;
    }

    /**
     * The GET script's output casing (Enable/Disable, Auto/Full/Half,
     * On/Off, Copper/Fiber) doesn't match the lowercase values the SET
     * playbook validates against and the Edit modal's <option> values use
     * (enable/disable, auto/full/half, on/off, copper/fiber) - lowercase
     * here so the two stay compatible regardless of how the GET script
     * capitalizes its output.
     */
    private function normalizePortConfigWord($value)
    {
        return is_string($value) ? strtolower($value) : $value;
    }

    /**
     * Same casing fix as normalizePortConfigWord(), but speed values like
     * "10M"/"100M"/"1000M"/"10G" must keep their uppercase M/G suffix -
     * only the literal word "Auto" needs lowercasing here.
     */
    private function normalizePortConfigSpeed($value)
    {
        if (!is_string($value)) {
            return $value;
        }

        return strtolower($value) === 'auto' ? 'auto' : $value;
    }

    /**
     * setportconfigurationinterfacedata.yml can fail in two different
     * shapes: an ansible-level `assert` task (e.g. fiber_auto on
     * GigaEthernet) whose real message lives in a pretty-printed
     * `FAILED! => { "msg": "..." }` block, or a script-level exception
     * (e.g. invalid speed/flow_control for the interface type) whose real
     * message is nested one level deeper inside that block's `"stdout"`
     * field as the script's own printed JSON `"error"` key. Both are
     * embedded in ansible's free-form console log, not valid JSON on
     * their own - find the `FAILED! => {...}` object by trimming from the
     * end until a balanced `}` parses, then dig out whichever message is
     * present, so the caller gets the actual reason instead of a generic
     * "SET failed".
     */
    private function extractPortConfigFailureReason(string $output): ?string
    {
        if (!preg_match('/FAILED!\s*=>\s*(\{.*)/s', $output, $m)) {
            return null;
        }

        $candidate = $m[1];

        for ($len = strlen($candidate); $len > 0; $len--) {
            if ($candidate[$len - 1] !== '}') {
                continue;
            }

            $decoded = json_decode(substr($candidate, 0, $len), true);

            if (!is_array($decoded)) {
                continue;
            }

            if (isset($decoded['stdout'])) {
                $inner = json_decode($decoded['stdout'], true);
                if (is_array($inner) && !empty($inner['error'])) {
                    return $inner['error'];
                }
                if (is_array($inner) && !empty($inner['errors']) && is_array($inner['errors'])) {
                    return (string) end($inner['errors']);
                }
            }

            if (!empty($decoded['msg'])) {
                return trim($decoded['msg']);
            }

            break;
        }

        return null;
    }

    /**
     * `file_exists($yamlFile)` alone doesn't prove THIS invocation actually
     * wrote the file - it's just as true when nothing happened this time
     * and we're looking at a stale file left over from an earlier
     * successful run (e.g. after a transient SSH failure this time
     * around), which would make the caller trust old cached success data
     * as if it just happened. Surface a genuine ansible failure (a fatal
     * task error or an unreachable host) directly instead.
     *
     * Note: an earlier version of this also compared the file's mtime
     * before/after the run and rejected anything that hadn't changed - that
     * produced false positives, because ansible's `copy` module is
     * content-aware idempotent: if the new result is byte-identical to
     * what's already on disk (common for simple {"status":"success"}
     * outputs), it reports "ok" without touching mtime, even though the
     * underlying SSH operation genuinely ran and succeeded. Don't
     * reintroduce an mtime check without accounting for that.
     *
     * @return string|null  an error message if this run should NOT be trusted, or null if it's safe to read $yamlFile
     */
    private function verifyFreshPlaybookOutput(string $yamlFile, string $ansibleOutput): ?string
    {
        if (stripos($ansibleOutput, 'FAILED!') !== false || stripos($ansibleOutput, 'UNREACHABLE!') !== false) {
            return $this->extractPortConfigFailureReason($ansibleOutput) ?: 'Ansible playbook failed to run';
        }

        if (!file_exists($yamlFile)) {
            return 'Output file not found after running the playbook';
        }

        return null;
    }

    #------------------------------------------------------------
    #                    PORT CONFIGURATION (SET)
    #------------------------------------------------------------
    public function setportconfiguration(Request $request, $hostname)
    {
        $common   = "{$this->pluginPath}/playbooks/port_configuration/setportconfigurationinterfacedata.yml";
        $playbook = $this->devicePlaybook('port_configuration/setportconfigurationinterfacedata.yml', $hostname);

        // The interface and description end up in a shell command and on the
        // switch CLI - letters, digits and / only (description: a few more).
        $rules = [
            'interface'    => ['required', 'string', 'max:32', 'regex:/^[A-Za-z]+[0-9\/]+$/'],
            'status'       => 'nullable|in:enable,disable',
            'speed'        => 'nullable|in:10M,100M,1000M,10G,auto',
            'duplex'       => 'nullable|in:full,half,auto',
            'flow_control' => 'nullable|in:on,off,auto',
            'fiber_auto'   => 'nullable|in:on,off',
        ];

        // A family/speed variant playbook takes its own values and checks
        // them itself (see its "Validate ..." tasks); keep only the shape here.
        if ($playbook !== $common) {
            $rules = array_merge($rules, [
                'speed'        => 'nullable|string|regex:/^\d{2,6}$/',
                'duplex'       => 'nullable|in:full,half',
                'flow_control' => 'nullable|in:on,off',
                'fiber_auto'   => 'nullable|in:enable,disable',
                'auto_nego'    => 'nullable|in:enable,disable',
                'description'  => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9 _.,:\/-]+$/'],
            ]);
        }

        $data = $request->validate($rules);
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $extraVars = array_filter([
            'interface'    => $data['interface'],
            'status'       => $data['status'] ?? null,
            'speed'        => $data['speed'] ?? null,
            'duplex'       => $data['duplex'] ?? null,
            'flow_control' => $data['flow_control'] ?? null,
            'fiber_auto'   => $data['fiber_auto'] ?? null,
            'auto_nego'    => $data['auto_nego'] ?? null,
            'description'  => $data['description'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        $output = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        // Refresh the GET cache synchronously so the table the frontend
        // reloads right after this call already reflects the change,
        // instead of showing stale data until the next background refresh.
        $this->runAnsible(
            $this->devicePlaybook('port_configuration/getportconfigurationinterfacedata.yml', $hostname),
            $hosts
        );

        // This playbook validates field/interface-type combinations (e.g.
        // duplex on TGigaEthernet) and prints a clear "status": "failure"
        // JSON or an ansible task failure - surface the actual reason
        // instead of a generic "SET failed" message.
        if (stripos($output, 'FAILED!') !== false || stripos($output, '"status": "failure"') !== false) {
            $reason = $this->extractPortConfigFailureReason($output);
            return $this->error($reason ?: "Port Configuration SET failed", $output);
        }

        return $this->success([
            "message" => "Port configuration updated successfully",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #                    RATE LIMIT (GET)
    #------------------------------------------------------------
    /**
     * The port list is sourced straight from LibreNMS's own `ports` table
     * for this device (every GigaEthernet/TGigaEthernet port it knows
     * about, regardless of VLAN) rather than discovered via SSH - the
     * switch's rate-limit CLI only applies to those two interface types
     * (see rate_limit_details.yml's eligible_port_re), so that's also what
     * gets sent as the playbook's `interfaces=` input.
     */
    public function getratelimit($hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $ports = $this->getEligibleRateLimitPorts($hostname);
        if (empty($ports)) {
            return $this->error($this->rateLimitIs100g($hostname)
                ? "No tg/cg ports found for this device in Telequill"
                : "No GigaEthernet/TGigaEthernet ports found for this device in Telequill");
        }

        $playbook = $this->devicePlaybook('rate_limit/rate_limit_details.yml', $hostname);
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_rate_limit.yml";
        $extraVars = ['interfaces' => implode(',', $ports)];

        // If we already have a result from a previous run, serve it
        // immediately and kick off a fresh SSH fetch in the background for
        // next time - avoids making every page load wait on a live SSH
        // round-trip.
        if (file_exists($yamlFile)) {
            $cached = yaml_parse_file($yamlFile);
            $entries = $this->formatRateLimitEntries($cached);

            $this->runAnsibleAsync($playbook, $hosts, $extraVars);

            return $this->success([
                "ports"   => $ports,
                "entries" => $entries,
                "max_64kbps" => $this->rateLimitMax64kbps($hostname),
                "cached"  => true,
            ]);
        }

        // No usable cached result yet (first load) - fetch synchronously.
        $output = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        if (!file_exists($yamlFile)) {
            return $this->error("Rate Limit output file not found", $output);
        }

        $data = yaml_parse_file($yamlFile);
        $entries = $this->formatRateLimitEntries($data);

        return $this->success([
            "ports"   => $ports,
            "entries" => $entries,
            "max_64kbps" => $this->rateLimitMax64kbps($hostname),
            "cached"  => false,
        ]);
    }

    /**
     * All of this device's GigaEthernet/TGigaEthernet port names, straight
     * from LibreNMS's own `ports` table - no VLAN filtering, every port
     * LibreNMS knows about for this device regardless of which VLAN(s)
     * it's on.
     */
    private function getEligibleRateLimitPorts(string $hostname): array
    {
        $device = Device::where('hostname', $hostname)->first();
        if (!$device) {
            return [];
        }

        // 100G: tg0/0/1, cg0/0/1 (not the g0/0/0 management port)
        $pattern = $this->rateLimitIs100g($hostname)
            ? '#^(tg|cg)\d+/\d+/\d+$#i'
            : '/^(GigaEthernet|TGigaEthernet)/i';

        return $device->ports()
            ->pluck('ifName')
            ->filter(fn ($name) => is_string($name) && preg_match($pattern, $name))
            ->values()
            ->all();
    }

    /** 100G switches use rate_limit/switchv1alphabridge/100g (tg/cg ports, 64kbps up to 156250). */
    private function rateLimitIs100g(string $hostname): bool
    {
        return basename(dirname($this->devicePlaybook('rate_limit/set_rate_limit.yml', $hostname))) === '100g';
    }

    /** Highest 64kbps value the switch accepts: 15625 on 10G, 156250 on 100G. */
    private function rateLimitMax64kbps(string $hostname): int
    {
        return $this->rateLimitIs100g($hostname) ? 156250 : 15625;
    }

    /**
     * Normalize rate_limit_details.yml's `rate_limit_entries` list (each a
     * {Port, Receive Status, Receive Speed Unit, Receive Speed, Send
     * Status, Send Speed Unit, Send Speed} dict) into a Port-name-keyed map
     * with snake_case keys, for easy lookup per row on the frontend.
     */
    private function formatRateLimitEntries(?array $data): array
    {
        if (!is_array($data) || empty($data['rate_limit_entries']) || !is_array($data['rate_limit_entries'])) {
            return [];
        }

        $entries = [];
        foreach ($data['rate_limit_entries'] as $row) {
            if (!is_array($row) || empty($row['Port'])) {
                continue;
            }

            $entries[$row['Port']] = [
                'receive_status'     => $row['Receive Status'] ?? 'Disable',
                'receive_speed_unit' => $row['Receive Speed Unit'] ?? null,
                'receive_speed'      => $row['Receive Speed'] ?? null,
                'send_status'        => $row['Send Status'] ?? 'Disable',
                'send_speed_unit'    => $row['Send Speed Unit'] ?? null,
                'send_speed'         => $row['Send Speed'] ?? null,
            ];
        }

        return $entries;
    }

    #------------------------------------------------------------
    #                    RATE LIMIT (SET)
    #------------------------------------------------------------
    public function setratelimit(Request $request, $hostname)
    {
        $data = $request->validate([
            'interface'          => 'required|string',
            'receive_status'     => 'nullable|in:Enable,Disable',
            'receive_speed_unit' => 'nullable|in:64kbps,Percent',
            'receive_speed'      => 'nullable|integer|min:1|max:' . $this->rateLimitMax64kbps($hostname),
            'send_status'        => 'nullable|in:Enable,Disable',
            'send_speed_unit'    => 'nullable|in:64kbps,Percent',
            'send_speed'         => 'nullable|integer|min:1|max:' . $this->rateLimitMax64kbps($hostname),
        ]);

        if (empty($data['receive_status']) && empty($data['send_status'])) {
            return $this->error('Provide at least one of Receive Status or Send Status');
        }

        foreach (['receive' => 'Receive', 'send' => 'Send'] as $prefix => $label) {
            $status = $data["{$prefix}_status"] ?? null;
            if ($status !== 'Enable') {
                continue;
            }

            $unit = $data["{$prefix}_speed_unit"] ?? null;
            $speed = $data["{$prefix}_speed"] ?? null;

            if (empty($unit) || !isset($speed)) {
                return $this->error("{$label} Speed Unit and {$label} Speed are required when {$label} Status is Enable");
            }

            if ($unit === 'Percent' && $speed > 100) {
                return $this->error("{$label} Speed must be between 1 and 100 when {$label} Speed Unit is Percent");
            }
        }

        $playbook = $this->devicePlaybook('rate_limit/set_rate_limit.yml', $hostname);
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $extraVars = array_filter([
            'interface'          => $data['interface'],
            'receive_status'     => $data['receive_status'] ?? null,
            'receive_speed_unit' => $data['receive_speed_unit'] ?? null,
            'receive_speed'      => $data['receive_speed'] ?? null,
            'send_status'        => $data['send_status'] ?? null,
            'send_speed_unit'    => $data['send_speed_unit'] ?? null,
            'send_speed'         => $data['send_speed'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        $output = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        // Refresh the GET cache synchronously so the table the frontend
        // reloads right after this call already reflects the change,
        // instead of showing stale data until the next background refresh.
        $ports = $this->getEligibleRateLimitPorts($hostname);
        if (!empty($ports)) {
            $this->runAnsiblejs(
                $this->devicePlaybook('rate_limit/rate_limit_details.yml', $hostname),
                $hosts,
                ['interfaces' => implode(',', $ports)]
            );
        }

        if (stripos($output, 'FAILED!') !== false || stripos($output, '"status": "failed"') !== false) {
            $reason = $this->extractPortConfigFailureReason($output);
            return $this->error($reason ?: "Rate Limit SET failed", $output);
        }

        return $this->success([
            "message" => "Rate limit configuration updated for {$data['interface']}",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #                    PORT MIRROR (SHOW)
    #------------------------------------------------------------
    /**
     * Mirror session 1, read from `show running-config` by
     * getportmirror.yml. Ports come from LibreNMS's own `ports` table, same
     * as Rate Limit, in the short form the switch uses (g0/1, tg0/1).
     */
    public function getportmirror($hostname)
    {
        $playbook    = $this->devicePlaybook('portmirror/getportmirror.yml', $hostname);
        $sessionMode = $this->portMirrorUsesSessions($playbook);

        if ($sessionMode) {
            $ports = $this->getSessionPortMirrorPorts($hostname);
            if (empty($ports)) {
                return $this->error("No tg/wg/cg ports found for this device in Telequill");
            }
        } else {
            $ports = array_map([$this, 'shortPortMirrorName'], $this->getEligibleRateLimitPorts($hostname));
            if (empty($ports)) {
                return $this->error("No GigaEthernet/TGigaEthernet ports found for this device in Telequill");
            }
        }

        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = $sessionMode
            ? "{$this->pluginPath}/output/{$hostname}_port_mirror.yml"
            : "{$this->pluginPath}/output/{$hostname}_portmirror_get.yml";
        $parse = fn () => $sessionMode
            ? $this->parseSessionPortMirrorFile($yamlFile)
            : $this->parsePortMirrorFile($yamlFile, $hostname);

        // Serve the last result straight away and refresh it in the
        // background, as Rate Limit does.
        if (file_exists($yamlFile)) {
            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "ports"        => $ports,
                "mirror"       => $parse(),
                "session_mode" => $sessionMode,
                "cached"       => true,
            ]);
        }

        $output = $this->runAnsiblejs($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            $reason = $this->extractPortConfigFailureReason($output);
            return $this->error($reason ?: "Port Mirror output file not found", $output);
        }

        $mirror = $parse();
        if ($mirror === null) {
            $reason = $this->extractPortConfigFailureReason($output);
            return $this->error($reason ?: "Port Mirror GET failed", $output);
        }

        return $this->success([
            "ports"        => $ports,
            "mirror"       => $mirror,
            "session_mode" => $sessionMode,
            "cached"       => false,
        ]);
    }

    /**
     * 100G switches (switchv1alphabridge/100g playbooks) configure mirroring
     * as numbered sessions with a destination and rx/tx/both sources,
     * instead of one mirror port with vid/tpid.
     */
    private function portMirrorUsesSessions(string $playbook): bool
    {
        return basename(dirname($playbook)) === '100g';
    }

    /** tg/wg/cg ports from LibreNMS's `ports` table, already in the switch's short form (tg0/0/1). */
    private function getSessionPortMirrorPorts(string $hostname): array
    {
        $device = Device::where('hostname', $hostname)->first();
        if (!$device) {
            return [];
        }

        return $device->ports()
            ->pluck('ifName')
            ->filter(fn ($name) => is_string($name) && preg_match('#^(tg|wg|cg)\d+/\d+/\d+$#i', $name))
            ->map(fn ($name) => strtolower($name))
            ->values()
            ->all();
    }

    /**
     * The 100g getportmirror.yml writes
     *   port_mirror_sessions: [ {session_id, destination_interface, rspan_vlan,
     *                            source_interfaces: [ {interface, direction: rx|tx|both} ]} ]
     * Returns the sessions with sources as port => RX / TX / RX & TX, the
     * same modes the 1G page uses, or null when the file can't be read.
     */
    private function parseSessionPortMirrorFile(string $path): ?array
    {
        $data = $this->parseYamlSafely($path);
        if ($data === null || !array_key_exists('port_mirror_sessions', $data)) {
            return null;
        }

        $modes = ['rx' => 'RX', 'tx' => 'TX', 'both' => 'RX & TX'];
        $sessions = [];
        foreach ($data['port_mirror_sessions'] ?: [] as $session) {
            $sources = [];
            foreach ($session['source_interfaces'] ?? [] as $source) {
                $sources[strtolower($source['interface'])] = $modes[strtolower($source['direction'] ?? '')] ?? '';
            }

            $sessions[] = [
                'session_id'  => (int) $session['session_id'],
                'mirror_port' => strtolower((string) ($session['destination_interface'] ?? '')),
                'rspan_vlan'  => $session['rspan_vlan'] ?? null,
                'sources'     => (object) $sources,
            ];
        }

        return ['sessions' => $sessions];
    }

    /**
     * getportmirror.yml writes plain `key: value` lines. Read them as
     * strings - a YAML parser turns a TPID like 0x0021 into the integer 33.
     * Returns null when the playbook recorded a failure.
     */
    private function parsePortMirrorFile(string $path, string $hostname): ?array
    {
        $values = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (preg_match('/^([^:]+):\s*(.*)$/', $line, $m)) {
                $values[trim($m[1])] = trim($m[2]);
            }
        }

        if (($values[$hostname] ?? '') !== 'SUCCESS') {
            return null;
        }

        // sources: g0/1=TX,g0/3=RX & TX  (older files only have mirrored_port)
        $sources = [];
        if (isset($values['sources'])) {
            foreach (array_filter(explode(',', $values['sources'])) as $pair) {
                [$port, $mode] = array_pad(explode('=', $pair, 2), 2, '');
                $sources[$this->shortPortMirrorName($port)] = $mode;
            }
        } elseif (!empty($values['mirrored_port'])) {
            $sources[$this->shortPortMirrorName($values['mirrored_port'])] = $values['mirror_mode'] ?? '';
        }

        $mirrorPort = $values['mirror_port'] ?? 'Disable';
        $enabled = $mirrorPort !== '' && $mirrorPort !== 'Disable';

        return [
            'enabled'     => $enabled,
            'mirror_port' => $enabled ? $this->shortPortMirrorName($mirrorPort) : '',
            'mirror_type' => $values['mirror_type'] ?? 'port-based',
            'vid'         => $values['vid'] ?? '',
            'tpid'        => $values['tpid'] ?? '',
            'sources'     => (object) $sources,
        ];
    }

    /** "GigaEthernet0/2" -> "g0/2", "TGigaEthernet0/1" -> "tg0/1", as the switch names them. */
    private function shortPortMirrorName(string $port): string
    {
        return preg_replace(['#^TGigaEthernet#i', '#^GigaEthernet#i'], ['tg', 'g'], trim($port));
    }

    #------------------------------------------------------------
    #                    PORT MIRROR (SET)
    #------------------------------------------------------------
    public function setportmirror(Request $request, $hostname)
    {
        $playbook    = $this->devicePlaybook('portmirror/setportmirror.yml', $hostname);
        $getPlaybook = $this->devicePlaybook('portmirror/getportmirror.yml', $hostname);

        if ($this->portMirrorUsesSessions($playbook)) {
            return $this->setSessionPortMirror($request, $hostname, $playbook, $getPlaybook);
        }

        $portRule = 'regex:/^t?g\d+\/\d+$/i';
        $data = $request->validate([
            'mirror_port'     => ['required', 'string', $portRule],
            'mirror_type'     => 'required|in:port-based,flow-based',
            'vid'             => 'required|integer|min:1|max:4094',
            'tpid'            => ['required', 'string', 'regex:/^0x[0-9a-fA-F]{1,4}$/'],
            'sources'         => 'required|array|min:1',
            'sources.*.port'  => ['required', 'string', $portRule, 'distinct'],
            'sources.*.mode'  => 'required|in:RX,TX,RX & TX',
        ]);

        $sources = array_map(fn ($s) => ['port' => $s['port'], 'mode' => $s['mode']], array_values($data['sources']));

        foreach ($sources as $source) {
            if (strcasecmp($source['port'], $data['mirror_port']) === 0) {
                return $this->error("The mirror port {$data['mirror_port']} can't also be a mirrored port");
            }
        }

        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $extraVars = [
            'mirror_port' => $data['mirror_port'],
            'mirror_type' => $data['mirror_type'],
            'vid'         => (int) $data['vid'],
            'tpid'        => $data['tpid'],
            'sources'     => $sources,
            // Without the keyword the playbook tries the untyped command
            // first, which some switches accept as port-based - so a
            // flow-based request must always send the keyword.
            'portmirror_type_keyword' => $data['mirror_type'] === 'flow-based',
        ];

        $output = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        // Refresh the GET result so the page reloads with the new values.
        $this->runAnsiblejs($getPlaybook, $hosts);

        if (stripos($output, 'FAILED!') !== false || stripos($output, '"status": "failed"') !== false) {
            $reason = $this->extractPortConfigFailureReason($output);
            return $this->error($reason ?: "Port Mirror SET failed", $output);
        }

        $list = implode(', ', array_map(fn ($s) => "{$s['port']} ({$s['mode']})", $sources));

        return $this->success([
            "message" => "Port mirroring set: {$list} -> {$data['mirror_port']}",
            "raw"     => $output,
        ]);
    }

    /**
     * 100G: the playbook removes the session and writes it again with the
     * given sources and destination, so the request carries the whole
     * session. No sources removes the session.
     */
    private function setSessionPortMirror(Request $request, string $hostname, string $playbook, string $getPlaybook)
    {
        $portRule = 'regex:#^(tg|wg|cg)\d+/\d+/\d+$#i';
        $data = $request->validate([
            'session_id'     => 'required|integer|min:1|max:4',
            'mirror_port'    => ['nullable', 'string', $portRule],
            'sources'        => 'sometimes|array',
            'sources.*.port' => ['required', 'string', $portRule, 'distinct'],
            'sources.*.mode' => 'required|in:RX,TX,RX & TX',
        ]);

        $sessionId = (int) $data['session_id'];
        $sources = array_values($data['sources'] ?? []);
        $mirrorPort = empty($sources) ? '' : strtolower($data['mirror_port'] ?? '');

        if (!empty($sources) && $mirrorPort === '') {
            return $this->error("Select the mirror port");
        }
        foreach ($sources as $source) {
            if (strcasecmp($source['port'], $mirrorPort) === 0) {
                return $this->error("The mirror port {$mirrorPort} can't also be a mirrored port");
            }
        }

        $directions = ['RX' => 'rx', 'TX' => 'tx', 'RX & TX' => 'both'];
        $extraVars = [
            'session_id'            => $sessionId,
            'destination_interface' => $mirrorPort,
            'source_interfaces'     => array_map(fn ($s) => [
                'interface'             => strtolower($s['port']),
                $directions[$s['mode']] => true,
            ], $sources),
        ];

        $hosts  = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $output = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        // Refresh the GET result so the page reloads with the new values.
        $this->runAnsiblejs($getPlaybook, $hosts);

        if (stripos($output, 'FAILED!') !== false || stripos($output, '"status": "failed"') !== false) {
            $reason = $this->extractPortConfigFailureReason($output);
            return $this->error($reason ?: "Port Mirror SET failed", $output);
        }

        if (empty($sources)) {
            return $this->success([
                "message" => "Port mirror session {$sessionId} removed",
                "raw"     => $output,
            ]);
        }

        $list = implode(', ', array_map(fn ($s) => "{$s['port']} ({$s['mode']})", $sources));

        return $this->success([
            "message" => "Port mirror session {$sessionId} set: {$list} -> {$mirrorPort}",
            "raw"     => $output,
        ]);
    }


    #------------------------------------------------------------
    #          DHCP / IPv6 DHCP (CLIENT + SERVER) - shared helpers
    #------------------------------------------------------------
    /*
     * Playbooks (10G switches - 100G has no matching DHCP commands, the
     * tabs are hidden there by config_module_support.yaml):
     *   dhcp_client_config/       dhcp_client_configuration_{get,set}.yml
     *   dhcp_server_config/       dhcp_server_configuration_{get,set}.yml,
     *                             dhcp_address_pools_{get,edit,delete}.yml
     *   ipv6_dhcp_client_config/  ipv6_dhcp_client_configuration_{get,set,edit}.yml
     *   ipv6_dhcp_server_config/  ipv6_dhcp_address_pools_{get,set,edit,delete}.yml
     */

    /**
     * Read one or more DHCP get playbooks. Serves the last result straight away
     * and refreshes it in the background; runs them live the first time.
     *
     * @param  array  $gets  key => [playbook path below playbooks/, output name]
     * @return array|\Illuminate\Http\JsonResponse  key => parsed output, or an error response
     */
    private function dhcpRead(string $hostname, array $gets, bool $cachedOk = true)
    {
        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $files = [];
        foreach ($gets as $key => [$playbook, $name]) {
            $files[$key] = "{$this->pluginPath}/output/{$hostname}_{$name}.yml";
        }

        $cached = array_map(fn ($file) => $this->parseYamlSafely($file), $files);
        if ($cachedOk && !array_filter($cached, fn ($d) => ($d['status'] ?? null) !== 'success')) {
            foreach ($gets as [$playbook]) {
                $this->runAnsibleAsync("{$this->pluginPath}/playbooks/{$playbook}", $hosts);
            }

            return $cached + ['_cached' => true];
        }

        $result = [];
        foreach ($gets as $key => [$playbook]) {
            $output = $this->runAnsible("{$this->pluginPath}/playbooks/{$playbook}", $hosts);
            $result[$key] = $this->parseYamlSafely($files[$key]);
            if (($result[$key]['status'] ?? null) !== 'success') {
                $reason = $result[$key]['error'] ?? $this->extractPortConfigFailureReason($output);
                return $this->error($reason ?: 'DHCP configuration read failed', $output);
            }
        }

        return $result + ['_cached' => false];
    }

    /**
     * Run a set/edit/delete playbook with GUI-named extra vars, then re-read
     * the given get playbooks so the page reloads with the switch's values.
     */
    private function dhcpWrite(string $hostname, string $playbook, string $outName, array $vars, array $refresh, string $message)
    {
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_{$outName}.yml";

        $output = $this->runAnsiblejs("{$this->pluginPath}/playbooks/{$playbook}", $hosts, $vars);

        if ($reason = $this->verifyFreshPlaybookOutput($yamlFile, $output)) {
            return $this->error($reason, $output);
        }
        $result = $this->parseYamlSafely($yamlFile);
        if (($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? 'Change failed on the switch', $result);
        }

        $read = $this->dhcpRead($hostname, $refresh, false);

        return $this->success(["message" => $message] + (is_array($read) ? ["refreshed" => true] : []));
    }

    /** Drop empty values - the playbooks leave omitted fields unchanged. */
    private function dhcpVars(array $data): array
    {
        return array_map('strval', array_filter($data, fn ($v) => $v !== null && $v !== ''));
    }

    private const DHCP_CLIENT_GET = ['client' => ['dhcp_client_config/dhcp_client_configuration_get.yml', 'dhcp_client_configuration_get']];
    private const DHCP_SERVER_GET = [
        'server' => ['dhcp_server_config/dhcp_server_configuration_get.yml', 'dhcp_server_configuration_get'],
        'pools'  => ['dhcp_server_config/dhcp_address_pools_get.yml', 'dhcp_address_pools_get'],
    ];
    private const IPV6_DHCP_CLIENT_GET = ['client' => ['ipv6_dhcp_client_config/ipv6_dhcp_client_configuration_get.yml', 'ipv6_dhcp_client_configuration_get']];
    private const IPV6_DHCP_SERVER_GET = ['pools' => ['ipv6_dhcp_server_config/ipv6_dhcp_address_pools_get.yml', 'ipv6_dhcp_address_pools_get']];

    #------------------------------------------------------------
    #                    DHCP CLIENT
    #------------------------------------------------------------
    public function getdhcpclient($hostname)
    {
        $read = $this->dhcpRead($hostname, self::DHCP_CLIENT_GET);
        if (!is_array($read)) {
            return $read;
        }

        return $this->success(["client" => $read['client']['dhcp_client'] ?? [], "cached" => $read['_cached']]);
    }

    public function setdhcpclient(Request $request, $hostname)
    {
        $data = $request->validate([
            'Boot_file_Name'                         => 'nullable|in:Enable,Disable',
            'Vendor_Class_Identifier'                => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_.\-]+$/'],
            'Client_Identifier'                      => 'nullable|in:Enable,Disable',
            'Minimal_acceptable_lease_time'          => 'nullable|integer|min:60|max:86400',
            'Number_of_packet_retransmission_times'  => 'nullable|integer|min:1|max:10',
            'Retry_interval'                         => 'nullable|integer|min:1|max:1440',
            'Select_interval'                        => 'nullable|integer|min:5|max:30',
            'TFTP_Download'                          => 'nullable|in:Enable,Disable',
            'Shut_down_port_when_timeout'            => 'nullable|in:Enable,Disable',
        ]);
        $vars = $this->dhcpVars($data);
        if (!$vars) {
            return $this->error('Nothing to change');
        }

        return $this->dhcpWrite($hostname, 'dhcp_client_config/dhcp_client_configuration_set.yml',
            'dhcp_client_configuration_set', $vars, self::DHCP_CLIENT_GET, 'DHCP client configuration saved');
    }

    #------------------------------------------------------------
    #                    DHCP SERVER
    #------------------------------------------------------------
    public function getdhcpserver($hostname)
    {
        $read = $this->dhcpRead($hostname, self::DHCP_SERVER_GET);
        if (!is_array($read)) {
            return $read;
        }

        return $this->success([
            "server" => $read['server']['dhcp_server'] ?? [],
            "pools"  => $read['pools']['address_pools'] ?? [],
            "cached" => $read['_cached'],
        ]);
    }

    public function setdhcpserver(Request $request, $hostname)
    {
        $data = $request->validate([
            'DHCP_Server'            => 'nullable|in:Enable,Disable',
            'Number_of_ICMP_packets' => 'nullable|integer|min:0|max:10',
            'ICMP_timeout'           => 'nullable|integer|min:0|max:20',
        ]);
        $vars = $this->dhcpVars($data);
        if (!$vars) {
            return $this->error('Nothing to change');
        }

        return $this->dhcpWrite($hostname, 'dhcp_server_config/dhcp_server_configuration_set.yml',
            'dhcp_server_config_set', $vars, self::DHCP_SERVER_GET, 'DHCP server configuration saved');
    }

    /** Add (create=1) or edit an IPv4 address pool. */
    public function savedhcppool(Request $request, $hostname)
    {
        $ipv4 = 'ipv4';
        $data = $request->validate([
            'Pool_Name'           => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9_.\-]+$/'],
            'create'              => 'nullable|boolean',
            'Network_Number'      => "nullable|{$ipv4}|required_with:Network_Mask",
            'Network_Mask'        => "nullable|{$ipv4}|required_with:Network_Number",
            'Gateway'             => "nullable|{$ipv4}",
            'Address_Range_Start' => "nullable|{$ipv4}|required_with:Address_Range_End",
            'Address_Range_End'   => "nullable|{$ipv4}|required_with:Address_Range_Start",
            // Default, Infinite or "<days> <hours> <minutes>"
            'Address_Lease_Time'  => ['nullable', 'regex:/^(Default|Infinite|\d{1,3} \d{1,2} \d{1,2})$/'],
            'DNS_1'               => "nullable|{$ipv4}",
            'DNS_2'               => "nullable|{$ipv4}",
            'DNS_3'               => "nullable|{$ipv4}",
            'DNS_4'               => "nullable|{$ipv4}",
        ]);
        $create = !empty($data['create']);
        unset($data['create']);

        $vars = $this->dhcpVars($data);
        if (count($vars) < 2) {
            return $this->error('Enter at least one pool setting');
        }
        if ($create) {
            $vars['Create_If_Missing'] = 'yes';
        }

        return $this->dhcpWrite($hostname, 'dhcp_server_config/dhcp_address_pools_edit.yml',
            'dhcp_address_pools_edit', $vars, self::DHCP_SERVER_GET,
            "Address pool {$data['Pool_Name']} " . ($create ? 'added' : 'updated'));
    }

    public function deletedhcppool(Request $request, $hostname)
    {
        $data = $request->validate([
            'Pool_Name' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9_.\-]+$/'],
        ]);

        return $this->dhcpWrite($hostname, 'dhcp_server_config/dhcp_address_pools_delete.yml',
            'dhcp_address_pools_delete', ['Pool_Name' => $data['Pool_Name']], self::DHCP_SERVER_GET,
            "Address pool {$data['Pool_Name']} deleted");
    }

    #------------------------------------------------------------
    #                    IPv6 DHCP CLIENT
    #------------------------------------------------------------
    public function getipv6dhcpclient($hostname)
    {
        $read = $this->dhcpRead($hostname, self::IPV6_DHCP_CLIENT_GET);
        if (!is_array($read)) {
            return $read;
        }

        return $this->success(["vlans" => $read['client']['ipv6_dhcp_client'] ?? [], "cached" => $read['_cached']]);
    }

    /**
     * Set a VLAN's IPv6 DHCP client settings. A new Prefix_Name goes through
     * ..._set.yml (which also turns Stateless off); everything else through
     * ..._edit.yml, which keeps the existing prefix.
     */
    public function setipv6dhcpclient(Request $request, $hostname)
    {
        $data = $request->validate([
            'mode'                        => 'nullable|in:add,edit',
            'VLAN_ID'                     => 'required|integer|min:1|max:4094',
            'Prefix_Name'                 => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9_.\-]+$/'],
            'Stateless_Allocation'        => 'nullable|in:Enable,Disable',
            'Rapid_Commit'                => 'nullable|in:Enable,Disable',
            'Non_temp_Address_Allocation' => 'nullable|in:Enable,Disable',
        ]);
        $add = ($data['mode'] ?? 'edit') === 'add';
        unset($data['mode']);
        $vlan = (int) $data['VLAN_ID'];

        $vars = $this->dhcpVars($data);
        if (count($vars) < 2) {
            return $this->error('Nothing to change');
        }

        // Add only works on an existing VLAN interface - the playbook's
        // "interface vlan <id>" would otherwise create a new one.
        if ($add) {
            $known = $this->parseYamlSafely("{$this->pluginPath}/output/{$hostname}_ipv6_dhcp_client_configuration_get.yml");
            $vlans = array_map(fn ($v) => (int) ($v['vlan_id'] ?? 0), $known['ipv6_dhcp_client'] ?? []);
            if (($known['status'] ?? null) === 'success' && !in_array($vlan, $vlans, true)) {
                return $this->error("VLAN {$vlan} has no VLAN interface on this switch - create it under VLAN Interfaces and IP Addresses first");
            }
        }

        // Add, or a new Prefix_Name: ..._set.yml (it turns Stateless off
        // itself when a prefix is given). Other edits: ..._edit.yml, which
        // keeps the existing prefix.
        if ($add || !empty($vars['Prefix_Name'])) {
            if (!empty($vars['Prefix_Name'])) {
                unset($vars['Stateless_Allocation']);
            }

            return $this->dhcpWrite($hostname, 'ipv6_dhcp_client_config/ipv6_dhcp_client_configuration_set.yml',
                'ipv6_dhcp_client_set', $vars, self::IPV6_DHCP_CLIENT_GET,
                "IPv6 DHCP client " . ($add ? 'added' : 'saved') . " on VLAN {$vlan}");
        }

        return $this->dhcpWrite($hostname, 'ipv6_dhcp_client_config/ipv6_dhcp_client_configuration_edit.yml',
            'ipv6_dhcp_client_edit', $vars, self::IPV6_DHCP_CLIENT_GET, "IPv6 DHCP client saved on VLAN {$vlan}");
    }

    #------------------------------------------------------------
    #                    IPv6 DHCP SERVER
    #------------------------------------------------------------
    public function getipv6dhcpserver($hostname)
    {
        $read = $this->dhcpRead($hostname, self::IPV6_DHCP_SERVER_GET);
        if (!is_array($read)) {
            return $read;
        }

        return $this->success(["pools" => $read['pools']['ipv6_dhcp_address_pools'] ?? [], "cached" => $read['_cached']]);
    }

    /**
     * Add (create=1, ..._set.yml) or edit (..._edit.yml) an IPv6 pool. When
     * editing, a changed address range is replaced: the old range is deleted
     * first (Old_Range_Start/End), then the new one added.
     */
    public function saveipv6dhcppool(Request $request, $hostname)
    {
        $data = $request->validate([
            'Pool_Name'           => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9_.\-]+$/'],
            'create'              => 'nullable|boolean',
            'Domain_Name'         => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'Address_Range_Start' => 'nullable|ipv6|required_with:Address_Range_End',
            'Address_Range_End'   => 'nullable|ipv6|required_with:Address_Range_Start',
            'Old_Range_Start'     => 'nullable|ipv6|required_with:Old_Range_End',
            'Old_Range_End'       => 'nullable|ipv6|required_with:Old_Range_Start',
            'DNS_Server'          => 'nullable|ipv6',
        ]);
        $create = !empty($data['create']);
        $name = $data['Pool_Name'];

        if ($create) {
            $vars = $this->dhcpVars(array_intersect_key($data, array_flip(['Pool_Name', 'Domain_Name', 'Address_Range_Start', 'Address_Range_End', 'DNS_Server'])));

            return $this->dhcpWrite($hostname, 'ipv6_dhcp_server_config/ipv6_dhcp_address_pools_set.yml',
                'ipv6_dhcp_address_pools_set', $vars, self::IPV6_DHCP_SERVER_GET, "IPv6 pool {$name} added");
        }

        $playbook = 'ipv6_dhcp_server_config/ipv6_dhcp_address_pools_edit.yml';
        $rangeChanged = !empty($data['Address_Range_Start'])
            && ($data['Address_Range_Start'] !== ($data['Old_Range_Start'] ?? null) || $data['Address_Range_End'] !== ($data['Old_Range_End'] ?? null));

        // 1. remove the old range when it is being replaced
        if ($rangeChanged && !empty($data['Old_Range_Start'])) {
            $resp = $this->dhcpWrite($hostname, $playbook, 'ipv6_dhcp_address_pools_edit', [
                'Pool_Name' => $name, 'Address_Range_Action' => 'Delete',
                'Address_Range_Start' => $data['Old_Range_Start'], 'Address_Range_End' => $data['Old_Range_End'],
            ], [], 'old range removed');
            if (($resp->getData(true)['status'] ?? null) !== 'success') {
                return $resp;
            }
        }

        // 2. everything else in one edit
        $vars = ['Pool_Name' => $name] + $this->dhcpVars(array_intersect_key($data, array_flip(['Domain_Name', 'DNS_Server'])));
        if ($rangeChanged) {
            $vars += ['Address_Range_Action' => 'Add', 'Address_Range_Start' => $data['Address_Range_Start'], 'Address_Range_End' => $data['Address_Range_End']];
        }
        if (count($vars) < 2) {
            // only the old range was removed (or nothing changed)
            $this->dhcpRead($hostname, self::IPV6_DHCP_SERVER_GET, false);

            return $this->success(["message" => "IPv6 pool {$name} updated"]);
        }

        return $this->dhcpWrite($hostname, $playbook, 'ipv6_dhcp_address_pools_edit', $vars,
            self::IPV6_DHCP_SERVER_GET, "IPv6 pool {$name} updated");
    }

    public function deleteipv6dhcppool(Request $request, $hostname)
    {
        $data = $request->validate([
            'Pool_Name' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9_.\-]+$/'],
        ]);

        return $this->dhcpWrite($hostname, 'ipv6_dhcp_server_config/ipv6_dhcp_address_pools_delete.yml',
            'ipv6_dhcp_address_pools_delete', ['Pool_Name' => $data['Pool_Name']], self::IPV6_DHCP_SERVER_GET,
            "IPv6 pool {$data['Pool_Name']} deleted");
    }

    #------------------------------------------------------------
    #                    STORM CONTROL (SHOW)
    #------------------------------------------------------------
    /** Storm type => playbook/output name in playbooks/strom_control/. */
    private const STORM_TYPES = [
        'broadcast' => 'broadcast_storm_control_configuration',
        'multicast' => 'multicast_storm_control_configuration',
        'unicast'   => 'unknown_unicast_storm_control_configuration',
    ];

    /**
     * Per-port broadcast / multicast / unknown-unicast storm control, from the
     * three strom_control/*_get.yml playbooks (they read the running config;
     * same commands on 10G and 100G switches).
     */
    public function getstormcontrol($hostname)
    {
        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";

        // Serve the last results straight away and refresh them in the background
        $cached = [];
        foreach (self::STORM_TYPES as $type => $name) {
            $cached[$type] = $this->parseYamlSafely($this->stormFile($hostname, "{$name}_get"));
        }
        if (!array_filter($cached, fn ($d) => ($d['status'] ?? null) !== 'success')) {
            foreach (self::STORM_TYPES as $name) {
                $this->runAnsibleAsync("{$this->pluginPath}/playbooks/strom_control/{$name}_get.yml", $hosts);
            }

            return $this->success(["interfaces" => $this->stormRows($cached), "cached" => true]);
        }

        $output = '';
        $fresh = [];
        foreach (self::STORM_TYPES as $type => $name) {
            $output .= $this->runAnsible("{$this->pluginPath}/playbooks/strom_control/{$name}_get.yml", $hosts);
            $fresh[$type] = $this->parseYamlSafely($this->stormFile($hostname, "{$name}_get"));
            if (($fresh[$type]['status'] ?? null) !== 'success') {
                $reason = $fresh[$type]['error'] ?? $this->extractPortConfigFailureReason($output);
                return $this->error($reason ?: "Storm control GET failed ({$type})", $output);
            }
        }

        return $this->success(["interfaces" => $this->stormRows($fresh), "cached" => false]);
    }

    private function stormFile(string $hostname, string $name): string
    {
        return "{$this->pluginPath}/output/{$hostname}_{$name}.yml";
    }

    /**
     * One row per port: {port, broadcast: {status, threshold}, multicast: ..., unicast: ...}.
     * 100G switches also list their management port (g0/0/0) - left out.
     */
    private function stormRows(array $byType): array
    {
        $rows = [];
        foreach ($byType as $type => $data) {
            foreach ($data['interfaces'] ?? [] as $row) {
                $port = (string) ($row['port'] ?? '');
                if ($port === '' || preg_match('#^g\d+/\d+/\d+$#i', $port)) {
                    continue;
                }
                $rows[$port]['port'] = $port;
                $rows[$port][$type] = [
                    'status'    => ($row['status'] ?? 'Disable') === 'Enable' ? 'Enable' : 'Disable',
                    'threshold' => $row['threshold'] === '' || $row['threshold'] === null ? null : (int) $row['threshold'],
                ];
            }
        }

        return array_values($rows);
    }

    #------------------------------------------------------------
    #                    STORM CONTROL (SET)
    #------------------------------------------------------------
    /**
     * type: broadcast | multicast | unicast
     * ports: [{interface, threshold: 1-1048575 | "Disable"}, ...] - applied in
     * one SSH session by strom_control/<type>_storm_control_configuration_set.yml.
     */
    public function setstormcontrol(Request $request, $hostname)
    {
        $data = $request->validate([
            'type'              => 'required|in:broadcast,multicast,unicast',
            'ports'             => 'required|array|min:1|max:64',
            // g0/1, tg0/1 (10G) or tg0/0/1, cg0/0/1 (100G)
            'ports.*.interface' => ['required', 'string', 'regex:#^(g|tg|cg)\d+(/\d+){1,2}$#i'],
            'ports.*.threshold' => ['required', 'regex:/^(Disable|[1-9]\d{0,6})$/'],
        ]);

        $profiles = [];
        foreach ($data['ports'] as $port) {
            $threshold = $port['threshold'];
            if ($threshold !== 'Disable' && (int) $threshold > 1048575) {
                return $this->error("Threshold for {$port['interface']} must be 1-1048575 pps");
            }
            $profiles[] = [
                'interface' => $port['interface'],
                'threshold' => $threshold === 'Disable' ? 'Disable' : (int) $threshold,
            ];
        }

        $name     = self::STORM_TYPES[$data['type']];
        $playbook = "{$this->pluginPath}/playbooks/strom_control/{$name}_set.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = $this->stormFile($hostname, "{$name}_set");

        $output = $this->runAnsiblejs($playbook, $hosts, ['profiles' => $profiles]);

        if ($reason = $this->verifyFreshPlaybookOutput($yamlFile, $output)) {
            return $this->error($reason, $output);
        }
        $result = $this->parseYamlSafely($yamlFile);
        if (($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? 'Failed to set storm control', $result);
        }

        // Update the saved rows so the table shows the change at once
        $getFile = $this->stormFile($hostname, "{$name}_get");
        $cached = $this->parseYamlSafely($getFile);
        if (is_array($cached['interfaces'] ?? null)) {
            $byPort = [];
            foreach ($profiles as $profile) {
                $byPort[strtolower($profile['interface'])] = $profile['threshold'];
            }
            foreach ($cached['interfaces'] as &$row) {
                $key = strtolower((string) ($row['port'] ?? ''));
                if (!array_key_exists($key, $byPort)) {
                    continue;
                }
                $disable = $byPort[$key] === 'Disable';
                $row['status'] = $disable ? 'Disable' : 'Enable';
                $row['threshold'] = $disable ? '' : $byPort[$key];
            }
            unset($row);
            @file_put_contents($getFile, yaml_emit($cached));
        }

        $label = ['broadcast' => 'Broadcast', 'multicast' => 'Multicast', 'unicast' => 'Unknown unicast'][$data['type']];

        return $this->success([
            "message" => "{$label} storm control saved on " . count($profiles) . " port(s)",
        ]);
    }

    #------------------------------------------------------------
    #                    PORT FILTER (SHOW)
    #------------------------------------------------------------
    /**
     * Global and per-port filter settings, from
     * port_filter_configuration/filter_configuration_get.yml and
     * port_filter_configuration/port_filter_configuration_get.yml.
     * 10G switches only - 100G has no "filter" commands (the tab is hidden
     * there by config_module_support.yaml).
     */
    public function getportfilter($hostname)
    {
        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $globalPlaybook = "{$this->pluginPath}/playbooks/port_filter_configuration/filter_configuration_get.yml";
        $portPlaybook   = "{$this->pluginPath}/playbooks/port_filter_configuration/port_filter_configuration_get.yml";
        $globalFile = $this->portFilterFile($hostname, 'filter_configuration_get');
        $portFile   = $this->portFilterFile($hostname, 'port_filter_configuration_get');

        // Serve the last result straight away and refresh it in the background
        $cachedGlobal = $this->parseYamlSafely($globalFile);
        $cachedPorts  = $this->parseYamlSafely($portFile);
        if (($cachedGlobal['status'] ?? null) === 'success' && ($cachedPorts['status'] ?? null) === 'success') {
            $this->runAnsibleAsync($globalPlaybook, $hosts);
            $this->runAnsibleAsync($portPlaybook, $hosts);

            return $this->success([
                "global"     => $this->portFilterGlobal($cachedGlobal),
                "interfaces" => $this->portFilterRows($cachedPorts),
                "cached"     => true,
            ]);
        }

        $output = $this->runAnsible($globalPlaybook, $hosts) . $this->runAnsible($portPlaybook, $hosts);

        $global = $this->parseYamlSafely($globalFile);
        $ports  = $this->parseYamlSafely($portFile);
        foreach ([$global, $ports] as $result) {
            if (($result['status'] ?? null) !== 'success') {
                $reason = $result['error'] ?? $this->extractPortConfigFailureReason($output);
                return $this->error($reason ?: 'Port filter GET failed', $output);
            }
        }

        return $this->success([
            "global"     => $this->portFilterGlobal($global),
            "interfaces" => $this->portFilterRows($ports),
            "cached"     => false,
        ]);
    }

    private function portFilterFile(string $hostname, string $which): string
    {
        return "{$this->pluginPath}/output/{$hostname}_{$which}.yml";
    }

    private const PORT_FILTER_GLOBAL_FIELDS = [
        'filter_enable', 'filter_dhcp', 'filter_mode', 'filter_icmp',
        'filter_icmpv6', 'filter_igmp', 'filter_source_ip', 'filter_period',
    ];

    /** Per-port filter: request field => key in the get playbook's output. */
    private const PORT_FILTER_PORT_FIELDS = [
        'arp' => 'filter_arp', 'source_ip' => 'filter_source_ip', 'bpdu' => 'filter_bpdu',
        'dhcp' => 'filter_dhcp', 'icmp' => 'filter_icmp', 'icmpv6' => 'filter_icmpv6',
    ];

    private function portFilterGlobal(array $data): array
    {
        $global = [];
        foreach (self::PORT_FILTER_GLOBAL_FIELDS as $field) {
            $global[$field] = $data[$field] ?? null;
        }

        return $global;
    }

    private function portFilterRows(array $data): array
    {
        $rows = [];
        foreach ($data['interfaces'] ?? [] as $row) {
            $out = ['port' => (string) ($row['port'] ?? '')];
            foreach (self::PORT_FILTER_PORT_FIELDS as $field => $key) {
                $out[$field] = ($row[$key] ?? 'Disable') === 'Enable' ? 'Enable' : 'Disable';
            }
            $rows[] = $out;
        }

        return $rows;
    }

    #------------------------------------------------------------
    #                    PORT FILTER (SET GLOBAL)
    #------------------------------------------------------------
    public function setportfilterglobal(Request $request, $hostname)
    {
        $data = $request->validate([
            'filter_enable'    => 'nullable|in:Enable,Disable',
            'filter_dhcp'      => 'nullable|in:Enable,Disable',
            'filter_mode'      => 'nullable|in:raw,hybrid',
            'filter_icmp'      => 'nullable|in:Enable,Disable',
            'filter_icmpv6'    => 'nullable|in:Enable,Disable',
            'filter_igmp'      => 'nullable|in:Enable,Disable',
            'filter_source_ip' => 'nullable|in:Enable,Disable',
            'filter_period'    => 'nullable|integer|min:1|max:600',
        ]);
        $extraVars = array_filter($data, fn ($v) => $v !== null && $v !== '');
        if (!$extraVars) {
            return $this->error('Nothing to change');
        }
        if (isset($extraVars['filter_period'])) {
            $extraVars['filter_period'] = (string) $extraVars['filter_period'];
        }

        $playbook = "{$this->pluginPath}/playbooks/port_filter_configuration/filter_configuration_set.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = $this->portFilterFile($hostname, 'filter_configuration_set');

        $output = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        if ($reason = $this->verifyFreshPlaybookOutput($yamlFile, $output)) {
            return $this->error($reason, $output);
        }
        $result = $this->parseYamlSafely($yamlFile);
        if (($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? 'Failed to set port filter', $result);
        }

        // Update the saved settings so the page shows the change at once
        $globalFile = $this->portFilterFile($hostname, 'filter_configuration_get');
        $cached = $this->parseYamlSafely($globalFile);
        if (is_array($cached)) {
            foreach ($extraVars as $field => $value) {
                $cached[$field] = $field === 'filter_period' ? (int) $value : $value;
            }
            @file_put_contents($globalFile, yaml_emit($cached));
        }

        return $this->success(["message" => "Port filter configuration saved"]);
    }

    #------------------------------------------------------------
    #                    PORT FILTER (SET PORTS)
    #------------------------------------------------------------
    /**
     * ports: [{interface, arp, source_ip, bpdu, dhcp, icmp, icmpv6}, ...] -
     * applied in one SSH session by port_filter_configuration_set.yml.
     */
    public function setportfilterinterface(Request $request, $hostname)
    {
        $rules = [
            'ports'             => 'required|array|min:1|max:64',
            'ports.*.interface' => ['required', 'string', 'regex:#^(g|tg|GigaEthernet|TGigaEthernet)\d+/\d+$#i'],
        ];
        foreach (array_keys(self::PORT_FILTER_PORT_FIELDS) as $field) {
            $rules["ports.*.{$field}"] = 'nullable|in:Enable,Disable';
        }
        $data = $request->validate($rules);

        $portFilters = [];
        foreach ($data['ports'] as $port) {
            $item = ['interface' => $port['interface']];
            foreach (array_keys(self::PORT_FILTER_PORT_FIELDS) as $field) {
                if (!empty($port[$field])) {
                    $item[$field] = $port[$field];
                }
            }
            if (count($item) > 1) {
                $portFilters[] = $item;
            }
        }
        if (!$portFilters) {
            return $this->error('Nothing to change');
        }

        $playbook = "{$this->pluginPath}/playbooks/port_filter_configuration/port_filter_configuration_set.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = $this->portFilterFile($hostname, 'port_filter_configuration_set');

        $output = $this->runAnsiblejs($playbook, $hosts, ['port_filters' => $portFilters]);

        if ($reason = $this->verifyFreshPlaybookOutput($yamlFile, $output)) {
            return $this->error($reason, $output);
        }
        $result = $this->parseYamlSafely($yamlFile);
        if (($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? 'Failed to set port filters', $result);
        }

        // Update the saved rows so the table shows the change at once
        $portFile = $this->portFilterFile($hostname, 'port_filter_configuration_get');
        $cached = $this->parseYamlSafely($portFile);
        if (is_array($cached['interfaces'] ?? null)) {
            $byPort = [];
            foreach ($portFilters as $item) {
                $byPort[strtolower(preg_replace(['#^TGigaEthernet#i', '#^GigaEthernet#i'], ['tg', 'g'], $item['interface']))] = $item;
            }
            foreach ($cached['interfaces'] as &$row) {
                $item = $byPort[strtolower((string) ($row['port'] ?? ''))] ?? null;
                if (!$item) {
                    continue;
                }
                foreach (self::PORT_FILTER_PORT_FIELDS as $field => $key) {
                    if (isset($item[$field])) {
                        $row[$key] = $item[$field];
                    }
                }
            }
            unset($row);
            @file_put_contents($portFile, yaml_emit($cached));
        }

        return $this->success([
            "message" => "Port filter saved on " . count($portFilters) . " port(s)",
        ]);
    }

    #------------------------------------------------------------
    #                    CABLE INFORMATION (TEST)
    #------------------------------------------------------------
    /**
     * Cable diagnostic for one copper port, by
     * interface_cable_Info/interface_cable_information_get_details.yml
     * ("show cable interface <port>"). Always run live - every test is a
     * new measurement. Fiber ports (tg/cg) are not supported by the switch.
     */
    public function getcableinfo(Request $request, $hostname)
    {
        $data = $request->validate([
            // copper ports: g0/1 or GigaEthernet0/1 (not 100G's g0/0/0 management port)
            'interface' => ['required', 'string', 'regex:#^(g|GigaEthernet)\d+/\d+$#i'],
        ]);
        $interface = preg_replace('#^GigaEthernet#i', 'g', $data['interface']);

        $playbook = "{$this->pluginPath}/playbooks/interface_cable_Info/interface_cable_information_get_details.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_interface_cable_information_get_details.yml";

        $output = $this->runAnsiblejs($playbook, $hosts, ['interface' => $interface]);

        $result = $this->parseYamlSafely($yamlFile);
        // The file is rewritten on every run; make sure it is this port's result
        if (($result['interface'] ?? null) !== $interface) {
            $reason = $this->extractPortConfigFailureReason($output);
            return $this->error($reason ?: 'Cable test did not return a result', $output);
        }
        if (($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? 'Cable test failed', $result);
        }

        return $this->success([
            "interface"   => $interface,
            "cable_state" => $result['cable_state'] ?? '',
            "pair_a"      => $result['pair_a'] ?? '',
            "pair_b"      => $result['pair_b'] ?? '',
            "pair_c"      => $result['pair_c'] ?? '',
            "pair_d"      => $result['pair_d'] ?? '',
            "tested_at"   => date('Y-m-d H:i:s'),
        ]);
    }

    #------------------------------------------------------------
    #                    LOOPBACK DETECTION (SHOW)
    #------------------------------------------------------------
    /**
     * Global status and per-port settings, from
     * loopback_detection/loopback_detection_global_configuration_get.yml and
     * loopback_detection/loopback_detection_interface_list_get.yml (both read
     * the running config; they work on 10G and 100G switches).
     */
    public function getloopbackdetection($hostname)
    {
        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $globalPlaybook = "{$this->pluginPath}/playbooks/loopback_detection/loopback_detection_global_configuration_get.yml";
        $listPlaybook   = "{$this->pluginPath}/playbooks/loopback_detection/loopback_detection_interface_list_get.yml";
        $globalFile = $this->loopbackFile($hostname, 'global_configuration_get');
        $listFile   = $this->loopbackFile($hostname, 'interface_list_get');

        // Serve the last result straight away and refresh it in the background
        $cachedGlobal = $this->parseYamlSafely($globalFile);
        $cachedList   = $this->parseYamlSafely($listFile);
        if (($cachedGlobal['status'] ?? null) === 'success' && ($cachedList['status'] ?? null) === 'success') {
            $this->runAnsibleAsync($globalPlaybook, $hosts);
            $this->runAnsibleAsync($listPlaybook, $hosts);

            return $this->success([
                "global_status" => $cachedGlobal['loopback_detection_status'] ?? 'Disable',
                "interfaces"    => $this->loopbackRows($cachedList),
                "cached"        => true,
            ]);
        }

        $output = $this->runAnsible($globalPlaybook, $hosts) . $this->runAnsible($listPlaybook, $hosts);

        $global = $this->parseYamlSafely($globalFile);
        $list   = $this->parseYamlSafely($listFile);
        foreach ([$global, $list] as $result) {
            if (($result['status'] ?? null) !== 'success') {
                $reason = $result['error'] ?? $this->extractPortConfigFailureReason($output);
                return $this->error($reason ?: 'Loopback detection GET failed', $output);
            }
        }

        return $this->success([
            "global_status" => $global['loopback_detection_status'] ?? 'Disable',
            "interfaces"    => $this->loopbackRows($list),
            "cached"        => false,
        ]);
    }

    private function loopbackFile(string $hostname, string $which): string
    {
        return "{$this->pluginPath}/output/{$hostname}_loopback_detection_{$which}.yml";
    }

    /**
     * Port rows for the page. 100G switches also list their management port
     * (g0/0/0), which has no loopback detection - it is left out.
     */
    private function loopbackRows(?array $list): array
    {
        $rows = [];
        foreach ($list['interfaces'] ?? [] as $row) {
            $port = (string) ($row['port'] ?? '');
            if ($port === '' || preg_match('#^g\d+/\d+/\d+$#i', $port)) {
                continue;
            }
            $rows[] = [
                'port'               => $port,
                'loopback_detection' => $row['loopback_detection'] ?? 'Disable',
                'control'            => $row['control'] ?? '',
                'existence'          => $row['existence_loopback'] ?? 'Disable',
                'detection_vlan'     => (string) ($row['detection_vlan'] ?? ''),
                'frames_monitor'     => $row['frames_monitor'] ?? 'Disable',
                'forbid_packets'     => $row['forbid_loopback_detection_packets'] ?? 'Disable',
                'dest_mac'           => $row['dest_mac'] ?? '',
            ];
        }

        return $rows;
    }

    #------------------------------------------------------------
    #                    LOOPBACK DETECTION (SET GLOBAL)
    #------------------------------------------------------------
    public function setloopbackdetectionglobal(Request $request, $hostname)
    {
        $data = $request->validate([
            'status' => 'required|in:Enable,Disable',
        ]);

        $playbook = "{$this->pluginPath}/playbooks/loopback_detection/loopback_detection_global_configuration_set.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = $this->loopbackFile($hostname, 'global_configuration_set');

        $output = $this->runAnsiblejs($playbook, $hosts, ['loopback_detection_status' => $data['status']]);

        if ($reason = $this->verifyFreshPlaybookOutput($yamlFile, $output)) {
            return $this->error($reason, $output);
        }
        $result = $this->parseYamlSafely($yamlFile);
        if (($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? 'Failed to set loopback detection', $result);
        }

        // Update the saved status so the page shows the change at once
        $globalFile = $this->loopbackFile($hostname, 'global_configuration_get');
        $cached = $this->parseYamlSafely($globalFile);
        if (is_array($cached)) {
            $cached['loopback_detection_status'] = $data['status'];
            @file_put_contents($globalFile, yaml_emit($cached));
        }

        return $this->success([
            "message" => "Loopback detection {$data['status']}d on the switch",
        ]);
    }

    #------------------------------------------------------------
    #                    LOOPBACK DETECTION (SET PORT)
    #------------------------------------------------------------
    public function setloopbackdetectioninterface(Request $request, $hostname)
    {
        $data = $request->validate([
            // g0/1, tg0/1 (10G) or tg0/0/1, cg0/0/1 (100G)
            'interface'          => ['required', 'string', 'regex:#^(g|tg|cg|wg)\d+(/\d+){1,2}$#i'],
            'loopback_detection' => 'required|in:Enable,Disable',
            // none = remove the control setting (blank Control on the page)
            'control'            => 'nullable|in:learning,block,shutdown,isolate-vlan,none',
            'existence'          => 'nullable|in:Enable,Disable',
            'detection_vlan'     => 'nullable|integer|min:1|max:4094',
            'frames_monitor'     => 'nullable|in:Enable,Disable',
            'forbid_packets'     => 'nullable|in:Enable,Disable',
            'dest_mac'           => ['nullable', 'regex:/^([0-9A-Fa-f]{4}\.){2}[0-9A-Fa-f]{4}$|^([0-9A-Fa-f]{2}:){5}[0-9A-Fa-f]{2}$/'],
        ]);

        // The switch turns forbid-packet off when detection is enabled
        if ($data['loopback_detection'] === 'Enable' && ($data['forbid_packets'] ?? null) === 'Enable') {
            return $this->error('Forbid loopback detection packets must be Disable when loopback detection is enabled');
        }

        $playbook = "{$this->pluginPath}/playbooks/loopback_detection/loopback_detection_interface_list_set.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = $this->loopbackFile($hostname, 'interface_list_set');

        // Only filled-in fields are sent; the playbook leaves the others as they are
        $extraVars = array_filter($data, fn ($v) => $v !== null && $v !== '');
        if (isset($extraVars['detection_vlan'])) {
            $extraVars['detection_vlan'] = (string) $extraVars['detection_vlan'];
        }

        $output = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        if ($reason = $this->verifyFreshPlaybookOutput($yamlFile, $output)) {
            return $this->error($reason, $output);
        }
        $result = $this->parseYamlSafely($yamlFile);
        if (($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? 'Failed to set loopback detection on the port', $result);
        }

        // Update the saved port row so the table shows the change at once
        $listFile = $this->loopbackFile($hostname, 'interface_list_get');
        $cached = $this->parseYamlSafely($listFile);
        if (is_array($cached['interfaces'] ?? null)) {
            foreach ($cached['interfaces'] as &$row) {
                if (strcasecmp((string) ($row['port'] ?? ''), $data['interface']) !== 0) {
                    continue;
                }
                $row['loopback_detection'] = $data['loopback_detection'];
                if ($data['loopback_detection'] === 'Enable') {
                    $row['forbid_loopback_detection_packets'] = 'Disable';
                }
                foreach (['control' => 'control', 'existence' => 'existence_loopback', 'detection_vlan' => 'detection_vlan',
                          'frames_monitor' => 'frames_monitor', 'forbid_packets' => 'forbid_loopback_detection_packets',
                          'dest_mac' => 'dest_mac'] as $field => $key) {
                    if (isset($extraVars[$field])) {
                        $row[$key] = ($field === 'control' && $extraVars[$field] === 'none') ? '' : $extraVars[$field];
                    }
                }
            }
            unset($row);
            @file_put_contents($listFile, yaml_emit($cached));
        }

        return $this->success([
            "message" => "Loopback detection updated on {$data['interface']}",
        ]);
    }

    #------------------------------------------------------------
    #                    KEEPALIVE (SHOW)
    #------------------------------------------------------------
    /**
     * Per-port keepalive, read by getkeepalive.yml. The port list is the
     * one the playbook discovers on the switch (GigaEthernet and
     * TGigaEthernet).
     */
    public function getkeepalive($hostname)
    {
        $playbook = $this->keepalivePlaybook('get', $hostname);
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $jsonFile = $this->keepaliveFile($playbook, $hostname);

        // Serve the last result straight away and refresh it in the
        // background, as Rate Limit does.
        if (file_exists($jsonFile)) {
            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "interfaces" => $this->readKeepaliveFile($jsonFile),
                "cached"     => true,
            ]);
        }

        $output = $this->runAnsiblejs($playbook, $hosts);

        // Both GET playbooks only write the file on success
        if (!file_exists($jsonFile)) {
            $reason = $this->extractPortConfigFailureReason($output);
            return $this->error($reason ?: "Keepalive GET failed", $output);
        }

        return $this->success([
            "interfaces" => $this->readKeepaliveFile($jsonFile),
            "cached"     => false,
        ]);
    }

    /**
     * 100G switches use switchv1alphabridge/100g/{get,set}keepalivedetection.yml,
     * everything else keepalive/{get,set}keepalive.yml.
     */
    private function keepalivePlaybook(string $which, string $hostname): string
    {
        $detection = $this->devicePlaybook("keepalive/{$which}keepalivedetection.yml", $hostname);

        return is_file($detection) ? $detection : "{$this->pluginPath}/playbooks/keepalive/{$which}keepalive.yml";
    }

    private function keepaliveIsDetection(string $playbook): bool
    {
        return str_ends_with($playbook, 'keepalivedetection.yml');
    }

    private function keepaliveFile(string $playbook, string $hostname): string
    {
        return $this->keepaliveIsDetection($playbook)
            ? "{$this->pluginPath}/output/{$hostname}_keepalive_detection.yml"
            : "{$this->pluginPath}/output/{$hostname}_keepalive.yml";
    }

    /**
     * Rows of {interface, status, period} for the page, from either
     * getkeepalive.yml's JSON {"interfaces": [...]} or getkeepalivedetection.yml's
     * YAML {keepalive_detection: [{interface, keepalive_status, keepalive_period}]}.
     * The 100G list also has p3, g0/0/0 and VLANs - only tg/wg/cg ports can
     * be set, so only those are shown.
     */
    private function readKeepaliveFile(string $path): array
    {
        if (str_ends_with($path, '_keepalive_detection.yml')) {
            $rows = [];
            foreach ($this->parseYamlSafely($path)['keepalive_detection'] ?? [] as $row) {
                if (!preg_match('#^(tg|wg|cg)\d+/\d+/\d+$#i', (string) ($row['interface'] ?? ''))) {
                    continue;
                }
                $enabled = strcasecmp((string) ($row['keepalive_status'] ?? ''), 'Enable') === 0;
                $rows[] = [
                    'interface' => $row['interface'],
                    'status'    => $enabled ? 'Enable' : 'Disable',
                    'period'    => $enabled ? (int) $row['keepalive_period'] : 0,
                ];
            }

            return $rows;
        }

        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data['interfaces'] ?? null) ? $data['interfaces'] : [];
    }

    #------------------------------------------------------------
    #                    KEEPALIVE (SET)
    #------------------------------------------------------------
    public function setkeepalive(Request $request, $hostname)
    {
        $playbook  = $this->keepalivePlaybook('set', $hostname);
        $detection = $this->keepaliveIsDetection($playbook);

        $data = $request->validate([
            'interface' => ['required', 'string', $detection ? 'regex:#^(tg|wg|cg)\d+/\d+/\d+$#i' : 'regex:/^T?GigaEthernet\d+\/\d+$/'],
            'status'    => 'required|in:Enable,Disable',
            'period'    => 'required_if:status,Enable|nullable|integer|min:0|max:32767',
        ]);

        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";

        if ($detection) {
            $extraVars = ['interface' => $data['interface'], 'keepalive_status' => $data['status']];
            if ($data['status'] === 'Enable') {
                $extraVars['keepalive_period'] = (int) $data['period'];
            }
        } else {
            $extraVars = ['interface' => $data['interface'], 'status' => $data['status']];
            if ($data['status'] === 'Enable') {
                $extraVars['period'] = (int) $data['period'];
            }
        }

        $output = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        if (stripos($output, 'FAILED!') !== false) {
            $reason = $this->extractPortConfigFailureReason($output);
            return $this->error($reason ?: "Keepalive SET failed", $output);
        }

        // A full re-read takes one command per port, so update this port in
        // the saved result now and refresh the rest in the background.
        $getPlaybook = $this->keepalivePlaybook('get', $hostname);
        $jsonFile = $this->keepaliveFile($getPlaybook, $hostname);
        if ($detection) {
            $saved = $this->parseYamlSafely($jsonFile);
            if (is_array($saved['keepalive_detection'] ?? null)) {
                foreach ($saved['keepalive_detection'] as &$row) {
                    if (strcasecmp((string) ($row['interface'] ?? ''), $data['interface']) === 0) {
                        $row['keepalive_status'] = $data['status'];
                        $row['keepalive_period'] = $data['status'] === 'Enable' ? (int) $data['period'] : null;
                    }
                }
                unset($row);
                // Not fatal if unwritable - the background refresh catches up
                @file_put_contents($jsonFile, yaml_emit($saved));
            }
        } else {
            $saved = file_exists($jsonFile) ? json_decode((string) file_get_contents($jsonFile), true) : null;
            if (is_array($saved) && is_array($saved['interfaces'] ?? null)) {
                foreach ($saved['interfaces'] as &$row) {
                    if (($row['interface'] ?? null) === $data['interface']) {
                        $row['status'] = $data['status'];
                        $row['period'] = $data['status'] === 'Enable' ? (int) $data['period'] : 0;
                    }
                }
                unset($row);
                // Not fatal if unwritable - the background refresh catches up
                @file_put_contents($jsonFile, json_encode($saved, JSON_PRETTY_PRINT) . "\n");
            }
        }
        $this->runAnsibleAsync($getPlaybook, $hosts);

        $message = $data['status'] === 'Enable'
            ? "Keepalive enabled on {$data['interface']} ({$data['period']} s)"
            : "Keepalive disabled on {$data['interface']}";

        return $this->success([
            "message" => $message,
            "raw"     => $output,
        ]);
    }


    #------------------------------------------------------------
    #                    PORT PROTECT GROUP (SHOW)
    #------------------------------------------------------------
    /**
     * Playbooks of one feature on one switch run one at a time (flock). A
     * read can take ~12 s, so without this a background refresh started
     * before an Add/Delete could finish after it and save the old data.
     */
    private function lockedCommand(string $feature, string $hosts): string
    {
        $lock = "{$this->pluginPath}/tmp/" . basename($hosts, '.yml') . "_{$feature}.lock";

        return "source {$this->venv} && flock {$lock}";
    }

    private function runLocked(string $feature, string $playbook, string $hosts, array $extraVars = []): string
    {
        $extraVarsString = empty($extraVars) ? '' : " --extra-vars '" . json_encode($extraVars) . "'";

        return (string) shell_exec($this->lockedCommand($feature, $hosts) . " ansible-playbook -i {$hosts} {$playbook}{$extraVarsString} 2>&1");
    }

    /**
     * Background refresh of the given read playbooks, one after the other.
     * Skipped (flock -n) while another run holds the lock, so page loads
     * and Refresh clicks don't pile reads up in front of an Add/Delete.
     */
    private function refreshLockedAsync(string $feature, string $hosts, array $playbooks): void
    {
        $runs = implode('; ', array_map(fn ($p) => "ansible-playbook -i {$hosts} {$p}", $playbooks));
        $command = str_replace(' flock ', ' flock -n ', $this->lockedCommand($feature, $hosts));

        shell_exec("{$command} sh -c " . escapeshellarg($runs) . " > /dev/null 2>&1 &");
    }

    /**
     * Protect groups (`port-protected <id>`) from getportprotectgroup.yml
     * and each port's group (`switchport protected <id>`) from
     * getportprotectconfiguration.yml. Port names are the switch's short
     * form (g0/1, tg0/1).
     */
    public function getportprotect($hostname)
    {
        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $groupPlaybook = $this->devicePlaybook('portprotectgroup/getportprotectgroup.yml', $hostname);
        $portPlaybook  = $this->devicePlaybook('portprotectgroup/getportprotectconfiguration.yml', $hostname);
        $groupFile = "{$this->pluginPath}/output/{$hostname}_portprotectgroup.yml";
        $portFile  = "{$this->pluginPath}/output/{$hostname}_portprotectconfiguration.yml";

        // Serve the last result straight away and refresh it in the
        // background, as Rate Limit does.
        if (file_exists($groupFile) && file_exists($portFile)) {
            $this->refreshLockedAsync('portprotect', $hosts, [$groupPlaybook, $portPlaybook]);

            return $this->success($this->readPortProtectFiles($groupFile, $portFile) + ["cached" => true]);
        }

        foreach ([$groupPlaybook, $portPlaybook] as $playbook) {
            $output = $this->runLocked('portprotect', $playbook, $hosts);
            if (stripos($output, 'FAILED!') !== false) {
                return $this->error($this->portProtectFailureReason($output, "Port Protect GET failed"), $output);
            }
        }

        return $this->success($this->readPortProtectFiles($groupFile, $portFile) + ["cached" => false]);
    }

    /** Both get playbooks write JSON: {"groups": [...]} and {"interfaces": [{interface, port_protect_group}]}. */
    private function readPortProtectFiles(string $groupFile, string $portFile): array
    {
        $groups = json_decode((string) @file_get_contents($groupFile), true);
        $ports  = json_decode((string) @file_get_contents($portFile), true);

        return [
            "groups"     => array_values(array_map('intval', $groups['groups'] ?? [])),
            "interfaces" => array_values(array_filter($ports['interfaces'] ?? [], 'is_array')),
        ];
    }

    /**
     * The port protect playbooks print the real reason to stderr
     * ("Port Protect Group error: ...") and only a generic message to stdout.
     */
    private function portProtectFailureReason(string $output, string $fallback): string
    {
        if (preg_match('/Port Protect Group error: (.+?)(?:\\\\n|"|$)/m', $output, $m)) {
            return stripcslashes($m[1]);
        }

        return $this->extractPortConfigFailureReason($output) ?: $fallback;
    }

    #------------------------------------------------------------
    #                    PORT PROTECT GROUP (SET / DELETE)
    #------------------------------------------------------------
    public function setportprotectgroup(Request $request, $hostname)
    {
        // One group (group_id) or several at once (group_ids, Batch Delete)
        $data = $request->validate([
            'operation'   => 'required|in:set,delete',
            'group_id'    => 'required_without:group_ids|integer|min:1|max:28',
            'group_ids'   => 'required_without:group_id|array|min:1',
            'group_ids.*' => 'integer|min:1|max:28|distinct',
        ]);

        $ids = array_map('intval', $data['group_ids'] ?? [$data['group_id']]);
        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $done = [];
        $failed = [];
        $raw = '';
        foreach ($ids as $id) {
            $output = $this->runLocked('portprotect',
                $this->devicePlaybook('portprotectgroup/setportprotectgroup.yml', $hostname),
                $hosts,
                ['operation' => $data['operation'], 'group_id' => $id]
            );
            $raw .= $output;

            if (stripos($output, 'FAILED!') !== false) {
                $failed[] = "Group {$id}: " . $this->portProtectFailureReason($output, "{$data['operation']} failed");
            } else {
                $done[] = $id;
            }
        }

        // Refresh the saved lists so the page reloads with the change.
        $this->runLocked('portprotect', $this->devicePlaybook('portprotectgroup/getportprotectgroup.yml', $hostname), $hosts);
        if ($data['operation'] === 'delete') {
            $this->runLocked('portprotect', $this->devicePlaybook('portprotectgroup/getportprotectconfiguration.yml', $hostname), $hosts);
        }

        $verb = $data['operation'] === 'set' ? 'created' : 'deleted';
        $doneText = $done ? "Port Protect Group " . implode(', ', $done) . " {$verb}." : '';

        if ($failed) {
            return $this->error(trim($doneText . ' ' . implode(' ', $failed)), $raw);
        }

        return $this->success([
            "message" => $doneText,
            "raw"     => $raw,
        ]);
    }

    #------------------------------------------------------------
    #                    PORT PROTECT GROUP (INTERFACE SET)
    #------------------------------------------------------------
    public function setportprotectinterface(Request $request, $hostname)
    {
        $data = $request->validate([
            // g0/1, tg0/1 - or tg0/0/1, wg0/0/1, cg0/0/1 on 100G switches
            'interface' => ['required', 'string', 'regex:/^((tg|g|ge|fe|e)\d+\/\d+|(tg|wg|cg)\d+\/\d+\/\d+)$/i'],
            'group_id'  => 'required|integer|min:1|max:28',
        ]);

        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $output = $this->runLocked('portprotect',
            $this->devicePlaybook('portprotectgroup/setportprotectconfiguration.yml', $hostname),
            $hosts,
            ['target_interface' => $data['interface'], 'group_id' => (int) $data['group_id']]
        );

        $this->runLocked('portprotect', $this->devicePlaybook('portprotectgroup/getportprotectconfiguration.yml', $hostname), $hosts);

        if (stripos($output, 'FAILED!') !== false) {
            return $this->error($this->portProtectFailureReason($output, "Port Protect Group assignment failed"), $output);
        }

        return $this->success([
            "message" => "{$data['interface']} added to Port Protect Group {$data['group_id']}",
            "raw"     => $output,
        ]);
    }


    #------------------------------------------------------------
    #                    PORT SECURITY (SHOW)
    #------------------------------------------------------------
    /**
     * Port security for all three tabs: each port's mode (Disable, static
     * Accept/Reject or Dynamic) from getstaticmacfiltrationmode.yml, static
     * MAC entries from getstaticmacfiltration.yml and IP-MAC bindings from
     * getipmacbinding.yml. Port names are the switch's short form (g0/1).
     */
    public function getportsecurity($hostname)
    {
        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $reads = $this->portSecurityReads($hostname);

        $is100g = $this->portSecurityIs100g($hostname);
        // 100G IP-MAC bindings are per VLAN - the page then asks for one
        $extra = ["ipmac_vlan" => $is100g];

        // Serve the last result straight away and refresh it in the
        // background, as Rate Limit does.
        if (count(array_filter(array_map('file_exists', $reads))) === count($reads)) {
            $this->refreshLockedAsync('portsecurity', $hosts, array_keys($reads));

            return $this->success($this->readPortSecurityFiles($reads, $is100g) + $extra + ["cached" => true]);
        }

        foreach (array_keys($reads) as $playbook) {
            $output = $this->runLocked('portsecurity', $playbook, $hosts);
            if (stripos($output, 'FAILED!') !== false) {
                return $this->error($this->portSecurityFailureReason($output, "Port Security GET failed"), $output);
            }
        }

        return $this->success($this->readPortSecurityFiles($reads, $is100g) + $extra + ["cached" => false]);
    }

    /** 100G switches use portsecurity/switchv1alphabridge/100g, where dynamic mode has its own playbook. */
    private function portSecurityIs100g(string $hostname): bool
    {
        return basename(dirname($this->devicePlaybook('portsecurity/getstaticmacfiltrationmode.yml', $hostname))) === '100g';
    }

    /** Read playbook => the file it writes (mode, static MAC, IP-MAC, then 100G's dynamic mode). */
    private function portSecurityReads(string $hostname): array
    {
        $out = "{$this->pluginPath}/output/{$hostname}";

        $reads = [
            $this->devicePlaybook('portsecurity/getstaticmacfiltrationmode.yml', $hostname) => "{$out}_staticmacfiltrationmode.yml",
            $this->devicePlaybook('portsecurity/getstaticmacfiltration.yml', $hostname)     => "{$out}_staticmacfiltration.yml",
            $this->devicePlaybook('portsecurity/getipmacbinding.yml', $hostname)            => "{$out}_ipmacbinding.yml",
        ];
        if ($this->portSecurityIs100g($hostname)) {
            $reads[$this->devicePlaybook('portsecurity/getdynamicmacfiltrationmode.yml', $hostname)] = "{$out}_dynamicmacfiltrationmode.yml";
        }

        return $reads;
    }

    /** "AA:BB:CC:DD:EE:FF", "aabb.ccdd.eeff" or "aabbccddeeff" -> "aabb.ccdd.eeff", as the page shows MACs. */
    private function portSecurityDottedMac(string $mac): string
    {
        $hex = strtolower(preg_replace('/[^0-9a-f]/i', '', $mac));

        return strlen($hex) === 12 ? implode('.', str_split($hex, 4)) : strtolower($mac);
    }

    /** "AA:BB:CC:DD:EE:FF" / "AA-BB-..." -> "aabb.ccdd.eeff"; aabb.ccdd.eeff and aabbccddeeff are passed on as before. */
    private function portSecurityInputMac(string $mac): string
    {
        return preg_match('/^([0-9a-f]{2}[:-]){5}[0-9a-f]{2}$/i', $mac) ? $this->portSecurityDottedMac($mac) : strtolower($mac);
    }

    /**
     * The 100G get playbooks write YAML (or JSON) with their own keys:
     *   static_mac_filtration: [{interface, static_mac_filtration_mode: Disable|Accept|Reject}]
     *   dynamic_mac_filtration: [{interface, mode: enable|disable, max_mac_address}]
     *   static_mac_filtration: [{interface, static_mac_addresses: [...]}]
     *   ipmac_bindings: [{interface, vlan, ip_address, mac_address}]
     * Turned into the same ports / static_macs / ip_mac the 1G files give.
     */
    private function readPortSecurity100gFiles(array $reads): array
    {
        [$modeFile, $staticFile, $ipMacFile, $dynamicFile] = array_values($reads);
        $read = fn ($file) => $this->parseYamlSafely($file) ?? [];

        $dynamic = [];
        foreach ($read($dynamicFile)['dynamic_mac_filtration'] ?? [] as $row) {
            if (strtolower((string) ($row['mode'] ?? '')) === 'enable') {
                $dynamic[strtolower((string) $row['interface'])] = $row['max_mac_address'] ?? null;
            }
        }

        $ports = [];
        foreach ($read($modeFile)['static_mac_filtration'] ?? [] as $row) {
            $port = strtolower((string) ($row['interface'] ?? ''));
            $isDynamic = array_key_exists($port, $dynamic);
            $ports[] = [
                'interface'       => $port,
                'mode'            => $isDynamic ? 'Dynamic' : ($row['static_mac_filtration_mode'] ?? 'Disable'),
                'dynamic_maximum' => $isDynamic ? $dynamic[$port] : null,
            ];
        }

        $staticMacs = [];
        foreach ($read($staticFile)['static_mac_filtration'] ?? [] as $row) {
            foreach ($row['static_mac_addresses'] ?? [] as $mac) {
                $staticMacs[] = [
                    'interface'   => strtolower((string) $row['interface']),
                    'mac_address' => $this->portSecurityDottedMac((string) $mac),
                ];
            }
        }

        $ipMac = [];
        foreach ($read($ipMacFile)['ipmac_bindings'] ?? [] as $row) {
            $ipMac[] = [
                'interface'   => strtolower((string) ($row['interface'] ?? '')),
                'vlan'        => $row['vlan'] ?? null,
                'ip_address'  => $row['ip_address'] ?? '',
                'mac_address' => $this->portSecurityDottedMac((string) ($row['mac_address'] ?? '')),
            ];
        }

        return ["ports" => $ports, "static_macs" => $staticMacs, "ip_mac" => $ipMac];
    }

    private function readPortSecurityFiles(array $reads, bool $is100g = false): array
    {
        if ($is100g) {
            return $this->readPortSecurity100gFiles($reads);
        }

        [$modeFile, $staticFile, $ipMacFile] = array_values($reads);
        $json = fn ($file) => json_decode((string) @file_get_contents($file), true) ?: [];

        $ports = [];
        foreach ($json($modeFile)['interfaces'] ?? [] as $row) {
            $ports[] = [
                'interface'       => $this->shortPortMirrorName((string) ($row['interface'] ?? '')),
                'mode'            => $row['mode'] ?? 'Disable',
                'dynamic_maximum' => $row['dynamic_maximum'] ?? null,
            ];
        }

        $staticMacs = [];
        foreach ($json($staticFile)['bindings'] ?? [] as $row) {
            $staticMacs[] = [
                'interface'   => $this->shortPortMirrorName((string) ($row['normalized_interface'] ?? $row['interface'] ?? '')),
                'mac_address' => $row['mac_address'] ?? '',
            ];
        }

        $ipMac = [];
        foreach ($json($ipMacFile)['bindings'] ?? [] as $row) {
            $ipMac[] = [
                'interface'   => $this->shortPortMirrorName((string) ($row['interface'] ?? '')),
                'ip_address'  => $row['ip_address'] ?? '',
                'mac_address' => $row['mac_address'] ?? '',
            ];
        }

        return ["ports" => $ports, "static_macs" => $staticMacs, "ip_mac" => $ipMac];
    }

    /**
     * The port security playbooks report failures in different places: a
     * JSON `errors`/`error` list on stdout, or a line on stderr
     * ("Static MAC Filtration error: ...", "ERROR: ...").
     */
    private function portSecurityFailureReason(string $output, string $fallback): string
    {
        if (!preg_match('/FAILED!\s*=>\s*(\{.*)/s', $output, $m)) {
            return $fallback;
        }

        for ($len = strlen($m[1]); $len > 0; $len--) {
            if ($m[1][$len - 1] !== '}') {
                continue;
            }

            $decoded = json_decode(substr($m[1], 0, $len), true);
            if (!is_array($decoded)) {
                continue;
            }

            $report = json_decode((string) ($decoded['stdout'] ?? ''), true);
            $errors = $report['errors'] ?? $report['error'] ?? null;
            // 100G static MAC SET: {"status": "FAILED", "message": "..."}
            if ($errors === null && strtoupper((string) ($report['status'] ?? '')) === 'FAILED') {
                $errors = $report['message'] ?? null;
            }
            if (is_array($errors) && $errors) {
                return (string) end($errors);
            }
            if (is_string($errors) && $errors !== '') {
                return $errors;
            }

            foreach (array_reverse(explode("\n", (string) ($decoded['stderr'] ?? ''))) as $line) {
                if (preg_match('/(?:error|ERROR):\s*(.+)$/', $line, $e)) {
                    return trim($e[1]);
                }
            }

            return trim((string) ($decoded['msg'] ?? '')) ?: $fallback;
        }

        return $fallback;
    }

    #------------------------------------------------------------
    #                    PORT SECURITY MODE (SET)
    #------------------------------------------------------------
    public function setportsecuritymode(Request $request, $hostname)
    {
        if ($this->portSecurityIs100g($hostname)) {
            return $this->setPortSecurityMode100g($request, $hostname);
        }

        $data = $request->validate([
            'interface'       => ['required', 'string', 'regex:/^t?g\d+\/\d+$/i'],
            'mode'            => 'required|in:Disable,Accept,Reject,Dynamic',
            'dynamic_maximum' => 'required_if:mode,Dynamic|nullable|integer|min:1|max:2048',
        ]);

        $dir = "{$this->pluginPath}/playbooks/portsecurity";
        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";

        // target_interface is always sent: without it the static playbook
        // changes every port.
        if ($data['mode'] === 'Dynamic') {
            $output = $this->runLocked('portsecurity', "{$dir}/setdynamicmacfiltrationmode.yml", $hosts, [
                'mode'             => 'enable',
                'target_interface' => $data['interface'],
                'max_mac_address'  => (int) $data['dynamic_maximum'],
            ]);
        } else {
            $output = $this->runLocked('portsecurity', "{$dir}/setstaticmacfiltrationmode.yml", $hosts, [
                'mode'             => strtolower($data['mode']),
                'target_interface' => $data['interface'],
            ]);
        }

        $this->runLocked('portsecurity', "{$dir}/getstaticmacfiltrationmode.yml", $hosts);

        if (stripos($output, 'FAILED!') !== false) {
            return $this->error($this->portSecurityFailureReason($output, "Port Security mode change failed"), $output);
        }

        $label = match ($data['mode']) {
            'Accept'  => 'Static Accept',
            'Reject'  => 'Static Reject',
            'Dynamic' => "Dynamic (maximum {$data['dynamic_maximum']} MAC)",
            default   => 'Disable',
        };

        return $this->success([
            "message" => "Port Security on {$data['interface']} set to {$label}",
            "raw"     => $output,
        ]);
    }

    /**
     * 100G: Accept/Reject use setstaticmacfiltrationmode.yml, Dynamic uses
     * setdynamicmacfiltrationmode.yml, and Disable uses the dynamic one's
     * disable ("no switchport port-security mode"), which turns off a static
     * or a dynamic mode alike.
     */
    private function setPortSecurityMode100g(Request $request, string $hostname)
    {
        $data = $request->validate([
            'interface'       => ['required', 'string', 'regex:#^(tg|wg|cg)\d+/\d+/\d+$#i'],
            'mode'            => 'required|in:Disable,Accept,Reject,Dynamic',
            'dynamic_maximum' => 'required_if:mode,Dynamic|nullable|integer|min:1|max:2048',
        ]);

        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $port = strtolower($data['interface']);

        if ($data['mode'] === 'Accept' || $data['mode'] === 'Reject') {
            $output = $this->runLocked('portsecurity', $this->devicePlaybook('portsecurity/setstaticmacfiltrationmode.yml', $hostname), $hosts, [
                'interface' => $port,
                'mode'      => strtolower($data['mode']),
            ]);
        } else {
            $vars = ['mode' => $data['mode'] === 'Dynamic' ? 'enable' : 'disable', 'target_interface' => $port];
            if ($data['mode'] === 'Dynamic') {
                $vars['max_mac_address'] = (int) $data['dynamic_maximum'];
            }
            $output = $this->runLocked('portsecurity', $this->devicePlaybook('portsecurity/setdynamicmacfiltrationmode.yml', $hostname), $hosts, $vars);
        }

        // A mode change can move a port between the static and dynamic lists
        $this->runLocked('portsecurity', $this->devicePlaybook('portsecurity/getstaticmacfiltrationmode.yml', $hostname), $hosts);
        $this->runLocked('portsecurity', $this->devicePlaybook('portsecurity/getdynamicmacfiltrationmode.yml', $hostname), $hosts);

        if (stripos($output, 'FAILED!') !== false) {
            return $this->error($this->portSecurityFailureReason($output, "Port Security mode change failed"), $output);
        }

        $label = match ($data['mode']) {
            'Accept'  => 'Static Accept',
            'Reject'  => 'Static Reject',
            'Dynamic' => "Dynamic (maximum {$data['dynamic_maximum']} MAC)",
            default   => 'Disable',
        };

        return $this->success([
            "message" => "Port Security on {$port} set to {$label}",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #                    STATIC MAC FILTRATION (SET / DELETE)
    #------------------------------------------------------------
    public function setportsecuritystaticmac(Request $request, $hostname)
    {
        $is100g = $this->portSecurityIs100g($hostname);

        $data = $request->validate([
            'operation'   => 'required|in:set,delete',
            'interface'   => ['required', 'string', $is100g ? 'regex:#^(tg|wg|cg)\d+/\d+/\d+$#i' : 'regex:/^t?g\d+\/\d+$/i'],
            'mac_address' => ['required', 'string', 'regex:/^([0-9a-f]{4}\.[0-9a-f]{4}\.[0-9a-f]{4}|[0-9a-f]{12}|([0-9a-f]{2}[:-]){5}[0-9a-f]{2})$/i'],
        ]);

        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";

        if ($is100g) {
            // The 100G playbook takes add/delete and only AA:BB:CC:DD:EE:FF
            $hex = strtolower(preg_replace('/[^0-9a-f]/i', '', $data['mac_address']));
            $vars = [
                'interface'   => strtolower($data['interface']),
                'mac_address' => implode(':', str_split($hex, 2)),
                'action'      => $data['operation'] === 'set' ? 'add' : 'delete',
            ];
        } else {
            $vars = [
                'operation'        => $data['operation'],
                'target_interface' => $data['interface'],
                'mac_address'      => $this->portSecurityInputMac($data['mac_address']),
            ];
        }

        $output = $this->runLocked('portsecurity', $this->devicePlaybook('portsecurity/setstaticmacfiltration.yml', $hostname), $hosts, $vars);

        $this->runLocked('portsecurity', $this->devicePlaybook('portsecurity/getstaticmacfiltration.yml', $hostname), $hosts);

        if (stripos($output, 'FAILED!') !== false) {
            return $this->error($this->portSecurityFailureReason($output, "Static MAC Filtration {$data['operation']} failed"), $output);
        }

        return $this->success([
            "message" => $data['operation'] === 'set'
                ? "Static MAC {$data['mac_address']} added on {$data['interface']}"
                : "Static MAC {$data['mac_address']} deleted from {$data['interface']}",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #                    IP-MAC BINDING (SET / DELETE)
    #------------------------------------------------------------
    public function setportsecurityipmac(Request $request, $hostname)
    {
        $is100g = $this->portSecurityIs100g($hostname);

        $data = $request->validate([
            'operation'   => 'required|in:set,delete',
            'interface'   => ['required', 'string', $is100g ? 'regex:#^(tg|wg|cg)\d+/\d+/\d+$#i' : 'regex:/^t?g\d+\/\d+$/i'],
            'ip_address'  => 'required|ipv4',
            'mac_address' => ['required', 'string', 'regex:/^([0-9a-f]{4}\.[0-9a-f]{4}\.[0-9a-f]{4}|[0-9a-f]{12}|([0-9a-f]{2}[:-]){5}[0-9a-f]{2})$/i'],
            // 100G binds per VLAN
            'vlan'        => $is100g ? 'required|integer|min:1|max:4094' : 'nullable',
        ]);

        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $vars = $is100g
            ? [
                'operation'   => $data['operation'],
                'interface'   => strtolower($data['interface']),
                'vlan'        => (int) $data['vlan'],
                'ip_address'  => $data['ip_address'],
                // The 100G switch only accepts AA:BB:CC:DD:EE:FF
                'mac_address' => strtoupper(implode(':', str_split(preg_replace('/[^0-9a-f]/i', '', $data['mac_address']), 2))),
            ]
            : [
                'operation'   => $data['operation'],
                'port'        => $data['interface'],
                'ip_address'  => $data['ip_address'],
                'mac_address' => $this->portSecurityInputMac($data['mac_address']),
            ];

        $output = $this->runLocked('portsecurity', $this->devicePlaybook('portsecurity/setipmacbinding.yml', $hostname), $hosts, $vars);

        $this->runLocked('portsecurity', $this->devicePlaybook('portsecurity/getipmacbinding.yml', $hostname), $hosts);

        if (stripos($output, 'FAILED!') !== false) {
            return $this->error($this->portSecurityFailureReason($output, "IP-MAC Binding {$data['operation']} failed"), $output);
        }

        return $this->success([
            "message" => $data['operation'] === 'set'
                ? "IP-MAC Binding {$data['ip_address']} / {$data['mac_address']} added on {$data['interface']}"
                : "IP-MAC Binding {$data['ip_address']} / {$data['mac_address']} deleted from {$data['interface']}",
            "raw"     => $output,
        ]);
    }


    #------------------------------------------------------------
    #                    GVRP INTERFACE (SHOW)
    #------------------------------------------------------------
    public function getgvrp($hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $ports = $this->getEligibleGvrpPorts($hostname);
        if (empty($ports)) {
            return $this->error("No GigaEthernet/TGigaEthernet ports found for this device in Telequill");
        }

        $playbook = "{$this->pluginPath}/playbooks/gvrp/gvrp_interface_config_show.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_gvrp_interface_config_show.yml";
        $extraVars = ['interfaces' => implode(',', $ports)];

        // Same cache-then-refresh-in-background pattern as Rate Limit - serve
        // the last known result immediately, kick off a fresh SSH fetch for
        // next time instead of making every page load wait on a live round-trip.
        if (file_exists($yamlFile)) {
            $cached = yaml_parse_file($yamlFile);
            $entries = $this->formatGvrpEntries($cached);

            $this->runAnsibleAsync($playbook, $hosts, $extraVars);

            return $this->success([
                "ports"   => $ports,
                "entries" => $entries,
                "cached"  => true,
            ]);
        }

        $output = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        if (!file_exists($yamlFile)) {
            return $this->error("GVRP output file not found", $output);
        }

        $data = yaml_parse_file($yamlFile);
        $entries = $this->formatGvrpEntries($data);

        return $this->success([
            "ports"   => $ports,
            "entries" => $entries,
            "cached"  => false,
        ]);
    }

    /**
     * All of this device's GigaEthernet/TGigaEthernet port names, straight
     * from LibreNMS's own `ports` table - same convention as Rate Limit.
     */
    private function getEligibleGvrpPorts(string $hostname): array
    {
        $device = Device::where('hostname', $hostname)->first();
        if (!$device) {
            return [];
        }

        return $device->ports()
            ->pluck('ifName')
            ->filter(fn ($name) => is_string($name) && preg_match('/^(GigaEthernet|TGigaEthernet)/i', $name))
            ->values()
            ->all();
    }

    /**
     * Normalize gvrp_interface_config_show.yml's `gvrp_entries` list (each a
     * {port, status} dict) into a port-name-keyed status map.
     */
    private function formatGvrpEntries(?array $data): array
    {
        if (!is_array($data) || empty($data['gvrp_entries']) || !is_array($data['gvrp_entries'])) {
            return [];
        }

        $entries = [];
        foreach ($data['gvrp_entries'] as $row) {
            if (!is_array($row) || empty($row['port'])) {
                continue;
            }

            $entries[$row['port']] = $row['status'] ?? 'Enable';
        }

        return $entries;
    }

    #------------------------------------------------------------
    #                    GVRP INTERFACE (SET)
    #------------------------------------------------------------
    public function setgvrp(Request $request, $hostname)
    {
        $data = $request->validate([
            'interface'   => 'required|string',
            'gvrp_status' => 'required|in:Enable,Disable',
        ]);

        $playbook = "{$this->pluginPath}/playbooks/gvrp/gvrp_interface_config_set.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $output = $this->runAnsiblejs($playbook, $hosts, [
            'interface'   => $data['interface'],
            'gvrp_status' => $data['gvrp_status'],
        ]);

        // Refresh the GET cache synchronously so the table the frontend
        // reloads right after this call already reflects the change,
        // instead of showing stale data until the next background refresh.
        $ports = $this->getEligibleGvrpPorts($hostname);
        if (!empty($ports)) {
            $this->runAnsiblejs(
                "{$this->pluginPath}/playbooks/gvrp/gvrp_interface_config_show.yml",
                $hosts,
                ['interfaces' => implode(',', $ports)]
            );
        }

        if (stripos($output, 'FAILED!') !== false || stripos($output, '"status": "failed"') !== false) {
            $reason = $this->extractPortConfigFailureReason($output);
            return $this->error($reason ?: "GVRP SET failed", $output);
        }

        return $this->success([
            "message" => "GVRP configuration updated for {$data['interface']}",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #                    GVRP GLOBAL (SHOW)
    #------------------------------------------------------------
    public function getgvrpglobal($hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $playbook = "{$this->pluginPath}/playbooks/gvrp/gvrp_global_details.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_gvrp_global_details.yml";

        if (file_exists($yamlFile)) {
            $cached = yaml_parse_file($yamlFile);

            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "gvrp_global"  => $cached['gvrp_global_configuration'] ?? null,
                "dynamic_vlan" => $cached['dynamic_vlan_pruning'] ?? null,
                "cached"       => true,
            ]);
        }

        $output = $this->runAnsiblejs($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("GVRP global output file not found", $output);
        }

        $data = yaml_parse_file($yamlFile);

        return $this->success([
            "gvrp_global"  => $data['gvrp_global_configuration'] ?? null,
            "dynamic_vlan" => $data['dynamic_vlan_pruning'] ?? null,
            "cached"       => false,
        ]);
    }

    #------------------------------------------------------------
    #                    GVRP GLOBAL (SET)
    #------------------------------------------------------------
    public function setgvrpglobal(Request $request, $hostname)
    {
        // The global_config playbook asserts BOTH vars are present and
        // explicitly 'enable'/'disable' (lowercase) - unlike the interface
        // set playbook's Enable/Disable, so both must always be sent
        // together even when the user only meant to change one.
        $data = $request->validate([
            'gvrp_global'  => 'required|in:enable,disable',
            'dynamic_vlan' => 'required|in:enable,disable',
        ]);

        $playbook = "{$this->pluginPath}/playbooks/gvrp/gvrp_global_config.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $output = $this->runAnsiblejs($playbook, $hosts, [
            'gvrp_global'  => $data['gvrp_global'],
            'dynamic_vlan' => $data['dynamic_vlan'],
        ]);

        // Refresh the GET cache synchronously.
        $this->runAnsiblejs("{$this->pluginPath}/playbooks/gvrp/gvrp_global_details.yml", $hosts);

        if (stripos($output, 'FAILED!') !== false || stripos($output, '"status": "failed"') !== false) {
            $reason = $this->extractPortConfigFailureReason($output);
            return $this->error($reason ?: "GVRP Global SET failed", $output);
        }

        return $this->success([
            "message" => "Global GVRP configuration updated",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #                    GET PDP (GLOBAL, live)
    #------------------------------------------------------------
    // getpdp.yml now does a genuine "show running-config" SSH read (it
    // didn't used to - the device had no way to report PDP state back
    // through this playbook, so this used to serve a self-written
    // "last applied" cache instead).
    //
    // If an output file already exists from a previous read, serve it
    // immediately and kick off a live refresh in the background, same as
    // Rate Limit/GVRP - the earlier all-synchronous version made every
    // tab open/apply wait a full SSH round trip even when a perfectly
    // good recent value was already sitting on disk. The frontend follows
    // up with a "peek" request (below) once the background refresh has
    // had time to finish, so the page still ends up showing the true
    // live value without the user needing to notice and click Refresh.
    public function getpdp(Request $request, $hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $playbook = "{$this->pluginPath}/playbooks/pdp/getpdp.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_pdp.yml";

        // "peek": just re-read whatever is currently on disk - never runs
        // ansible itself. Used by the frontend's automatic follow-up
        // request after it already triggered a background refresh below,
        // so reopening/polling the tab doesn't stack up extra SSH runs.
        if ($request->boolean('peek')) {
            if (!file_exists($yamlFile)) {
                return $this->error("PDP output file not found", null);
            }

            $data = yaml_parse_file($yamlFile);

            return $this->success([
                "found"  => true,
                "pdp"    => $this->formatPdpGlobal($data),
                "cached" => false,
            ]);
        }

        if (file_exists($yamlFile)) {
            $cached = yaml_parse_file($yamlFile);

            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "found"  => true,
                "pdp"    => $this->formatPdpGlobal($cached),
                "cached" => true,
            ]);
        }

        $output = $this->runAnsiblejs($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("PDP output file not found", $output);
        }

        $data = yaml_parse_file($yamlFile);

        return $this->success([
            "found"  => true,
            "pdp"    => $this->formatPdpGlobal($data),
            "cached" => false,
        ]);
    }

    /**
     * getpdp.yml reports pdp_state as "Open"/"Close" - lowercase it to
     * match the <select> values (open/close) the blade already uses.
     */
    private function formatPdpGlobal(?array $data): ?array
    {
        if (!is_array($data)) {
            return null;
        }

        return [
            'pdp_state'   => strtolower($data['pdp_state'] ?? 'close'),
            'holdtime'    => $data['holdtime'] ?? null,
            'tx_interval' => $data['tx_interval'] ?? null,
            'version'     => $data['version'] ?? null,
        ];
    }

    #------------------------------------------------------------
    #                    SET PDP (GLOBAL)
    #------------------------------------------------------------
    public function setpdp(Request $request, $hostname)
    {
        $rules = [
            'pdp_state' => 'required|string|in:open,close,Open,Close',
        ];

        if (strtolower((string) $request->input('pdp_state')) === 'open') {
            $rules['holdtime'] = 'required|integer|min:10|max:255';
            $rules['tx_interval'] = 'required|integer|min:5|max:254';
            $rules['version'] = 'required|string|in:Version1,Version2,version1,version2,1,2';
        }

        $data = $request->validate($rules);

        $playbook = "{$this->pluginPath}/playbooks/pdp/setpdp.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        // setpdp.yml's assert requires exactly "Open"/"Close" - the
        // frontend's <select> sends lowercase values (to match what
        // formatPdpGlobal() shows on GET), so normalize case here rather
        // than forwarding whatever the client sent as-is.
        $extraVars = array_filter([
            'pdp_state'   => ucfirst(strtolower($data['pdp_state'])),
            'holdtime'    => $data['holdtime'] ?? null,
            'tx_interval' => $data['tx_interval'] ?? null,
            'version'     => $data['version'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        $output = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        // The script prints exactly "SUCCESS" on success and
        // "PDP CONFIGURATION FAILED" (plus a reason) on any failure -
        // both validation failures and CLI errors go through this path.
        if (stripos($output, 'PDP CONFIGURATION FAILED') !== false || stripos($output, 'SUCCESS') === false) {
            return $this->error("PDP configuration failed", $output);
        }

        // Refresh the GET cache synchronously so the form the frontend
        // reloads right after this call already reflects the change.
        $this->runAnsiblejs("{$this->pluginPath}/playbooks/pdp/getpdp.yml", $hosts);

        return $this->success([
            "message" => "PDP configuration updated successfully",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #                    GET PDP (INTERFACE)
    #------------------------------------------------------------
    public function getpdpinterface($hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $playbook = "{$this->pluginPath}/playbooks/pdp/getpdpinterfaceconfi.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_pdp_interface_get.yml";

        // Always fetch live - a stale-first cache confused the GUI into
        // showing old data with no visible indication it was out of date
        // (same issue fixed for the global PDP settings tab).
        $output = $this->runAnsiblejs($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("PDP interface output file not found", $output);
        }

        $data = yaml_parse_file($yamlFile);
        $entries = $this->formatPdpInterfaceEntries($data);

        return $this->success([
            "entries" => $entries,
            "cached"  => false,
        ]);
    }

    /**
     * Normalize getpdpinterfaceconfi.yml's `pdp_interfaces` list (each a
     * {interface, status} dict) into an interface-name-keyed status map.
     */
    private function formatPdpInterfaceEntries(?array $data): array
    {
        if (!is_array($data) || empty($data['pdp_interfaces']) || !is_array($data['pdp_interfaces'])) {
            return [];
        }

        $entries = [];
        foreach ($data['pdp_interfaces'] as $row) {
            if (!is_array($row) || empty($row['interface'])) {
                continue;
            }

            $entries[$row['interface']] = $row['status'] ?? 'Enable';
        }

        return $entries;
    }

    #------------------------------------------------------------
    #                    SET PDP (INTERFACE)
    #------------------------------------------------------------
    public function setpdpinterface(Request $request, $hostname)
    {
        $data = $request->validate([
            'interface' => 'required|string',
            'status'    => 'required|in:Enable,Disable',
        ]);

        $playbook = "{$this->pluginPath}/playbooks/pdp/setpdpinterfaceconfi.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_pdp_interface.yml";

        $output = $this->runAnsiblejs($playbook, $hosts, [
            'interface' => $data['interface'],
            'status'    => $data['status'],
        ]);

        // Refresh the GET cache synchronously so the table the frontend
        // reloads right after this call already reflects the change.
        $this->runAnsiblejs(
            "{$this->pluginPath}/playbooks/pdp/getpdpinterfaceconfi.yml",
            $hosts
        );

        // Unlike the other SET playbooks, this one's own script prints
        // "SUCCESS" without a task that echoes it to the ansible-playbook
        // console output, so that text is never visible in $output at
        // default verbosity - check the structured result it wrote to
        // disk (result: SUCCESS|FAILED) instead of string-matching $output.
        $result = file_exists($yamlFile) ? yaml_parse_file($yamlFile) : null;
        if (!is_array($result) || ($result['result'] ?? null) !== 'SUCCESS') {
            return $this->error("PDP interface configuration failed", $output);
        }

        return $this->success([
            "message" => "PDP configuration updated for {$data['interface']}",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #                    GET DDM (GLOBAL)
    #------------------------------------------------------------
    // Serve the last-known output file immediately if one exists and
    // refresh live in the background - same cache-then-background-refresh
    // pattern as PDP's global tab, with a "peek" mode the frontend uses to
    // silently pick up the refreshed value without re-triggering ansible.
    public function getddm(Request $request, $hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $playbook = "{$this->pluginPath}/playbooks/ddm/ddm_show.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_ddm_show.yml";

        if ($request->boolean('peek')) {
            if (!file_exists($yamlFile)) {
                return $this->error("DDM output file not found", null);
            }

            $data = yaml_parse_file($yamlFile);

            return $this->success([
                "found"  => true,
                "ddm"    => $this->formatDdmGlobal($data),
                "cached" => false,
            ]);
        }

        if (file_exists($yamlFile)) {
            $cached = yaml_parse_file($yamlFile);

            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "found"  => true,
                "ddm"    => $this->formatDdmGlobal($cached),
                "cached" => true,
            ]);
        }

        $output = $this->runAnsiblejs($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("DDM output file not found", $output);
        }

        $data = yaml_parse_file($yamlFile);

        return $this->success([
            "found"  => true,
            "ddm"    => $this->formatDdmGlobal($data),
            "cached" => false,
        ]);
    }

    /**
     * ddm_show.yml reports ddm_status as "Enable"/"Disable" - lowercase it
     * to match the <select> values used on the frontend.
     */
    private function formatDdmGlobal(?array $data): ?array
    {
        if (!is_array($data)) {
            return null;
        }

        return [
            'ddm_status' => strtolower($data['ddm_status'] ?? 'enable') === 'disable' ? 'disable' : 'enable',
        ];
    }

    #------------------------------------------------------------
    #                    SET DDM (GLOBAL)
    #------------------------------------------------------------
    public function setddm(Request $request, $hostname)
    {
        $data = $request->validate([
            'ddm_status' => 'required|string|in:enable,disable,Enable,Disable',
        ]);

        $playbook = "{$this->pluginPath}/playbooks/ddm/ddm_set.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        // ddm_set.yml itself accepts either case, but normalize anyway to
        // stay consistent with the PDP state fix (a lowercase <select>
        // value forwarded as-is elsewhere has caused a live failure before).
        $output = $this->runAnsiblejs($playbook, $hosts, [
            'ddm_status' => ucfirst(strtolower($data['ddm_status'])),
        ]);

        // ddm_set.yml fails the whole play via ansible.builtin.fail on any
        // error, which prints "fatal: [...]: FAILED! => {...}" to console.
        if (stripos($output, 'FAILED!') !== false) {
            return $this->error("DDM configuration failed", $output);
        }

        // Refresh the GET cache synchronously so the form the frontend
        // reloads right after this call already reflects the change.
        $this->runAnsiblejs("{$this->pluginPath}/playbooks/ddm/ddm_show.yml", $hosts);

        return $this->success([
            "message" => "DDM configuration updated successfully",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #              GET INTERFACE VLAN ATTRIBUTE
    #------------------------------------------------------------
    public function getinterfacevlanattribute($hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $playbook = "{$this->pluginPath}/playbooks/vlan/getinterfacevlanattribute.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_interface_vlan_attribute.yml";

        // Serve the last-known list immediately (if any) and refresh live
        // in the background - same cache-then-background-refresh pattern
        // used for GVRP/Rate Limit's per-port tables.
        if (file_exists($yamlFile)) {
            $cached = $this->parseYamlSafely($yamlFile);

            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "entries" => is_array($cached['interface_vlan_attribute'] ?? null) ? $cached['interface_vlan_attribute'] : [],
                "cached"  => true,
            ]);
        }

        $output = $this->runAnsiblejs($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("Interface VLAN attribute output file not found", $output);
        }

        $data = $this->parseYamlSafely($yamlFile);

        return $this->success([
            "entries" => is_array($data['interface_vlan_attribute'] ?? null) ? $data['interface_vlan_attribute'] : [],
            "cached"  => false,
        ]);
    }

    #------------------------------------------------------------
    #              SET INTERFACE VLAN ATTRIBUTE
    #------------------------------------------------------------
    public function setinterfacevlanattribute(Request $request, $hostname)
    {
        $data = $request->validate([
            'interface'            => 'required|string',
            'pvid'                 => 'required|integer|min:1|max:4094',
            'mode'                 => 'required|string|in:Access,Trunk,access,trunk',
            'vlan_allowed_range'   => 'required|string',
            'vlan_untagged_range'  => 'required|string',
            'vlan_allowed_add'     => 'nullable|string',
            'vlan_allowed_remove'  => 'nullable|string',
            'vlan_untagged_add'    => 'nullable|string',
            'vlan_untagged_remove' => 'nullable|string',
        ]);

        $playbook = "{$this->pluginPath}/playbooks/vlan/setinterfacevlanattribute.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $extraVars = array_filter([
            'interface'            => $data['interface'],
            'pvid'                 => $data['pvid'],
            'mode'                 => ucfirst(strtolower($data['mode'])),
            'vlan_allowed_range'   => $data['vlan_allowed_range'],
            'vlan_untagged_range'  => $data['vlan_untagged_range'],
            'vlan_allowed_add'     => $data['vlan_allowed_add'] ?? null,
            'vlan_allowed_remove'  => $data['vlan_allowed_remove'] ?? null,
            'vlan_untagged_add'    => $data['vlan_untagged_add'] ?? null,
            'vlan_untagged_remove' => $data['vlan_untagged_remove'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        $output = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        if (stripos($output, 'FAILED!') !== false) {
            return $this->error("Interface VLAN attribute configuration failed", $output);
        }

        // setinterfacevlanattribute.yml overwrites the SAME output file
        // getinterfacevlanattribute.yml reads from, but with only this one
        // interface's set-result - refresh the full list synchronously so
        // the table the frontend reloads right after this call reflects
        // every interface again instead of a single clobbered row.
        $this->runAnsiblejs("{$this->pluginPath}/playbooks/vlan/getinterfacevlanattribute.yml", $hosts);

        return $this->success([
            "message" => "Interface VLAN attribute updated for {$data['interface']}",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #                    EDIT VLAN CONFIGURATION
    #------------------------------------------------------------
    // editvlanconfiguration.yml assigns a VLAN (id + name) to a specific
    // interface with PVID/Mode/Untagged/Allowed in one combined operation -
    // distinct from setinterfacevlanattribute.yml (Interface VLAN Attribute
    // tab), which edits per-interface VLAN settings without touching the
    // VLAN's own name. Used by the VLAN Configuration tab's per-row Edit.
    public function editvlanconfiguration(Request $request, $hostname)
    {
        $data = $request->validate([
            'vlan_id'   => 'required|integer|min:1|max:4094',
            'vlan_name' => 'required|string|max:32',
            'interface' => 'required|string',
            'pvid'      => 'required|integer|min:1|max:4094',
            'mode'      => 'required|string|in:Access,Trunk,access,trunk',
            'untagged'  => 'required_if:mode,Trunk,trunk|nullable|string|in:Yes,No,yes,no',
            'allowed'   => 'required_if:mode,Trunk,trunk|nullable|string|in:Yes,No,yes,no',
        ]);

        $playbook = "{$this->pluginPath}/playbooks/vlan/editvlanconfiguration.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_vlan_edit.yml";

        $mode = ucfirst(strtolower($data['mode']));

        $extraVars = [
            'vlan_id'   => $data['vlan_id'],
            'vlan_name' => $data['vlan_name'],
            'interface' => $data['interface'],
            'pvid'      => $data['pvid'],
            'mode'      => $mode,
        ];

        if ($mode === 'Trunk') {
            $extraVars['untagged'] = ucfirst(strtolower($data['untagged']));
            $extraVars['allowed']  = ucfirst(strtolower($data['allowed']));
        }

        $output = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        // editvlanconfiguration.yml writes {device_ip, status} with status
        // as the uppercase literal SUCCESS/FAILED (not the lowercase
        // "success" convention used elsewhere in this controller).
        $result = file_exists($yamlFile) ? $this->parseYamlSafely($yamlFile) : null;
        if (!is_array($result) || strtoupper($result['status'] ?? '') !== 'SUCCESS') {
            return $this->error("VLAN configuration failed for {$data['interface']}", $output);
        }

        // Refresh both the VLAN list and the Interface VLAN Attribute
        // cache synchronously - this single action changes data both
        // tabs display.
        $this->runAnsiblejs("{$this->pluginPath}/playbooks/vlan/getvlan.yml", $hosts);
        $this->runAnsiblejs("{$this->pluginPath}/playbooks/vlan/getinterfacevlanattribute.yml", $hosts);

        return $this->success([
            "message" => "VLAN {$data['vlan_id']} configuration updated for {$data['interface']}",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #              GET VOICE VLAN (GLOBAL MAC LIST)
    #------------------------------------------------------------
    public function getvoicevlan($hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $playbook = "{$this->pluginPath}/playbooks/vlan/getvoicevlan.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_voice_vlan.yml";

        if (file_exists($yamlFile)) {
            $cached = yaml_parse_file($yamlFile);

            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "entries" => is_array($cached['voice_vlan_mac_addresses'] ?? null) ? $cached['voice_vlan_mac_addresses'] : [],
                "cached"  => true,
            ]);
        }

        $output = $this->runAnsiblejs($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("Voice VLAN output file not found", $output);
        }

        $data = yaml_parse_file($yamlFile);

        return $this->success([
            "entries" => is_array($data['voice_vlan_mac_addresses'] ?? null) ? $data['voice_vlan_mac_addresses'] : [],
            "cached"  => false,
        ]);
    }

    #------------------------------------------------------------
    #              SET / DELETE VOICE VLAN (GLOBAL MAC LIST)
    #------------------------------------------------------------
    public function setvoicevlan(Request $request, $hostname)
    {
        $macRule = ['required', 'string', 'regex:/^[0-9A-Fa-f]{4}\.[0-9A-Fa-f]{4}\.[0-9A-Fa-f]{4}$/'];

        $data = $request->validate([
            'operation'   => 'required|string|in:set,delete,Set,Delete',
            'mac_address' => $macRule,
            'mac_mask'    => $macRule,
        ]);

        $playbook = "{$this->pluginPath}/playbooks/vlan/setvoicevlan.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $output = $this->runAnsiblejs($playbook, $hosts, [
            'operation'   => strtolower($data['operation']),
            'mac_address' => $data['mac_address'],
            'mac_mask'    => $data['mac_mask'],
        ]);

        if (stripos($output, 'FAILED!') !== false) {
            return $this->error("Voice VLAN configuration failed", $output);
        }

        // setvoicevlan.yml overwrites the SAME output file getvoicevlan.yml
        // reads from with just a SUCCESS/FAILED line - refresh the full
        // list synchronously so the table reflects the change afterward.
        $this->runAnsiblejs("{$this->pluginPath}/playbooks/vlan/getvoicevlan.yml", $hosts);

        return $this->success([
            "message" => "Voice VLAN " . ($data['operation'] === 'delete' || $data['operation'] === 'Delete' ? 'deleted' : 'added') . " successfully",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #              GET INTERFACE VOICE VLAN
    #------------------------------------------------------------
    public function getinterfacevoicevlan($hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $playbook = "{$this->pluginPath}/playbooks/vlan/getinterfacevoicevlan.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_interface_voice_vlan.yml";

        if (file_exists($yamlFile)) {
            $cached = yaml_parse_file($yamlFile);

            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "entries" => is_array($cached['interfaces'] ?? null) ? $cached['interfaces'] : [],
                "cached"  => true,
            ]);
        }

        $output = $this->runAnsiblejs($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("Interface Voice VLAN output file not found", $output);
        }

        $data = yaml_parse_file($yamlFile);

        return $this->success([
            "entries" => is_array($data['interfaces'] ?? null) ? $data['interfaces'] : [],
            "cached"  => false,
        ]);
    }

    #------------------------------------------------------------
    #              SET / DELETE INTERFACE VOICE VLAN
    #------------------------------------------------------------
    public function setinterfacevoicevlan(Request $request, $hostname)
    {
        $data = $request->validate([
            'operation'     => 'required|string|in:set,delete',
            'interface'     => ['required', 'string'],
            'vlan_id'       => 'required_if:operation,set|integer|min:2|max:4094',
            'priority_mode' => 'required_if:operation,set|string|in:cos,dscp',
            'priority'      => 'required_if:operation,set|integer|min:0|max:63',
            'mode'          => 'required_if:operation,set|string|in:vlan,mac-address',
        ]);

        $playbook = "{$this->pluginPath}/playbooks/vlan/setinterfacevoicevlan.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        // The playbook's own `vars:` block defines each of these as
        // `"{{ vlan_id | default('') }}"` (self-referencing the same
        // name) - that only resolves correctly when the key is actually
        // present in extra-vars; omitting it entirely (e.g. for a delete,
        // which needs none of these) makes Jinja try to resolve the bare
        // token against itself and blow the recursion limit. Always send
        // all four, defaulting to '' for delete, instead of filtering
        // them out.
        $extraVars = [
            'operation'     => strtolower($data['operation']),
            'interface'     => strtolower($data['interface']),
            'vlan_id'       => $data['vlan_id'] ?? '',
            'priority_mode' => $data['priority_mode'] ?? '',
            'priority'      => $data['priority'] ?? '',
            'mode'          => $data['mode'] ?? '',
        ];

        $output = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        if (stripos($output, 'FAILED!') !== false) {
            return $this->error("Interface Voice VLAN configuration failed", $output);
        }

        // setinterfacevoicevlan.yml overwrites the SAME output file
        // getinterfacevoicevlan.yml reads from with just a status line -
        // refresh the full list synchronously afterward.
        $this->runAnsiblejs("{$this->pluginPath}/playbooks/vlan/getinterfacevoicevlan.yml", $hosts);

        return $this->success([
            "message" => "Interface Voice VLAN updated for {$data['interface']}",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #              GET MQTT / REMOTE NMS CONFIGURATION
    #------------------------------------------------------------
    public function getmqtt(Request $request, $hostname)
    {
        $playbook = "{$this->pluginPath}/playbooks/mqtt/getmqtt.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        // getmqtt.yml writes to "<ip>mqtt_get.yml" - no separator before "mqtt".
        $yamlFile = "{$this->pluginPath}/output/{$hostname}mqtt_get.yml";
        $force    = $request->boolean('force');

        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        // If we already have a result from a previous run, serve it
        // immediately and kick off a fresh SSH fetch in the background for
        // next time - avoids making every page load wait on a live SSH
        // round-trip. The background fetch takes ~10-15s (SSH connect +
        // shell interaction), so a "Refresh" click needs to bypass this and
        // wait for a real synchronous result instead (see $force below) -
        // otherwise it just re-serves the same cached data instantly and
        // looks like it did nothing.
        if (! $force && file_exists($yamlFile)) {
            $cached = yaml_parse_file($yamlFile);

            if (is_array($cached) && ($cached['remote_nms_enable'] ?? null) !== 'ERROR') {
                $this->runAnsibleAsync($playbook, $hosts);

                return $this->success([
                    "remote_nms_enable" => $cached['remote_nms_enable'] ?? null,
                    "default_server"    => $cached['default_server'] ?? null,
                    "server"            => $cached['server'] ?? null,
                    "dns1"              => $cached['dns1'] ?? null,
                    "dns2"              => $cached['dns2'] ?? null,
                    "cached"            => true,
                ]);
            }
        }

        // No usable cached result yet (first load, or last run errored) -
        // fetch synchronously.
        $ansibleOutput = $this->runAnsible($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("MQTT output file not found", $ansibleOutput);
        }

        $data = yaml_parse_file($yamlFile);

        if (!is_array($data) || ($data['remote_nms_enable'] ?? null) === 'ERROR') {
            return $this->error('Failed to read MQTT / Remote NMS configuration', $data);
        }

        return $this->success([
            "remote_nms_enable" => $data['remote_nms_enable'] ?? null,
            "default_server"    => $data['default_server'] ?? null,
            "server"            => $data['server'] ?? null,
            "dns1"              => $data['dns1'] ?? null,
            "dns2"              => $data['dns2'] ?? null,
            "cached"            => false,
        ]);
    }

    #------------------------------------------------------------
    #              SET MQTT / REMOTE NMS CONFIGURATION
    #------------------------------------------------------------
    public function setmqtt(Request $request, $hostname)
    {
        $data = $request->validate([
            'remote_nms_enable' => 'required|in:enable,disable,Enable,Disable',
            'default_server'    => 'nullable|string',
            'server'            => 'required|string',
            'dns1'              => 'nullable|string',
            'dns2'              => 'nullable|string',
        ]);

        // DNS is optional, but the playbook requires both or neither.
        $dns1 = $data['dns1'] ?? '';
        $dns2 = $data['dns2'] ?? '';
        if (($dns1 !== '') !== ($dns2 !== '')) {
            return $this->error('DNS 1 and DNS 2 must both be provided together, or both left blank');
        }

        $playbook = "{$this->pluginPath}/playbooks/mqtt/setmqtt.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        // setmqtt.yml writes to "<ip>mqtt.yml" - no separator before "mqtt".
        $yamlFile = "{$this->pluginPath}/output/{$hostname}mqtt.yml";

        // remote_nms_enable must be a real JSON boolean (Jinja's `bool`
        // filter in setmqtt.yml expects it) - use the JSON extra-vars
        // helper for that, not the plain "key=value" form.
        $extraVars = array_filter([
            'remote_nms_enable' => strtolower($data['remote_nms_enable']) === 'enable',
            'default_server'    => $data['default_server'] ?? null,
            'server'            => $data['server'],
            'dns1'              => $dns1 !== '' ? $dns1 : null,
            'dns2'              => $dns2 !== '' ? $dns2 : null,
        ], fn ($value) => $value !== null && $value !== '');

        $ansibleOutput = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        if ($reason = $this->verifyFreshPlaybookOutput($yamlFile, $ansibleOutput)) {
            return $this->error($reason, $ansibleOutput);
        }

        // setmqtt.yml's output file contains ONLY the literal text
        // "SUCCESS" or "FAILED" - not YAML/JSON.
        $result = trim((string) file_get_contents($yamlFile));

        if ($result !== 'SUCCESS') {
            return $this->error('Failed to configure MQTT / Remote NMS', $ansibleOutput);
        }

        // Refresh the getmqtt cache synchronously so a following reload
        // reflects the change instead of showing stale data.
        $this->runAnsible("{$this->pluginPath}/playbooks/mqtt/getmqtt.yml", $hosts);

        return $this->success([
            "message" => "Remote NMS / MQTT configuration updated successfully",
        ]);
    }

    #------------------------------------------------------------
    #                            get vlan
    #------------------------------------------------------------

public function getvlan($hostname)
{
    $playbook = "{$this->pluginPath}/playbooks/vlan/getvlan.yml";
    $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
    $yamlFile = "{$this->pluginPath}/output/{$hostname}_getvlan.yml";

    if (!function_exists('yaml_parse_file')) {
        return $this->error(
            "PHP YAML extension missing",
            null
        );
    }

    // If we already have a result from a previous run, serve it immediately
    // and kick off a fresh SSH fetch in the background for next time -
    // avoids making every page load wait on a live SSH round-trip.
    if (file_exists($yamlFile)) {
        $cached = yaml_parse_file($yamlFile);
        $vlans = is_array($cached['vlans'] ?? null) ? $cached['vlans'] : [];

        $this->runAnsibleAsync($playbook, $hosts);

        return $this->success([
            "ip"     => $cached['ip'] ?? $hostname,
            "vlans"  => $vlans,
            "cached" => true,
        ]);
    }

    // No cached result yet (first load) - fetch synchronously.
    $ansibleOutput = $this->runAnsible($playbook, $hosts);

    if (!file_exists($yamlFile)) {
        return $this->error(
            "VLAN output file not found",
            $ansibleOutput
        );
    }

    $data = yaml_parse_file($yamlFile);

    if (empty($data['vlans']) || !is_array($data['vlans'])) {
        return $this->error(
            "VLAN data invalid",
            json_encode($data)
        );
    }

    return $this->success([
        "ip"     => $data['ip'] ?? $hostname,
        "vlans"  => $data['vlans'],
        "cached" => false,
    ]);
}




    #------------------------------------------------------------
    #                            Add Vlan interface
    #------------------------------------------------------------

    public function showvlaninterface($hostname)
{
    $playbook = "{$this->pluginPath}/playbooks/interface/getinterface.yml";
    $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
    $yamlFile = "{$this->pluginPath}/output/{$hostname}_getinterface.yml";

    // If we already have a result from a previous run, serve it immediately
    // and kick off a fresh SSH fetch in the background for next time -
    // avoids making every page load wait on a live SSH round-trip.
    if (file_exists($yamlFile)) {
        $cached = yaml_parse_file($yamlFile);
        $interfaces = is_array($cached['interfaces'] ?? null) ? $cached['interfaces'] : [];

        $this->runAnsibleAsync($playbook, $hosts);

        return $this->success([
            "ip"           => $cached['ip'] ?? $hostname,
            "current_time" => $cached['current_time'] ?? null,
            "interfaces"   => $interfaces,
            "count"        => count($interfaces),
            "raw"          => $cached,
            "cached"       => true,
        ]);
    }

    // No cached result yet (first load) - fetch synchronously.
    $ansibleOutput = $this->runAnsible($playbook, $hosts);

    if (!file_exists($yamlFile)) {
        return $this->error(
            "Interface output file not found",
            $ansibleOutput
        );
    }

    $data = yaml_parse_file($yamlFile);

    if ($data === false || !is_array($data)) {
        return $this->error(
            "Failed to parse interface YAML",
            file_get_contents($yamlFile)
        );
    }

    if (empty($data['interfaces']) || !is_array($data['interfaces'])) {
        return $this->error(
            "Interface data invalid or empty",
            $data
        );
    }

    return $this->success([
        "ip"           => $data['ip'] ?? $hostname,
        "current_time" => $data['current_time'] ?? null,
        "interfaces"   => $data['interfaces'],
        "count"        => count($data['interfaces']),
        "raw"          => $data,
        "cached"       => false,
    ]);
}


    public function addvlan(Request $request, $hostname)
    {
        $data = $request->validate([
            'vlan_id' => 'required|integer',
            'vlan_name' => 'required|string',
        ]);
        $id = (int) $data['vlan_id'];
        $name = trim($data['vlan_name']);
        if ($id < 2 || $id > 4094) {
            return $this->error('VLAN ID must be between 2 and 4094.');
        }
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9_.\-]{0,31}$/', $name)) {
            return $this->error("VLAN name must be 1-32 letters, digits, '-', '_' or '.' (no spaces).");
        }

        $device = \App\Models\Device::where('hostname', $hostname)->first();
        if (! $device) {
            return $this->error("Device {$hostname} not found");
        }
        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";

        // Telequill change guard (playbooks/vlan/addvlan.yml needs telnetlib, which Python 3.13+ no longer has):
        // snapshot, create the VLAN, check "show vlan" lists it with the name, save; else undo
        $vlanLine = fn (string $show): ?string => preg_match('/^\s*' . $id . '\s+\S+\s+(\S+)/m', $show, $m) ? $m[1] : null;
        $oldName = null;
        $result = \App\Services\TelequillChangeGuard::apply(
            $device,
            "VLAN {$id} ({$name})",
            function (string $before, \App\Services\TelequillSwitchCli $cli) use ($id, $name, $vlanLine, &$oldName): array {
                $oldName = $vlanLine($cli->send('show vlan'));

                return ["vlan {$id}", "name {$name}", 'exit'];
            },
            function (\App\Services\TelequillSwitchCli $cli) use ($id, $name, $vlanLine): ?string {
                $got = $vlanLine($cli->send('show vlan'));

                return $got === $name ? null : ($got === null ? "the switch does not list VLAN {$id}" : "VLAN {$id} is named '{$got}'");
            },
            function () use ($id, &$oldName): array {
                // a VLAN that already existed gets its old name back; a new one is removed
                return $oldName === null ? ["no vlan {$id}"] : ["vlan {$id}", "name {$oldName}", 'exit'];
            },
        );

        if (! $result['ok']) {
            return response()->json([
                'status'  => 'error',
                'outcome' => $result['outcome'],
                'message' => $result['message'],
                'raw'     => $result['details'],
            ]);
        }
        $output = $result['details'];
        if ($oldName !== null) {
            $result['message'] = "VLAN {$id} already existed (named {$oldName}); it is now named {$name} and saved.";
        }

        // Refresh the getvlan cache synchronously so the table the frontend
        // reloads right after this call already reflects the new VLAN,
        // instead of showing stale data until the next background refresh
        // (see getvlan()'s stale-while-revalidate caching).
        $this->runAnsible("{$this->pluginPath}/playbooks/vlan/getvlan.yml", $hosts);

        return $this->success([
            "outcome" => $result['outcome'],
            "message" => $result['message'],
            "raw"     => $output
        ]);
    }

    #------------------------------------------------------------
    #                            tftp upload
    #------------------------------------------------------------


    //tftp 27-01-2026
    public function tftpupload(Request $request, $hostname)
    {
        $request->validate([
            'tftp_server' => 'required|string',
            'file'        => 'required|file',
            'filename'    => 'required|string',
        ]);

        $baseTftpPath = $this->tftpPath;          // e.g. /tftpboot
        

        // ✅ 2. Build final filename
        $destinationPath=$request->filename;
        $filename = $hostname . '_' . $request->filename;

        $ext = $request->file('file')->getClientOriginalExtension();
        // if ($ext) {
        //     $filename .= '.' . $ext;
        // }

        $request->file('file')->move($baseTftpPath, $filename);
        

        // Ansible
        $playbook = "{$this->pluginPath}/playbooks/tftp/tftpupload.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

       

        $output = $this->runAnsible($playbook, $hosts, [
            "tftp_server" => $request->tftp_server,
            "filename"    => $filename,
            "destination_file"  => $destinationPath,
        ]);

        return $this->success([
            "message"  => "Config saved under {$hostname} & TFTP ready",
            "filename" => $filename,
            "path"     => $destinationPath,
            "raw"      => $output
        ]);
    }

    public function tftpexport(Request $request, $hostname)
    {
        $request->validate([
            'tftp_server' => 'required|string',
            'filename'    => 'required|string',
        ]);
        
        $device = \App\Models\Device::where('hostname', $hostname)->first();
        $deviceId = $device ? $device->device_id : null;

        $playbook = "{$this->pluginPath}/playbooks/tftp/tftpexport.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $destination_file = $hostname . '_' . date('Y-m-d_His') . '_' . $request->filename;
        $exportPath = "{$this->tftpPath}/{$destination_file}";

        $output = $this->runAnsible($playbook, $hosts, [
            "tftp_server" => $request->tftp_server,
            "filename"    => $request->filename,
            "destination_file" => $destination_file,
        ]);
        
        if (!file_exists($exportPath)) {
            // Attempt to pull the file from the remote TFTP server to the local directory
            $tftpIp = $request->tftp_server;
            $downloadCmd = "tftp -g -r " . escapeshellarg($destination_file) . " -l " . escapeshellarg($exportPath) . " " . escapeshellarg($tftpIp);
            shell_exec($downloadCmd);
        }

        if (!file_exists($exportPath)) {
            if ($deviceId) {
                try {
                    \App\Models\ConfigBackupLog::create([
                        'device_id' => $deviceId,
                        'user_id' => \Auth::id(),
                        'filename' => $destination_file,
                        'tftp_server' => $request->tftp_server,
                        'status' => 'error',
                        'message' => 'TFTP export failed, file not found. Raw output: ' . $output,
                    ]);
                } catch (\Exception $e) {
                    \Log::warning("Could not log export error: " . $e->getMessage());
                }
            }
            return $this->error("Export failed, file not found");
        }

        if ($deviceId) {
            try {
                \App\Models\ConfigBackupLog::create([
                    'device_id' => $deviceId,
                    'user_id' => \Auth::id(),
                    'filename' => $destination_file,
                    'tftp_server' => $request->tftp_server,
                    'status' => 'success',
                    'message' => 'Startup-config exported successfully.',
                ]);
            } catch (\Exception $e) {
                \Log::warning("Could not log export success: " . $e->getMessage());
            }
        }

        return $this->success([
            "message"  => "TFTP export initiated",
            "filename" => $request->filename,
            "raw"      => $output,
            "download_url" => url("/tftp/download/{$destination_file}"),
        ]);
    }

    










    #------------------------------------------------------------
    #                            Add Vlan BATCH
    #------------------------------------------------------------

    public function addvlanbatch(Request $request, $hostname)
    {
        $data = $request->validate([
            'vlan_add' => 'nullable|string',
            'vlan_delete' => 'nullable|string',
        ]);

        $playbook = "{$this->pluginPath}/playbooks/vlan/addvlanbatch.yml";
        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $extraVars = [];
        if (!empty($data['vlan_add'])) {
            $extraVars['vlan_add'] = $data['vlan_add'];
        }
        if (!empty($data['vlan_delete'])) {
            $extraVars['vlan_delete'] = $data['vlan_delete'];
        }

        $output = $this->runAnsible($playbook, $hosts, $extraVars);

        // Telequill: the playbook exits non-zero when the switch refuses a command or the save fails
        if ($this->ansiblePlaybookFailed((string) $output)) {
            return $this->error(\App\Services\TelequillAnsibleOutput::reason((string) $output) ?: "The switch did not accept the VLAN change", $output);
        }

        // See addvlan() - refresh the getvlan cache synchronously so the
        // table reflects add/delete results as soon as the frontend reloads.
        $this->runAnsible("{$this->pluginPath}/playbooks/vlan/getvlan.yml", $hosts);

        return $this->success([
            "message" => "VLAN batch operation completed successfully",
            "raw"     => $output
        ]);
    }

    public function vlandelete(Request $request, $hostname)
{
    $data = $request->validate([
        'vlan_delete' => 'required'
    ]);

    $playbook = "{$this->pluginPath}/playbooks/vlan/addvlanbatch.yml";
    $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

    $extraVars = [
        'vlan_delete' => $data['vlan_delete']
    ];

    $output = $this->runAnsible($playbook, $hosts, $extraVars);

    // Telequill: the playbook exits non-zero when the switch refuses a command or the save fails
    if ($this->ansiblePlaybookFailed((string) $output)) {
        return $this->error(\App\Services\TelequillAnsibleOutput::reason((string) $output) ?: "The switch did not accept the VLAN change", $output);
    }

    // See addvlan() - refresh the getvlan cache synchronously so a following
    // table reload reflects the deletion immediately.
    $this->runAnsible("{$this->pluginPath}/playbooks/vlan/getvlan.yml", $hosts);

    return $this->success([
        "message" => "VLAN deleted successfully",
        "raw"     => $output
    ]);
}


    public function voicevlandelete(Request $request, $hostname)
    {
        // ✅ Validate arrays
        $data = $request->validate([
            'mac'  => 'required|array|min:1',
            'mask' => 'required|array|min:1',
        ]);

        $playbook = "{$this->pluginPath}/playbooks/voicevlan/voicevlanbatch.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $outputs = [];

        // ✅ Loop and delete ONE BY ONE
        foreach ($data['mac'] as $index => $mac) {

            $mask = $data['mask'][$index] ?? null;
            if (!$mask) {
                continue; // safety
            }

            $extraVars = [
                'mac'  => $mac,
                'mask' => $mask,
            ];

            $outputs[] = [
                'mac'    => $mac,
                'result' => $this->runAnsible($playbook, $hosts, $extraVars),
            ];
        }

        return $this->success([
            "message" => "Voice VLAN deleted successfully",
            "results" => $outputs
        ]);
    }






    public function voicevlanshow(Request $request, $hostname)
    {
        $playbook = "{$this->pluginPath}/playbooks/voicevlan/voicevlanshow.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_voicevlanshow.yml";

        // If we already have a result from a previous run, serve it immediately
        // and kick off a fresh SSH fetch in the background for next time -
        // avoids making every page load wait on a live SSH round-trip.
        if (file_exists($yamlFile)) {
            $cached = yaml_parse_file($yamlFile);
            $macAddresses = is_array($cached['mac_addresses'] ?? null) ? $cached['mac_addresses'] : [];

            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "ip"            => $cached['ip'] ?? $hostname,
                "mac_addresses" => $macAddresses,
                "raw"           => $cached,
                "cached"        => true,
            ]);
        }

        // No cached result yet (first load) - fetch synchronously.
        $ansibleOutput = $this->runAnsible($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error(
                "voice vlan output file not found",
                $ansibleOutput
            );
        }

        $data = yaml_parse_file($yamlFile);

        if ($data === false || !is_array($data)) {
            return $this->error(
                "Failed to parse voice vlan YAML",
                file_get_contents($yamlFile)
            );
        }

        // ✅ Ensure mac_addresses is always an array
        $macAddresses = $data['mac_addresses'] ?? [];
        if (!is_array($macAddresses)) {
            $macAddresses = [];
        }

        return $this->success([
            "ip"            => $data['ip'] ?? $hostname,
            "mac_addresses" => $macAddresses,
            "raw"           => $data,
            "cached"        => false,
        ]);
    }

    #------------------------------------------------------------
    #                    SHOW STATIC ARP TABLE
    #------------------------------------------------------------
    public function showbasicarp($hostname)
    {
        // 100G switches use arp/switchv1alphabridge/100g/getarpinfo.yml, which
        // writes the same output file; others use the common show_basic_arp.yml.
        $playbook = $this->devicePlaybook('arp/getarpinfo.yml', $hostname);
        if (!is_file($playbook)) {
            $playbook = $this->devicePlaybook('arp/show_basic_arp.yml', $hostname);
        }
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_show_basic_arp.yml";

        // If we already have a result from a previous run, serve it immediately
        // and kick off a fresh SSH fetch in the background for next time -
        // avoids making every page load wait on a live SSH round-trip.
        if (file_exists($yamlFile)) {
            $cached = yaml_parse_file($yamlFile);
            $entries = $cached['arp_entries'] ?? [];
            if (!is_array($entries)) {
                $entries = [];
            }

            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "ip"           => $cached['ip'] ?? $hostname,
                "arp_entries"  => $entries,
                "cached"       => true,
            ]);
        }

        // No cached result yet (first load) - fetch synchronously.
        $ansibleOutput = $this->runAnsible($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("ARP show output file not found", $ansibleOutput);
        }

        $data = yaml_parse_file($yamlFile);
        if (($data['status'] ?? null) !== 'success') {
            return $this->error($data['error'] ?? 'Failed to read ARP table', $data);
        }

        $entries = $data['arp_entries'] ?? [];
        if (!is_array($entries)) {
            $entries = [];
        }

        return $this->success([
            "ip"           => $data['ip'] ?? $hostname,
            "arp_entries"  => $entries,
            "cached"       => false,
        ]);
    }

    /**
     * Fire the given playbook in the background and return immediately,
     * without waiting for it to finish. Used to silently refresh a cached
     * output file after already serving its previous contents to the user.
     */
    private function runAnsibleAsync(string $playbook, string $hosts, array $extraVars = []): void
    {
        $extraVarsString = "";
        if (!empty($extraVars)) {
            $extraVarsString = " --extra-vars '" . json_encode($extraVars) . "'";
        }

        $cmd = "source {$this->venv} && ansible-playbook -i {$hosts} {$playbook}{$extraVarsString} > /dev/null 2>&1 &";
        shell_exec($cmd);
    }

    /**
     * Apply a successful add/edit/delete to the cached ARP table
     * (output/<host>_show_basic_arp.yml) so the table shows the change at once;
     * the background refresh in showbasicarp() then re-syncs it with the switch.
     */
    private function updateArpCache(string $hostname, string $op, array $data): void
    {
        $file = "{$this->pluginPath}/output/{$hostname}_show_basic_arp.yml";
        if (!is_file($file)) {
            return;
        }

        $cache = yaml_parse_file($file);
        if (!is_array($cache)) {
            return;
        }

        $ip = $data['ip_address'];
        $vlan = (string) $data['interface_vlan'];
        $entries = is_array($cache['arp_entries'] ?? null) ? $cache['arp_entries'] : [];

        $entries = array_values(array_filter($entries, function ($e) use ($op, $ip, $vlan) {
            if (($e['IP Address'] ?? null) !== $ip) {
                return true;
            }
            // delete removes only the entry on that VLAN; add/edit replace the IP
            return $op === 'delete' && (string) ($e['Interface VLAN'] ?? '') !== $vlan;
        }));

        if ($op !== 'delete') {
            $entries[] = [
                'IP Address' => $ip,
                'MAC Address' => strtolower($data['mac_address']),
                'Interface VLAN' => (int) $vlan,
                'Port' => '',
                'Type' => 'Static',
                'Age' => '-',
            ];
        }

        $cache['arp_entries'] = $entries;
        $cache['status'] = 'success';
        @file_put_contents($file, yaml_emit($cache));
    }

    #------------------------------------------------------------
    #                    ADD STATIC ARP ENTRY
    #------------------------------------------------------------
    public function addbasicarp(Request $request, $hostname)
    {
        $data = $request->validate([
            'ip_address' => 'required|ipv4',
            'mac_address' => ['required', 'regex:/^([0-9A-Fa-f]{2}:){5}[0-9A-Fa-f]{2}$/'],
            'interface_vlan' => 'required|integer|min:1|max:4094',
        ]);

        $playbook = $this->devicePlaybook('arp/add_basic_arp.yml', $hostname);
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $ansibleOutput = $this->runAnsible($playbook, $hosts, [
            'ip_address' => $data['ip_address'],
            'mac_address' => $data['mac_address'],
            'interface_vlan' => $data['interface_vlan'],
        ]);

        $yamlFile = "{$this->pluginPath}/output/{$hostname}_add_basic_arp.yml";
        if (!file_exists($yamlFile)) {
            return $this->error("ARP add output file not found", $ansibleOutput);
        }

        $result = yaml_parse_file($yamlFile);
        if (($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? 'Failed to add ARP entry', $result);
        }

        $this->updateArpCache($hostname, 'add', $data);

        return $this->success([
            "message" => "Static ARP entry {$data['ip_address']} -> {$data['mac_address']} added on VLAN {$data['interface_vlan']}",
            "raw"     => $result,
        ]);
    }

    #------------------------------------------------------------
    #                    EDIT STATIC ARP ENTRY
    #------------------------------------------------------------
    public function editbasicarp(Request $request, $hostname)
    {
        $data = $request->validate([
            'ip_address' => 'required|ipv4',
            'mac_address' => ['required', 'regex:/^([0-9A-Fa-f]{2}:){5}[0-9A-Fa-f]{2}$/'],
            'interface_vlan' => 'required|integer|min:1|max:4094',
        ]);

        $playbook = $this->devicePlaybook('arp/edit_basic_arp.yml', $hostname);
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $ansibleOutput = $this->runAnsible($playbook, $hosts, [
            'ip_address' => $data['ip_address'],
            'mac_address' => $data['mac_address'],
            'interface_vlan' => $data['interface_vlan'],
        ]);

        $yamlFile = "{$this->pluginPath}/output/{$hostname}_edit_basic_arp.yml";
        if (!file_exists($yamlFile)) {
            return $this->error("ARP edit output file not found", $ansibleOutput);
        }

        $result = yaml_parse_file($yamlFile);
        if (($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? 'Failed to edit ARP entry', $result);
        }

        $this->updateArpCache($hostname, 'edit', $data);

        return $this->success([
            "message" => "Static ARP entry for {$data['ip_address']} updated to {$data['mac_address']} on VLAN {$data['interface_vlan']}",
            "raw"     => $result,
        ]);
    }

    #------------------------------------------------------------
    #                    DELETE STATIC ARP ENTRY
    #------------------------------------------------------------
    public function deletebasicarp(Request $request, $hostname)
    {
        $data = $request->validate([
            'ip_address' => 'required|ipv4',
            'interface_vlan' => 'required|min:1|max:4094',
        ]);

        $playbook = $this->devicePlaybook('arp/delete_basic_arp.yml', $hostname);
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $ansibleOutput = $this->runAnsible($playbook, $hosts, [
            'ip_address' => $data['ip_address'],
            'interface_vlan' => $data['interface_vlan'],
        ]);

        $yamlFile = "{$this->pluginPath}/output/{$hostname}_delete_basic_arp.yml";
        if (!file_exists($yamlFile)) {
            return $this->error("ARP delete output file not found", $ansibleOutput);
        }

        $result = yaml_parse_file($yamlFile);
        if (($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? 'Failed to delete ARP entry', $result);
        }

        $this->updateArpCache($hostname, 'delete', $data);

        return $this->success([
            "message" => "Static ARP entry {$data['ip_address']} removed from VLAN {$data['interface_vlan']}",
            "raw"     => $result,
        ]);
    }

    #------------------------------------------------------------
    #          BACKUPLINK PROTOCOL GLOBAL CONFIGURATION - SHOW
    #------------------------------------------------------------
    public function getbackuplink($hostname)
    {
        $playbook = "{$this->pluginPath}/playbooks/backup_link_configuration/getbackuplink.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_backuplink.yml";

        // If we already have a result from a previous run, serve it immediately
        // and kick off a fresh SSH fetch in the background for next time.
        if (file_exists($yamlFile)) {
            $cached = yaml_parse_file($yamlFile);
            $groups = is_array($cached['backuplink_global_configuration'] ?? null) ? $cached['backuplink_global_configuration'] : [];

            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "ip"     => $cached['ip'] ?? $hostname,
                "groups" => $groups,
                "cached" => true,
            ]);
        }

        // No cached result yet (first load) - fetch synchronously.
        $ansibleOutput = $this->runAnsible($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("BackupLink output file not found", $ansibleOutput);
        }

        $data = yaml_parse_file($yamlFile);
        $groups = is_array($data['backuplink_global_configuration'] ?? null) ? $data['backuplink_global_configuration'] : [];

        return $this->success([
            "ip"     => $data['ip'] ?? $hostname,
            "groups" => $groups,
            "cached" => false,
        ]);
    }

    #------------------------------------------------------------
    #          BACKUPLINK PROTOCOL GLOBAL CONFIGURATION - ADD/DELETE
    #------------------------------------------------------------
    public function setbackuplink(Request $request, $hostname)
    {
        $data = $request->validate([
            'operation'         => 'required|in:add,delete',
            'group_id'          => 'required|integer|min:1|max:8',
            'preemption_mode'   => 'required_if:operation,add|in:none,forced,bandwidth',
            'preemption_delay'  => 'nullable|integer|min:0',
        ]);

        $playbook = "{$this->pluginPath}/playbooks/backup_link_configuration/setbackuplink.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $extraVars = [
            'operation' => $data['operation'],
            'group_id'  => $data['group_id'],
        ];

        if ($data['operation'] === 'add') {
            $extraVars['preemption_mode'] = $data['preemption_mode'];
            $extraVars['preemption_delay'] = $data['preemption_delay'] ?? 0;
        }

        $ansibleOutput = $this->runAnsible($playbook, $hosts, $extraVars);

        if (!str_contains($ansibleOutput, 'Status: Success')) {
            return $this->error('BackupLink configuration failed', $ansibleOutput);
        }

        return $this->success([
            "message" => $data['operation'] === 'add'
                ? "BackupLink group {$data['group_id']} configured"
                : "BackupLink group {$data['group_id']} deleted",
            "raw" => $ansibleOutput,
        ]);
    }

    /** 100G switches use port_channel/switchv1alphabridge/100g (P1-P64, tg/cg ports, switch-wide load balancing). */
    private function portChannelIs100g(string $hostname): bool
    {
        return basename(dirname($this->devicePlaybook('port_channel/port_aggregate_config.yml', $hostname))) === '100g';
    }

    /** Allowed aggregate group names: P1-P8 on 10G, P1-P64 on 100G. */
    private function portChannelGroupRegex(string $hostname, string $prefix): string
    {
        return $this->portChannelIs100g($hostname)
            ? '/^' . $prefix . '([1-9]|[1-5][0-9]|6[0-4])$/'
            : '/^' . $prefix . '[1-8]$/';
    }

    #------------------------------------------------------------
    #          PORT CHANNEL (AGGREGATE GROUP) - SHOW
    #------------------------------------------------------------
    public function getportaggregate($hostname)
    {
        $playbook = $this->devicePlaybook('port_channel/port_aggregate_details.yml', $hostname);
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_port_aggregate_details.yml";

        // If we already have a result from a previous run, serve it immediately
        // and kick off a fresh SSH fetch in the background for next time.
        if (file_exists($yamlFile)) {
            $cached = yaml_parse_file($yamlFile);
            $groups = is_array($cached['groups'] ?? null) ? $cached['groups'] : [];

            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "ip"     => $cached['ip'] ?? $hostname,
                "groups" => $groups,
                "cached" => true,
            ]);
        }

        // No cached result yet (first load) - fetch synchronously.
        $ansibleOutput = $this->runAnsible($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("Port aggregate output file not found", $ansibleOutput);
        }

        $data = yaml_parse_file($yamlFile);
        if (($data['status'] ?? null) !== 'success') {
            return $this->error($data['error'] ?? 'Failed to read port aggregate details', $data);
        }

        $groups = is_array($data['groups'] ?? null) ? $data['groups'] : [];

        return $this->success([
            "ip"     => $data['ip'] ?? $hostname,
            "groups" => $groups,
            "cached" => false,
        ]);
    }

    #------------------------------------------------------------
    #          PORT CHANNEL (AGGREGATE GROUP) - ADD/CONFIGURE
    #------------------------------------------------------------
    public function addportaggregate(Request $request, $hostname)
    {
        // aggregate_group is now a free-text input on the frontend (used
        // to be a dropdown constrained to exact "P1".."P8"), so normalize
        // case here before validating/passing to ansible - the playbook
        // itself only accepts the exact uppercase form.
        if ($request->filled('aggregate_group')) {
            $request->merge(['aggregate_group' => strtoupper(trim($request->input('aggregate_group')))]);
        }

        $data = $request->validate([
            'aggregate_group' => ['required', 'regex:' . $this->portChannelGroupRegex($hostname, 'P')],
            'mode'            => 'required|in:static,lacp active,lacp passive',
            'ports'           => 'required|string',
        ]);

        $playbook = $this->devicePlaybook('port_channel/port_aggregate_config.yml', $hostname);
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_port_aggregate_config.yml";

        // mode may contain a space ("lacp active"/"lacp passive") - use the
        // JSON extra-vars helper so ansible doesn't mis-split it on whitespace.
        $ansibleOutput = $this->runAnsiblejs($playbook, $hosts, [
            'aggregate_group' => $data['aggregate_group'],
            'mode'            => $data['mode'],
            'ports'           => $data['ports'],
        ]);

        if ($reason = $this->verifyFreshPlaybookOutput($yamlFile, $ansibleOutput)) {
            return $this->error($reason, $ansibleOutput);
        }

        $result = yaml_parse_file($yamlFile);

        if (($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? 'Failed to configure port aggregate group', $result);
        }

        // Refresh the getportaggregate cache synchronously so the table the
        // frontend reloads right after this call already reflects the
        // change, instead of showing stale data until the next background
        // refresh cycle.
        $this->runAnsible($this->devicePlaybook('port_channel/port_aggregate_details.yml', $hostname), $hosts);

        return $this->success([
            "message" => "Aggregate group {$data['aggregate_group']} configured ({$data['mode']}) with ports {$data['ports']}",
            "raw"     => $result,
        ]);
    }

    #------------------------------------------------------------
    #          PORT CHANNEL (AGGREGATE GROUP) - EDIT
    #------------------------------------------------------------
    public function editportaggregate(Request $request, $hostname)
    {
        $data = $request->validate([
            'aggregate_group' => ['required', 'regex:' . $this->portChannelGroupRegex($hostname, 'p')],
            'mode'            => 'required|in:static,lacp active,lacp passive',
            'add_ports'       => 'nullable|string',
            'remove_ports'    => 'nullable|string',
        ]);

        $playbook = $this->devicePlaybook('port_channel/port_aggregate_edit.yml', $hostname);
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_port_aggregation_edit.yml";

        $extraVars = [
            'aggregate_group' => $data['aggregate_group'],
            'mode'            => $data['mode'],
        ];
        if (!empty($data['add_ports'])) {
            $extraVars['add_ports'] = $data['add_ports'];
        }
        if (!empty($data['remove_ports'])) {
            $extraVars['remove_ports'] = $data['remove_ports'];
        }

        $ansibleOutput = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        if ($reason = $this->verifyFreshPlaybookOutput($yamlFile, $ansibleOutput)) {
            return $this->error($reason, $ansibleOutput);
        }

        $result = yaml_parse_file($yamlFile);
        if (($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? 'Failed to edit port aggregate group', $result);
        }

        // See addportaggregate() - refresh the getportaggregate cache
        // synchronously so a following table reload reflects the edit.
        $this->runAnsible($this->devicePlaybook('port_channel/port_aggregate_details.yml', $hostname), $hosts);

        return $this->success([
            "message" => "Aggregate group {$data['aggregate_group']} updated",
            "raw"     => $result,
        ]);
    }

    #------------------------------------------------------------
    #          PORT CHANNEL (AGGREGATE GROUP) - DELETE
    #------------------------------------------------------------
    public function deleteportaggregate(Request $request, $hostname)
    {
        $data = $request->validate([
            'port_id' => ['required', 'regex:' . $this->portChannelGroupRegex($hostname, 'p')],
        ]);

        $playbook = $this->devicePlaybook('port_channel/port_aggregate_delete.yml', $hostname);
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_port_aggregation_config_delete.yml";

        $ansibleOutput = $this->runAnsible($playbook, $hosts, [
            'port_id' => $data['port_id'],
        ]);

        if ($reason = $this->verifyFreshPlaybookOutput($yamlFile, $ansibleOutput)) {
            return $this->error($reason, $ansibleOutput);
        }

        $result = yaml_parse_file($yamlFile);
        if (($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? 'Failed to delete port channel interface', $result);
        }

        // See addportaggregate() - refresh the getportaggregate cache
        // synchronously so a following table reload reflects the deletion.
        $this->runAnsible($this->devicePlaybook('port_channel/port_aggregate_details.yml', $hostname), $hosts);

        return $this->success([
            "message" => "Port channel interface {$data['port_id']} deleted",
            "raw"     => $result,
        ]);
    }

    #------------------------------------------------------------
    #          PORT CHANNEL GROUP LOAD BALANCING - SHOW
    #------------------------------------------------------------
    /**
     * Current load-balance mode, read from the switch: 100G uses
     * switchv1alphabridge/100g/getportchannelloadbalance.yml (show ... json),
     * 10G the common getportchannelloadbalance.yml (running-config). An empty
     * mode means the switch default is in use.
     */
    public function getportchannelloadbalance($hostname)
    {
        $playbook = $this->devicePlaybook('port_channel/getportchannelloadbalance.yml', $hostname);
        if (!is_file($playbook)) {
            return $this->success(["supported" => false]);
        }

        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_port_channel_load_balance_get.yml";

        $ansibleOutput = $this->runAnsible($playbook, $hosts);

        if ($reason = $this->verifyFreshPlaybookOutput($yamlFile, $ansibleOutput)) {
            return $this->error($reason, $ansibleOutput);
        }

        $data = yaml_parse_file($yamlFile);
        if (($data['status'] ?? null) !== 'success') {
            return $this->error($data['error'] ?? 'Failed to read load balancing mode', $data);
        }

        return $this->success([
            "supported"  => true,
            "capability" => $data['capability'] ?? '',
            "mode"       => $data['mode'] ?? '',
            "mode_label" => $data['mode_label'] ?? '',
        ]);
    }

    #------------------------------------------------------------
    #          PORT CHANNEL GROUP LOAD BALANCING - SET
    #------------------------------------------------------------
    public function setportchannelloadbalance(Request $request, $hostname)
    {
        // Load balancing is switch-wide on every switch (global
        // "aggregator-group load-balance <mode>"), so no port channel is needed.
        // 10G also has SRC PORT and ENHANCED; both have the L4 modes.
        $is100g = $this->portChannelIs100g($hostname);

        $data = $request->validate([
            'port' => ['nullable', 'regex:' . $this->portChannelGroupRegex($hostname, 'p')],
            'mode' => 'required|in:SRC MAC,DST MAC,BOTH MAC,SRC IP,DST IP,BOTH IP,L4 SRC PORT,L4 DST PORT,BOTH L4 PORT'
                . ($is100g ? '' : ',SRC PORT,ENHANCED'),
        ]);

        $playbook = $this->devicePlaybook('port_channel/port_channel_load_balancing.yml', $hostname);
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_port_channel_load_balancing.yml";

        // mode contains a space ("SRC MAC", etc.) - use the JSON extra-vars
        // helper so ansible doesn't mis-split it on whitespace.
        $extraVars = ['mode' => $data['mode']];
        if (!empty($data['port'])) {
            $extraVars['port'] = $data['port'];
        }
        $ansibleOutput = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        if ($reason = $this->verifyFreshPlaybookOutput($yamlFile, $ansibleOutput)) {
            return $this->error($reason, $ansibleOutput);
        }

        $result = yaml_parse_file($yamlFile);
        if (($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? 'Failed to configure load balancing', $result);
        }

        return $this->success([
            "message" => "Load balancing mode \"{$data['mode']}\" applied to all port channels",
            "raw"     => $result,
        ]);
    }





    public function saveTftpSchedule(Request $request)
    {
        $request->validate([
            'backup_time' => 'required|regex:/^\d{2}:\d{2}$/',
            'tftp_server_ip' => 'nullable|string',
            'backup_retention_days' => 'required|integer|min:1',
        ]);

        $tftpServerIp = $request->tftp_server_ip ?: $request->getHost();

        \DB::table('config')->updateOrInsert(
            ['config_name' => 'backup_time'],
            [
                'config_value' => $request->backup_time,
            ]
        );

        \DB::table('config')->updateOrInsert(
            ['config_name' => 'tftp_server_ip'],
            [
                'config_value' => $tftpServerIp,
            ]
        );

        \DB::table('config')->updateOrInsert(
            ['config_name' => 'backup_retention_days'],
            [
                'config_value' => $request->backup_retention_days,
            ]
        );

        return $this->success([
            "message" => "Backup schedule updated successfully",
            "backup_time" => $request->backup_time,
            "tftp_server_ip" => $tftpServerIp,
            "backup_retention_days" => $request->backup_retention_days,
        ]);
    }

    #------------------------------------------------------------
    #                            UTIL
    #------------------------------------------------------------
    private function extract($text, $pattern)
    {
        return preg_match('/'.$pattern.'/i', $text, $m)
            ? trim($m[1])
            : "N/A";
    }

    #------------------------------------------------------------
    #              IGMP SNOOPING - GLOBAL CONFIGURATION
    #------------------------------------------------------------
    public function getigmpsnooping($hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $playbook = "{$this->pluginPath}/playbooks/igmp/igmp_snooping_config_get.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_igmp_snooping_show.yml";

        if (file_exists($yamlFile)) {
            $cached = $this->parseYamlSafely($yamlFile);

            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "igmp"   => $this->formatIgmpGlobal($cached),
                "cached" => true,
            ]);
        }

        $output = $this->runAnsiblejs($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("IGMP snooping output file not found", $output);
        }

        return $this->success([
            "igmp"   => $this->formatIgmpGlobal($this->parseYamlSafely($yamlFile)),
            "cached" => false,
        ]);
    }

    /**
     * igmp_snooping_config_get.yml's own script prints the "Destination
     * Looking-up Failure" value as "Discard Unknown" / "Transfer Unknown" -
     * map those display strings back to the lowercase discard_unknown/
     * transfer_unknown values igmp_snooping_config_set.yml actually
     * requires.
     */
    private function formatIgmpGlobal(?array $data): ?array
    {
        if (!is_array($data)) {
            return null;
        }

        $dlfMap = [
            'discard unknown'  => 'discard_unknown',
            'transfer unknown' => 'transfer_unknown',
        ];
        $dlfRaw = strtolower(trim($data['Destination Looking-up Failure'] ?? ''));

        return [
            'igmp_snooping'           => strtolower($data['IGMP Snooping'] ?? '') === 'enable' ? 'enable' : 'disable',
            'dlf_drop'                => $dlfMap[$dlfRaw] ?? 'transfer_unknown',
            'auto_query'              => strtolower($data['Enable Auto Query'] ?? '') === 'enable' ? 'enable' : 'disable',
            'querier_address'         => $data['Snooping Querier Address'] ?? '',
            'query_interval'          => $data['Query Interval(s)'] ?? '',
            'querier_expiry_interval' => $data['Querier Expiry Interval(s)'] ?? '',
        ];
    }

    public function setigmpsnooping(Request $request, $hostname)
    {
        $data = $request->validate([
            'igmp_snooping'           => 'required|string|in:enable,disable',
            'dlf_drop'                => 'required|string|in:discard_unknown,transfer_unknown',
            'auto_query'              => 'required|string|in:enable,disable',
            'querier_address'         => 'required|ipv4',
            'query_interval'          => 'required|integer|min:10|max:2147483647',
            'querier_expiry_interval' => 'required|integer|min:10|max:2147483647',
        ]);

        $playbook = "{$this->pluginPath}/playbooks/igmp/igmp_snooping_config_set.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_igmp_snooping_config.yml";

        $output = $this->runAnsiblejs($playbook, $hosts, [
            'igmp_snooping'           => strtolower($data['igmp_snooping']),
            'dlf_drop'                => strtolower($data['dlf_drop']),
            'auto_query'              => strtolower($data['auto_query']),
            'querier_address'         => $data['querier_address'],
            'query_interval'          => $data['query_interval'],
            'querier_expiry_interval' => $data['querier_expiry_interval'],
        ]);

        $result = file_exists($yamlFile) ? $this->parseYamlSafely($yamlFile) : null;
        if (!is_array($result) || ($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? "IGMP snooping configuration failed", $output);
        }

        // igmp_snooping_config_set.yml doesn't echo back applied values in
        // its own output file - refresh the GET cache synchronously so the
        // frontend's reload afterward reflects the change.
        $this->runAnsiblejs("{$this->pluginPath}/playbooks/igmp/igmp_snooping_config_get.yml", $hosts);

        return $this->success([
            "message" => "IGMP snooping configuration updated successfully",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #              IGMP SNOOPING - VLAN CONFIGURATION
    #------------------------------------------------------------
    public function getigmpsnoopingvlan($hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $playbook = "{$this->pluginPath}/playbooks/igmp/igmp_snooping_vlan_config_get.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_igmp_snooping_vlan_show.yml";

        if (file_exists($yamlFile)) {
            $cached = $this->parseYamlSafely($yamlFile);

            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "entries" => is_array($cached['vlans'] ?? null) ? $cached['vlans'] : [],
                "cached"  => true,
            ]);
        }

        $output = $this->runAnsiblejs($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("IGMP snooping VLAN output file not found", $output);
        }

        $data = $this->parseYamlSafely($yamlFile);

        return $this->success([
            "entries" => is_array($data['vlans'] ?? null) ? $data['vlans'] : [],
            "cached"  => false,
        ]);
    }

    public function setigmpsnoopingvlan(Request $request, $hostname)
    {
        $data = $request->validate([
            'vlan_id'              => 'required|integer|min:1|max:4094',
            'status_snooping_vlan' => 'required|string|in:enable,disable',
            'immediate_leave'      => 'required|string|in:enable,disable',
            'member_port'          => ['required', 'string'],
        ]);

        $playbook = "{$this->pluginPath}/playbooks/igmp/igmp_snooping_vlan_config_set.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_igmp_snooping_vlan_config.yml";

        $output = $this->runAnsiblejs($playbook, $hosts, [
            'vlan_id'              => $data['vlan_id'],
            'status_snooping_vlan' => strtolower($data['status_snooping_vlan']),
            'immediate_leave'      => strtolower($data['immediate_leave']),
            'member_port'          => strtolower($data['member_port']),
        ]);

        $result = file_exists($yamlFile) ? $this->parseYamlSafely($yamlFile) : null;
        if (!is_array($result) || ($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? "IGMP snooping VLAN configuration failed", $output);
        }

        $this->runAnsiblejs("{$this->pluginPath}/playbooks/igmp/igmp_snooping_vlan_config_get.yml", $hosts);

        return $this->success([
            "message" => "IGMP snooping VLAN {$data['vlan_id']} configuration updated successfully",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #              IGMP SNOOPING - MULTICAST GROUPS
    #------------------------------------------------------------
    // igmp_snooping_multicast_address_list_get_set.yml (despite its name)
    // is SET-only - it toggles a single static VLAN/IP/port entry and has
    // no read capability, so it's paired here with
    // igmp_snooping_multicast_list_info_get.yml (a completely separate
    // playbook, "show ip igmp-snooping group") for the table's data.
    public function getigmpmulticastgroups($hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $playbook = "{$this->pluginPath}/playbooks/igmp/igmp_snooping_multicast_list_info_get.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_igmp_snooping_multicast_group_show.yml";

        if (file_exists($yamlFile)) {
            $cached = $this->parseYamlSafely($yamlFile);

            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "entries" => is_array($cached['groups'] ?? null) ? $cached['groups'] : [],
                "cached"  => true,
            ]);
        }

        $output = $this->runAnsiblejs($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("IGMP multicast group output file not found", $output);
        }

        $data = $this->parseYamlSafely($yamlFile);

        return $this->success([
            "entries" => is_array($data['groups'] ?? null) ? $data['groups'] : [],
            "cached"  => false,
        ]);
    }

    public function setigmpmulticastaddress(Request $request, $hostname)
    {
        $data = $request->validate([
            'vlan_id'    => 'required|integer|min:1|max:4094',
            'ip_address' => ['required', 'string', 'regex:/^(22[4-9]|23[0-9])\.\d{1,3}\.\d{1,3}\.\d{1,3}$/'],
            'port'       => ['required', 'string', 'in:g0/1,g0/2,g0/3,g0/4,g0/5,g0/6,g0/7,g0/8,g0/9,g0/10'],
            'action'     => 'required|string|in:enable,disable',
        ]);

        $playbook = "{$this->pluginPath}/playbooks/igmp/igmp_snooping_multicast_address_list_get_set.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_igmp_snooping_multicast.yml";

        $output = $this->runAnsiblejs($playbook, $hosts, [
            'vlan_id'    => $data['vlan_id'],
            'ip_address' => $data['ip_address'],
            'port'       => $data['port'],
            'action'     => strtolower($data['action']),
        ]);

        $result = file_exists($yamlFile) ? $this->parseYamlSafely($yamlFile) : null;
        if (!is_array($result) || ($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? "IGMP multicast static entry update failed", $output);
        }

        $this->runAnsiblejs("{$this->pluginPath}/playbooks/igmp/igmp_snooping_multicast_list_info_get.yml", $hosts);

        return $this->success([
            "message" => "IGMP multicast static entry updated successfully",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #              IGMP SNOOPING - VLAN FILTERS
    #------------------------------------------------------------
    public function getigmpvlanfilters($hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $playbook = "{$this->pluginPath}/playbooks/igmp/igmp_snooping_vlan_filter_get.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_igmp_snooping_vlan_filter_get.yml";

        if (file_exists($yamlFile)) {
            $cached = $this->parseYamlSafely($yamlFile);

            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "entries" => is_array($cached['vlan_filters'] ?? null) ? $cached['vlan_filters'] : [],
                "cached"  => true,
            ]);
        }

        $output = $this->runAnsiblejs($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("IGMP VLAN filter output file not found", $output);
        }

        $data = $this->parseYamlSafely($yamlFile);

        return $this->success([
            "entries" => is_array($data['vlan_filters'] ?? null) ? $data['vlan_filters'] : [],
            "cached"  => false,
        ]);
    }

    public function setigmpvlanfilter(Request $request, $hostname)
    {
        $data = $request->validate([
            'vlan_id'    => 'required|integer|min:1|max:4094',
            'ip_address' => ['required', 'string', 'regex:/^(22[4-9]|23[0-9])\.\d{1,3}\.\d{1,3}\.\d{1,3}$/'],
        ]);

        $playbook = "{$this->pluginPath}/playbooks/igmp/igmp_snooping_vlan_filter_set.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_igmp_snooping_vlan_filter.yml";

        $output = $this->runAnsiblejs($playbook, $hosts, [
            'vlan_id'    => $data['vlan_id'],
            'ip_address' => $data['ip_address'],
        ]);

        $result = file_exists($yamlFile) ? $this->parseYamlSafely($yamlFile) : null;
        if (!is_array($result) || ($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? "IGMP VLAN filter add failed", $output);
        }

        $this->runAnsiblejs("{$this->pluginPath}/playbooks/igmp/igmp_snooping_vlan_filter_get.yml", $hosts);

        return $this->success([
            "message" => "IGMP VLAN filter added successfully",
            "raw"     => $output,
        ]);
    }

    public function deleteigmpvlanfilter(Request $request, $hostname)
    {
        $data = $request->validate([
            'vlan_id'    => 'required|integer|min:1|max:4094',
            'ip_address' => ['required', 'string', 'regex:/^(22[4-9]|23[0-9])\.\d{1,3}\.\d{1,3}\.\d{1,3}$/'],
        ]);

        $playbook = "{$this->pluginPath}/playbooks/igmp/igmp_snooping_vlan_filter_delete.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_igmp_snooping_vlan_filter_delete.yml";

        $output = $this->runAnsiblejs($playbook, $hosts, [
            'vlan_id'    => $data['vlan_id'],
            'ip_address' => $data['ip_address'],
        ]);

        $result = file_exists($yamlFile) ? $this->parseYamlSafely($yamlFile) : null;
        if (!is_array($result) || ($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? "IGMP VLAN filter delete failed", $output);
        }

        $this->runAnsiblejs("{$this->pluginPath}/playbooks/igmp/igmp_snooping_vlan_filter_get.yml", $hosts);

        return $this->success([
            "message" => "IGMP VLAN filter removed successfully",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #                    ERPS - GET / SET / DELETE
    #------------------------------------------------------------
    public function geterps($hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $playbook = "{$this->pluginPath}/playbooks/ring_protection/geterps.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_erps.yml";

        if (file_exists($yamlFile)) {
            $cached = $this->parseYamlSafely($yamlFile);

            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "entries" => is_array($cached['rings'] ?? null) ? $cached['rings'] : [],
                "cached"  => true,
            ]);
        }

        $output = $this->runAnsiblejs($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("ERPS output file not found", $output);
        }

        $data = $this->parseYamlSafely($yamlFile);

        return $this->success([
            "entries" => is_array($data['rings'] ?? null) ? $data['rings'] : [],
            "cached"  => false,
        ]);
    }

    public function seterps(Request $request, $hostname)
    {
        $rules = [
            'operation' => 'required|string|in:add,edit,delete',
            'ring_id'   => 'required|integer|min:1|max:239',
        ];

        if ($request->input('operation') !== 'delete') {
            $rules['control_vlan'] = 'required|integer|min:1|max:4094';
            $rules['wtr_time']     = 'required|integer|min:0|max:720';
            $rules['guard_time']   = 'required|integer|min:0|max:2000|multiple_of:10';
            $rules['send_time']    = 'required|integer|min:1|max:10';
        }

        if ($request->input('operation') === 'add') {
            $rules['port1']      = 'required|string';
            $rules['port2']      = 'required|string|different:port1';
            $rules['port1_role'] = 'required|string|in:ring-port,rpl';
            $rules['port2_role'] = 'required|string|in:ring-port,rpl|different:port1_role';
        }

        $data = $request->validate($rules);

        $playbook = "{$this->pluginPath}/playbooks/ring_protection/seterps.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $extraVars = array_filter([
            'operation'    => $data['operation'],
            'ring_id'      => $data['ring_id'],
            'control_vlan' => $data['control_vlan'] ?? null,
            'wtr_time'     => $data['wtr_time'] ?? null,
            'guard_time'   => $data['guard_time'] ?? null,
            'send_time'    => $data['send_time'] ?? null,
            // EDIT never touches port configuration (the playbook itself
            // documents this - existing ports remain unchanged), so ports
            // are only ever sent for ADD.
            'port1'        => $data['operation'] === 'add' ? ($data['port1'] ?? null) : null,
            'port1_role'   => $data['operation'] === 'add' ? ($data['port1_role'] ?? null) : null,
            'port2'        => $data['operation'] === 'add' ? ($data['port2'] ?? null) : null,
            'port2_role'   => $data['operation'] === 'add' ? ($data['port2_role'] ?? null) : null,
        ], fn ($value) => $value !== null && $value !== '');

        $output = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        if (stripos($output, 'FAILED!') !== false) {
            return $this->error("ERPS {$data['operation']} failed for ring {$data['ring_id']}", $output);
        }

        // Refresh the GET cache synchronously so the frontend's reload
        // afterward reflects the change immediately.
        $this->runAnsiblejs("{$this->pluginPath}/playbooks/ring_protection/geterps.yml", $hosts);

        return $this->success([
            "message" => "ERPS ring {$data['ring_id']} {$data['operation']} completed successfully",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #              ETHERNET RING (EAPS) - GET / SET / DELETE
    #------------------------------------------------------------
    private const ETHERNET_RING_PORTS = [
        'None',
        'GigaEthernet0/1', 'GigaEthernet0/2', 'GigaEthernet0/3',
        'GigaEthernet0/6', 'GigaEthernet0/7', 'GigaEthernet0/8',
        'TenGigabitEthernet0/1', 'TenGigabitEthernet0/2',
        'TenGigabitEthernet0/3', 'TenGigabitEthernet0/4',
        'p1',
    ];

    public function getethernetring($hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $playbook = "{$this->pluginPath}/playbooks/ring_protection/getethernet.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_etherring.yml";

        if (file_exists($yamlFile)) {
            $cached = $this->parseYamlSafely($yamlFile);

            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "entries" => is_array($cached['rings'] ?? null) ? $cached['rings'] : [],
                "cached"  => true,
            ]);
        }

        $output = $this->runAnsiblejs($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("Ethernet Ring output file not found", $output);
        }

        $data = $this->parseYamlSafely($yamlFile);

        return $this->success([
            "entries" => is_array($data['rings'] ?? null) ? $data['rings'] : [],
            "cached"  => false,
        ]);
    }

    public function setethernetring(Request $request, $hostname)
    {
        $portRule = 'nullable|string|in:' . implode(',', self::ETHERNET_RING_PORTS);

        $rules = [
            'operation' => 'required|string|in:add,edit,delete',
            'ring_id'   => 'required|integer|min:1|max:32',
        ];

        if ($request->input('operation') === 'add') {
            $rules['node_type']        = 'required|string|in:Master Node,Transit Node';
            $rules['control_vlan']     = 'required|integer|min:1|max:4094';
            $rules['hello_time']       = 'required|integer|min:1|max:10';
            $rules['fail_time']        = 'required|integer|min:3|max:30';
            $rules['pre_forward_time'] = 'required|integer|min:3|max:30';
            $rules['primary_port']     = 'required|string|in:' . implode(',', self::ETHERNET_RING_PORTS);
            $rules['secondary_port']   = 'required|string|in:' . implode(',', self::ETHERNET_RING_PORTS);
        } elseif ($request->input('operation') === 'edit') {
            $rules['node_type']        = 'nullable|string|in:Master Node,Transit Node';
            $rules['control_vlan']     = 'nullable|integer|min:1|max:4094';
            $rules['hello_time']       = 'nullable|integer|min:1|max:10';
            $rules['fail_time']        = 'nullable|integer|min:3|max:30';
            $rules['pre_forward_time'] = 'nullable|integer|min:3|max:30';
            $rules['primary_port']     = $portRule;
            $rules['secondary_port']   = $portRule;
        }

        $rules['ring_description'] = 'nullable|string|max:64';

        $data = $request->validate($rules);

        $playbook = "{$this->pluginPath}/playbooks/ring_protection/setethernet.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $extraVars = array_filter([
            'operation'        => $data['operation'],
            'ring_id'          => $data['ring_id'],
            'node_type'        => $data['node_type'] ?? null,
            'ring_description' => $data['ring_description'] ?? null,
            'control_vlan'     => $data['control_vlan'] ?? null,
            'hello_time'       => $data['hello_time'] ?? null,
            'fail_time'        => $data['fail_time'] ?? null,
            'pre_forward_time' => $data['pre_forward_time'] ?? null,
            'primary_port'     => $data['primary_port'] ?? null,
            'secondary_port'   => $data['secondary_port'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        $output = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        if (stripos($output, 'FAILED!') !== false) {
            return $this->error("Ethernet Ring {$data['operation']} failed for ring {$data['ring_id']}", $output);
        }

        $this->runAnsiblejs("{$this->pluginPath}/playbooks/ring_protection/getethernet.yml", $hosts);

        return $this->success([
            "message" => "Ethernet Ring {$data['ring_id']} {$data['operation']} completed successfully",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #               SPANNING TREE (STP) - GET / SET
    #------------------------------------------------------------
    private function stpPlaybook(string $name): string
    {
        return "{$this->pluginPath}/playbooks/stp/{$name}.yml";
    }

    /**
     * Cached GET for the STP playbooks. Several set playbooks overwrite the
     * same output file as their GET (setpvst -> _pvst.yml, setmstinstance ->
     * _mstinstance.yml, setstpportconfiguration -> _stp_port_configuration.yml)
     * with only a status, so the saved file is used only when it still holds
     * $key - otherwise the GET is run live.
     */
    private function stpCachedGet(string $hostname, string $playbook, string $outputName, string $key, callable $format)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_{$outputName}.yml";
        $cached   = file_exists($yamlFile) ? $this->parseYamlSafely($yamlFile) : null;

        if (is_array($cached) && isset($cached[$key])) {
            $this->runAnsibleAsync($this->stpPlaybook($playbook), $hosts);

            return $this->success(["data" => $format($cached), "cached" => true]);
        }

        $output = $this->runAnsiblejs($this->stpPlaybook($playbook), $hosts);
        $data   = file_exists($yamlFile) ? $this->parseYamlSafely($yamlFile) : null;

        if (!is_array($data) || !isset($data[$key])) {
            return $this->error($data['error'] ?? "Failed to read STP configuration from the switch", $output);
        }

        return $this->success(["data" => $format($data), "cached" => false]);
    }

    /**
     * Run an STP set playbook. Failure is taken from the PLAY RECAP; for the
     * playbooks that never fail a task (setmstp, setmstinstance) the status
     * they write to $statusName is checked as well. The stale status file is
     * removed first so an earlier run's SUCCESS can't be mistaken for this one.
     */
    private function stpRunSet(string $hostname, string $playbook, array $extraVars, string $label, ?string $statusName = null)
    {
        $hosts      = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $statusFile = $statusName ? "{$this->pluginPath}/output/{$hostname}_{$statusName}.yml" : null;

        if ($statusFile) {
            @unlink($statusFile);
        }

        $output = $this->runAnsiblejs($this->stpPlaybook($playbook), $hosts, $extraVars);

        if ($this->ansiblePlaybookFailed($output) || stripos($output, 'FAILED!') !== false) {
            return $this->error("{$label} failed", $output);
        }

        if ($statusFile) {
            $result = file_exists($statusFile) ? $this->parseYamlSafely($statusFile) : null;
            if (!is_array($result) || strtoupper($result['status'] ?? '') !== 'SUCCESS') {
                return $this->error($result['error'] ?? "{$label} failed", $output);
            }
        }

        return null;
    }

    /**
     * getpvst.yml reports the protocol the way "show spanning-tree" prints
     * it (e.g. "RSTP(2004)", "Rapid") - map it to the mode the GUI selects.
     */
    private function stpModeFromProtocol(string $protocol): ?string
    {
        $p = strtolower($protocol);

        return match (true) {
            str_contains($p, 'mst')                                => 'MSTP',
            str_contains($p, 'rstp')                               => 'RSTP',
            str_contains($p, 'pvst') || str_contains($p, 'rapid')  => 'PVST',
            str_contains($p, 'sstp') || str_contains($p, 'stp')    => 'SSTP',
            default                                                => null,
        };
    }

    public function getstpglobal($hostname)
    {
        return $this->stpCachedGet($hostname, 'getpvst', 'pvst', 'root_stp_configuration', function (array $d) {
            $root  = $d['root_stp_configuration'] ?? [];
            $local = $d['local_stp_configuration'] ?? [];

            return [
                'protocol'       => (string) ($local['protocol_type'] ?? ''),
                'mode'           => $this->stpModeFromProtocol((string) ($local['protocol_type'] ?? '')),
                'bpdu_terminal'  => strtolower($local['bpdu_terminal'] ?? '') === 'enable' ? 'Enable' : 'Disable',
                'loop_guard'     => strtolower($local['loop_guard'] ?? '') === 'enable' ? 'Enable' : 'Disable',
                'bridge_mac'     => $local['mac_address'] ?? null,
                'root'           => [
                    'priority'      => $root['spanning_tree_priority'] ?? null,
                    'mac_address'   => $root['mac_address'] ?? null,
                    'hello_time'    => $root['hello_time'] ?? null,
                    'max_age'       => $root['max_age'] ?? null,
                    'forward_delay' => $root['forward_delay'] ?? null,
                ],
                'ports'          => array_map(fn ($port) => [
                    'interface' => $port['interface'] ?? null,
                    'role'      => $port['role'] ?? null,
                    'status'    => $port['status'] ?? null,
                    'cost'      => $port['cost'] ?? null,
                    'priority'  => $port['priority_number'] ?? null,
                    'type'      => $port['type'] ?? null,
                ], array_values(array_filter(
                    is_array($d['stp_ports_state'] ?? null) ? $d['stp_ports_state'] : [],
                    fn ($port) => ($port['interface'] ?? 'None') !== 'None'
                ))),
            ];
        });
    }

    public function setstpglobal(Request $request, $hostname)
    {
        $mode = strtoupper((string) $request->input('protocol'));

        $rules = [
            'protocol'      => 'required|string|in:SSTP,RSTP,MSTP,PVST',
            'bpdu_terminal' => 'required|string|in:Enable,Disable',
            'loop_guard'    => 'required|string|in:Enable,Disable',
        ];

        if (in_array($mode, ['SSTP', 'RSTP', 'MSTP'], true)) {
            $rules['hello_time']    = 'required|integer|min:1|max:10';
            $rules['max_age']       = 'required|integer|min:6|max:40';
            $rules['forward_delay'] = 'required|integer|min:4|max:30';
        }

        if (in_array($mode, ['SSTP', 'RSTP'], true)) {
            $rules['priority'] = 'required|integer|min:0|max:61440|multiple_of:4096';
        }

        if ($mode === 'MSTP') {
            $rules['network_diameter']  = 'required|integer|min:2|max:7';
            $rules['max_hops']          = 'required|integer|min:6|max:40';
            $rules['mst_compatibility'] = 'required|string|in:Enable,Disable';
        }

        $data = $request->validate($rules);

        // Each mode has its own playbook, with its own variable names.
        [$playbook, $extraVars, $statusName] = match ($mode) {
            'SSTP' => ['setstp', [
                'protocol'      => 'SSTP',
                'priority'      => $data['priority'],
                'hello_time'    => $data['hello_time'],
                'max_age'       => $data['max_age'],
                'forward_delay' => $data['forward_delay'],
                'bpdu_terminal' => $data['bpdu_terminal'],
                'loop_guard'    => $data['loop_guard'],
            ], null],
            'RSTP' => ['setrstp', [
                'protocol_type'          => 'RSTP',
                'spanning_tree_priority' => $data['priority'],
                'hello_time'             => $data['hello_time'],
                'max_age'                => $data['max_age'],
                'forward_delay'          => $data['forward_delay'],
                'bpdu_terminal'          => $data['bpdu_terminal'],
                'loop_guard'             => $data['loop_guard'],
            ], null],
            'MSTP' => ['setmstp', [
                'protocol'          => 'MSTP',
                'hello_time'        => $data['hello_time'],
                'max_age'           => $data['max_age'],
                'forward_delay'     => $data['forward_delay'],
                'network_diameter'  => $data['network_diameter'],
                'max_hops'          => $data['max_hops'],
                'mst_compatibility' => $data['mst_compatibility'],
                'bpdu_terminal'     => $data['bpdu_terminal'],
                'loop_guard'        => $data['loop_guard'],
            ], 'mstp'],
            'PVST' => ['setpvst', [
                'protocol_type' => 'PVST',
                'bpdu_terminal' => $data['bpdu_terminal'],
                'loop_guard'    => $data['loop_guard'],
            ], null],
        };

        $error = $this->stpRunSet($hostname, $playbook, $extraVars, "{$mode} configuration", $statusName);

        if ($error) {
            return $error;
        }

        $this->runAnsiblejs($this->stpPlaybook('getpvst'), "{$this->pluginPath}/hosts/{$hostname}.yml");

        return $this->success(["message" => "Spanning tree set to {$mode} successfully"]);
    }

    public function getstpmst($hostname)
    {
        return $this->stpCachedGet($hostname, 'getmstinstance', 'mstinstance', 'mst_region', fn (array $d) => [
            'name'      => (string) ($d['mst_region']['name'] ?? ''),
            'revision'  => $d['mst_region']['revision'] ?? null,
            'instances' => array_map(fn ($instance) => [
                'instance_id' => $instance['instance_id'] ?? null,
                'vlan_ids'    => (string) ($instance['vlan_ids'] ?? ''),
            ], is_array($d['mst_instance_info'] ?? null) ? $d['mst_instance_info'] : []),
        ]);
    }

    public function setstpmst(Request $request, $hostname)
    {
        // Values go into the ansible-playbook command line, so text fields
        // only allow characters that are safe there and on the switch CLI.
        $data = $request->validate([
            'mst_name'                     => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9_.-]+$/'],
            'mst_revision'                 => 'required|integer|min:0|max:65535',
            'mst_instance'                 => 'required|integer|min:0|max:15',
            'mst_vlan'                     => ['required', 'string', 'regex:/^[0-9]+(-[0-9]+)?(,[0-9]+(-[0-9]+)?)*$/'],
            'mst_priority'                 => 'required|integer|min:0|max:61440|multiple_of:4096',
            'mst_ports'                    => 'present|array',
            'mst_ports.*.interface_type'   => 'required|string|in:GigaEthernet,TGigaEthernet,Port-aggregator',
            'mst_ports.*.interface_id'     => ['required', 'string'],
            'mst_ports.*.cost'             => 'required|integer|min:1|max:200000000',
            'mst_ports.*.port_priority'    => 'required|integer|min:0|max:240|multiple_of:16',
        ]);

        $error = $this->stpRunSet($hostname, 'setmstinstance', [
            'mst_name'     => $data['mst_name'],
            'mst_revision' => (int) $data['mst_revision'],
            'mst_instance' => (int) $data['mst_instance'],
            'mst_vlan'     => $data['mst_vlan'],
            'mst_priority' => (int) $data['mst_priority'],
            'mst_ports'    => array_map(fn ($port) => [
                'interface_type' => $port['interface_type'],
                'interface_id'   => $port['interface_id'],
                'cost'           => (int) $port['cost'],
                'port_priority'  => (int) $port['port_priority'],
            ], $data['mst_ports']),
        ], "MST instance {$data['mst_instance']} configuration", 'mstinstance');

        if ($error) {
            return $error;
        }

        $this->runAnsiblejs($this->stpPlaybook('getmstinstance'), "{$this->pluginPath}/hosts/{$hostname}.yml");

        return $this->success(["message" => "MST instance {$data['mst_instance']} configured successfully"]);
    }

    public function getstpport($hostname)
    {
        return $this->stpCachedGet($hostname, 'getstpportconfiguration', 'stp_port_configuration', 'interfaces', fn (array $d) => array_map(fn ($row) => [
            'port'             => $row['port'] ?? null,
            'interface'        => $row['device_interface'] ?? ($row['port'] ?? null),
            'protocol_status'  => $row['protocol_status'] ?? null,
            'priority'         => $row['priority'] ?? null,
            'path_cost'        => $row['path_cost'] ?? null,
            'edge_port'        => $row['edge_port'] ?? null,
            'rstp_ring'        => $row['rstp_ring'] ?? null,
            'bpdu_filter'      => $row['bpdu_filter'] ?? null,
        ], is_array($d['interfaces'] ?? null) ? $d['interfaces'] : []));
    }

    public function setstpport(Request $request, $hostname)
    {
        $toggle = 'nullable|string|in:Enable,Disable';

        $data = $request->validate([
            'operation'       => 'required|string|in:set,delete',
            'interface'       => ['required', 'string'],
            'protocol_status' => $toggle,
            'priority'        => 'nullable|integer|min:0|max:240|multiple_of:16',
            'path_cost'       => 'nullable|integer|min:1|max:65535',
            'edge_port'       => $toggle,
            'rstp_ring'       => $toggle,
            'bpdu_filter'     => $toggle,
        ]);

        // setstpportconfiguration.yml only applies the fields it's given.
        $extraVars = $data['operation'] === 'delete'
            ? ['operation' => 'delete', 'interface' => $data['interface']]
            : array_filter($data, fn ($value) => $value !== null && $value !== '');

        $error = $this->stpRunSet($hostname, 'setstpportconfiguration', $extraVars, "STP port configuration for {$data['interface']}");

        if ($error) {
            return $error;
        }

        $this->runAnsiblejs($this->stpPlaybook('getstpportconfiguration'), "{$this->pluginPath}/hosts/{$hostname}.yml");

        $verb = $data['operation'] === 'delete' ? 'reset' : 'updated';

        return $this->success(["message" => "STP port {$data['interface']} {$verb} successfully"]);
    }

    public function getstpportguard($hostname)
    {
        return $this->stpCachedGet($hostname, 'getportguardconfiguration', 'port_guard_configuration', 'interfaces', fn (array $d) => array_map(fn ($row) => [
            'port'       => $row['port'] ?? null,
            'interface'  => $row['device_interface'] ?? ($row['port'] ?? null),
            'bpdu_guard' => strtolower($row['bpdu_guard'] ?? '') === 'enable' ? 'Enable' : 'Disable',
            // The GET reports no guard as "Disable"; the set calls it "none".
            'guard'      => in_array(strtolower($row['guard'] ?? ''), ['loop', 'root'], true) ? strtolower($row['guard']) : 'none',
        ], is_array($d['interfaces'] ?? null) ? $d['interfaces'] : []));
    }

    public function setstpportguard(Request $request, $hostname)
    {
        // setportguardconfiguration.yml only supports GigaEthernet / TGigaEthernet.
        $data = $request->validate([
            'interface'  => ['required', 'string'],
            'bpdu_guard' => 'required|string|in:Enable,Disable',
            'guard'      => 'required|string|in:loop,root,none',
        ]);

        $error = $this->stpRunSet($hostname, 'setportguardconfiguration', $data, "Port guard configuration for {$data['interface']}", 'port_guard_set');

        if ($error) {
            return $error;
        }

        $this->runAnsiblejs($this->stpPlaybook('getportguardconfiguration'), "{$this->pluginPath}/hosts/{$hostname}.yml");

        return $this->success(["message" => "Port guard for {$data['interface']} updated successfully"]);
    }

    #------------------------------------------------------------
    #                 DHCP SNOOPING - GET / SET / DELETE
    #------------------------------------------------------------
    private function dhcpPlaybook(string $name): string
    {
        return "{$this->pluginPath}/playbooks/dhcp_snooping/{$name}.yml";
    }

    /**
     * Cached GET: return the last saved output immediately and refresh it in
     * the background, or run the playbook synchronously the first time.
     */
    private function dhcpCachedGet(string $hostname, string $playbook, string $outputName, callable $format)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_{$outputName}.yml";

        if (file_exists($yamlFile)) {
            $cached = $this->parseYamlSafely($yamlFile);

            $this->runAnsibleAsync($this->dhcpPlaybook($playbook), $hosts);

            return $this->success(["data" => $format($cached ?? []), "cached" => true]);
        }

        $output = $this->runAnsiblejs($this->dhcpPlaybook($playbook), $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("DHCP snooping output file not found", $output);
        }

        return $this->success(["data" => $format($this->parseYamlSafely($yamlFile) ?? []), "cached" => false]);
    }

    /**
     * Run a set/delete playbook and check its own output file's status. The
     * stale file is removed first so an earlier run's "success" can't be
     * mistaken for this one.
     */
    private function dhcpRunSet(string $hostname, string $playbook, string $outputName, array $extraVars, string $label)
    {
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_{$outputName}.yml";

        @unlink($yamlFile);

        $output = $this->runAnsiblejs($this->dhcpPlaybook($playbook), $hosts, array_filter(
            $extraVars,
            fn ($value) => $value !== null && $value !== ''
        ));

        $result = file_exists($yamlFile) ? $this->parseYamlSafely($yamlFile) : null;

        if (stripos($output, 'FAILED!') !== false || !is_array($result) || ($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? "{$label} failed", $output);
        }

        return null;
    }

    /**
     * dhcp_binding_port_list_get.yml (static) and
     * dhcp_binding_port_applied_list_get.yml (dynamic) both write
     * <host>_dhcp_binding_details.yml, so they are never cached and are run
     * one at a time per switch under this lock.
     */
    private function dhcpBindingGet(string $hostname, string $playbook): ?array
    {
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_dhcp_binding_details.yml";
        $lock     = fopen("{$this->pluginPath}/tmp/{$hostname}_dhcp_binding.lock", 'c');

        flock($lock, LOCK_EX);
        try {
            @unlink($yamlFile);
            $this->runAnsiblejs($this->dhcpPlaybook($playbook), $hosts);

            return file_exists($yamlFile) ? $this->parseYamlSafely($yamlFile) : null;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function getdhcpglobal($hostname)
    {
        return $this->dhcpCachedGet($hostname, 'dhcp_global_config_get', 'dhcp_global_config_get', fn (array $d) => [
            'dhcp_snooping'          => strtolower($d['DHCP Snooping Global configuration'] ?? '') === 'enable' ? 'enable' : 'disable',
            'update_interval'        => $d['Update Interval To Save the Port Binding Relationship'] ?? '',
            'filter_upper_interface' => strtolower($d['Filter Packet Port From Upper Interface'] ?? '') === 'enable' ? 'enable' : 'disable',
            'option82_format'        => strtolower($d['Option82 Information Format'] ?? '') ?: 'disable',
        ]);
    }

    public function setdhcpglobal(Request $request, $hostname)
    {
        // dhcp_global_config_set.yml requires all four even when snooping is
        // Disable (it then only sends "no ip dhcp-relay snooping").
        $data = $request->validate([
            'dhcp_snooping'          => 'required|string|in:enable,disable',
            'update_interval'        => 'required|integer|min:2|max:1440',
            'filter_upper_interface' => 'required|string|in:enable,disable',
            'option82_format'        => 'required|string|in:disable,snmp-ifindex,hn-type,cm-type,hw-type,manual',
        ]);

        $error = $this->dhcpRunSet($hostname, 'dhcp_global_config_set', 'dhcp_global_config', [
            'dhcp_snooping'          => ucfirst($data['dhcp_snooping']),
            'update_interval'        => $data['update_interval'],
            'filter_upper_interface' => ucfirst($data['filter_upper_interface']),
            'option82_format'        => $data['option82_format'] === 'disable' ? 'Disable' : $data['option82_format'],
        ], 'DHCP snooping global configuration');

        if ($error) {
            return $error;
        }

        $this->runAnsiblejs($this->dhcpPlaybook('dhcp_global_config_get'), "{$this->pluginPath}/hosts/{$hostname}.yml");

        return $this->success(["message" => "DHCP snooping global configuration updated successfully"]);
    }

    public function getdhcpvlan($hostname)
    {
        return $this->dhcpCachedGet($hostname, 'dhcp_vlan_config_get', 'dhcp_vlan_config_get', fn (array $d) => [
            'dhcp_vlan'          => (string) ($d['Enable DHCP Snooping VLAN'] ?? ''),
            'arp_vlan'           => (string) ($d['Enable Dynamic ARP Inspection VLAN'] ?? ''),
            'verify_source_vlan' => (string) ($d['Enable Verify Source VLAN'] ?? ''),
        ]);
    }

    public function setdhcpvlan(Request $request, $hostname)
    {
        // old_* is whatever the switch currently has (from the GET) - the set
        // playbook removes it before applying the new VLAN. It may be a list
        // or range like "10,20-30".
        $vlanList = ['nullable', 'string', 'regex:/^[0-9]+(-[0-9]+)?(,[0-9]+(-[0-9]+)?)*$/'];

        $data = $request->validate([
            'new_dhcp_vlan'          => 'required|integer|min:1|max:4094',
            'new_arp_vlan'           => 'required|integer|min:1|max:4094',
            'new_verify_source_vlan' => 'required|integer|min:1|max:4094',
            'old_dhcp_vlan'          => $vlanList,
            'old_arp_vlan'           => $vlanList,
            'old_verify_source_vlan' => $vlanList,
        ]);

        $error = $this->dhcpRunSet($hostname, 'dhcp_vlan_config_set', 'dhcp_vlan_config', $data, 'DHCP snooping VLAN configuration');

        if ($error) {
            return $error;
        }

        $this->runAnsiblejs($this->dhcpPlaybook('dhcp_vlan_config_get'), "{$this->pluginPath}/hosts/{$hostname}.yml");

        return $this->success(["message" => "DHCP snooping VLAN configuration updated successfully"]);
    }

    public function getdhcpinterface($hostname)
    {
        return $this->dhcpCachedGet($hostname, 'dhcp_interface_config_get', 'dhcp_interface_config_get', fn (array $d) => array_map(fn ($row) => [
            'port'            => $row['Port'] ?? null,
            'dhcp_trust'      => $row['DHCP Trust Port'] ?? 'Distrust',
            'arp_trust'       => $row['ARP Inspection Trust Port'] ?? 'Distrust',
            'ip_source_trust' => $row['IP Source Trust Port'] ?? 'Distrust',
        ], is_array($d['interfaces'] ?? null) ? $d['interfaces'] : []));
    }

    public function setdhcpinterface(Request $request, $hostname)
    {
        $data = $request->validate([
            'port'            => ['required', 'string', 'regex:/^t?g\d+\/\d+$/i'],
            'dhcp_trust'      => 'required|string|in:Trust,Distrust',
            'arp_trust'       => 'required|string|in:Trust,Distrust',
            'ip_source_trust' => 'required|string|in:Trust,Distrust',
        ]);

        $port = strtolower($data['port']);

        $error = $this->dhcpRunSet($hostname, 'dhcp_interface_config_set', 'dhcp_interface_config', [
            ($data['dhcp_trust'] === 'Trust' ? 'dhcp_trust_ports' : 'dhcp_distrust_ports')                => $port,
            ($data['arp_trust'] === 'Trust' ? 'arp_trust_ports' : 'arp_distrust_ports')                   => $port,
            ($data['ip_source_trust'] === 'Trust' ? 'ip_source_trust_ports' : 'ip_source_distrust_ports') => $port,
        ], "DHCP snooping interface configuration for {$port}");

        if ($error) {
            return $error;
        }

        $this->runAnsiblejs($this->dhcpPlaybook('dhcp_interface_config_get'), "{$this->pluginPath}/hosts/{$hostname}.yml");

        return $this->success(["message" => "DHCP snooping interface {$port} updated successfully"]);
    }

    public function getdhcpoption82($hostname)
    {
        return $this->dhcpCachedGet($hostname, 'dhcp_option82_interface_get', 'dhcp_option82_interface_get', fn (array $d) => array_map(fn ($row) => [
            'port'            => $row['Port'] ?? null,
            'option_type'     => $row['Option Type'] ?? '',
            'packets_options' => $row['Option82 Packets Operate Options'] ?? '',
        ], is_array($d['interfaces'] ?? null) ? $d['interfaces'] : []));
    }

    public function setdhcpoption82(Request $request, $hostname)
    {
        // The playbooks only accept g0/1 - g0/10.
        $rules = [
            'operation' => 'required|string|in:set,delete',
            'port'      => ['required', 'string', 'regex:/^g0\/([1-9]|10)$/'],
        ];

        if ($request->input('operation') === 'set') {
            $rules['drop']     = 'required|string|in:enable,disable';
            $rules['replace']  = 'required|string|in:enable,disable';
            $rules['transmit'] = 'required|string|in:enable,disable';

            foreach (['circuit_id', 'remote_id', 'vendor_specific'] as $field) {
                $rules["{$field}_type"] = "nullable|string|in:string,hex|required_with:{$field}_value";
                // Values go into the ansible-playbook command line, so only
                // allow characters that are safe there and on the switch CLI.
                $rules["{$field}_value"] = [
                    'nullable', 'string', 'max:64', "required_with:{$field}_type",
                    'regex:/^[A-Za-z0-9._:\/-]+$/',
                ];
            }
        }

        $data = $request->validate($rules);

        if ($data['operation'] === 'set') {
            foreach (['circuit_id', 'remote_id', 'vendor_specific'] as $field) {
                if (($data["{$field}_type"] ?? '') === 'hex'
                    && !preg_match('/^[0-9a-fA-F]{2}(-[0-9a-fA-F]{2})*$/', $data["{$field}_value"] ?? '')) {
                    return $this->error(str_replace('_', ' ', ucfirst($field)) . " value must be hex byte pairs like aa-bb-cc-dd", null);
                }
            }

            $error = $this->dhcpRunSet($hostname, 'dhcp_option82_interface_set', 'dhcp_option82_interface_config', [
                'port'                  => $data['port'],
                'circuit_id_type'       => $data['circuit_id_type'] ?? null,
                'circuit_id_value'      => $data['circuit_id_value'] ?? null,
                'remote_id_type'        => $data['remote_id_type'] ?? null,
                'remote_id_value'       => $data['remote_id_value'] ?? null,
                'vendor_specific_type'  => $data['vendor_specific_type'] ?? null,
                'vendor_specific_value' => $data['vendor_specific_value'] ?? null,
                'drop'                  => ucfirst($data['drop']),
                'replace'               => ucfirst($data['replace']),
                'transmit'              => ucfirst($data['transmit']),
            ], "DHCP Option82 configuration for {$data['port']}");
        } else {
            $error = $this->dhcpRunSet($hostname, 'dhcp_option82_interface_delete', 'dhcp_option82_interface_delete', [
                'port' => $data['port'],
            ], "DHCP Option82 delete for {$data['port']}");
        }

        if ($error) {
            return $error;
        }

        $this->runAnsiblejs($this->dhcpPlaybook('dhcp_option82_interface_get'), "{$this->pluginPath}/hosts/{$hostname}.yml");

        $verb = $data['operation'] === 'set' ? 'updated' : 'cleared';

        return $this->success(["message" => "DHCP Option82 settings for {$data['port']} {$verb} successfully"]);
    }

    public function getdhcpbinding($hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $data = $this->dhcpBindingGet($hostname, 'dhcp_binding_port_list_get');

        if (!is_array($data) || ($data['status'] ?? null) !== 'success') {
            return $this->error($data['error'] ?? "Failed to read DHCP binding port list", null);
        }

        return $this->success(["data" => array_map(fn ($row) => [
            'mac_address' => $row['MAC Address'] ?? null,
            'ip_address'  => $row['IP Address'] ?? null,
            'port'        => $row['Port'] ?? null,
            'vlan_id'     => $row['VLAN'] ?? null,
        ], is_array($data['bindings'] ?? null) ? $data['bindings'] : [])]);
    }

    public function getdhcpbindingapplied($hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $data = $this->dhcpBindingGet($hostname, 'dhcp_binding_port_applied_list_get');

        if (!is_array($data) || ($data['status'] ?? null) !== 'success') {
            return $this->error($data['error'] ?? "Failed to read DHCP binding table", null);
        }

        return $this->success(["data" => is_array($data['bindings'] ?? null) ? $data['bindings'] : []]);
    }

    public function setdhcpbinding(Request $request, $hostname)
    {
        $rules = [
            'operation'   => 'required|string|in:add,delete',
            'mac_address' => ['required', 'string', 'regex:/^([0-9A-Fa-f]{2}:){5}[0-9A-Fa-f]{2}$/'],
            'ip_address'  => 'required|ipv4',
            'vlan_id'     => 'required|integer|min:1|max:4094',
        ];

        if ($request->input('operation') === 'add') {
            $rules['port'] = ['required', 'string', 'regex:/^t?g\d+\/\d+$/i'];
        }

        $data = $request->validate($rules);

        $vars = [
            'mac_address' => strtolower($data['mac_address']),
            'ip_address'  => $data['ip_address'],
            'vlan_id'     => $data['vlan_id'],
        ];

        $error = $data['operation'] === 'add'
            ? $this->dhcpRunSet($hostname, 'dhcp_binding_port_list_set', 'dhcp_port_list_config', $vars + ['port' => strtolower($data['port'])], "DHCP binding add")
            : $this->dhcpRunSet($hostname, 'dhcp_binding_port_list_delete', 'dhcp_binding_port_list_delete', $vars, "DHCP binding delete");

        if ($error) {
            return $error;
        }

        $verb = $data['operation'] === 'add' ? 'added' : 'deleted';

        return $this->success(["message" => "DHCP binding {$data['mac_address']} / {$data['ip_address']} {$verb} successfully"]);
    }

    #------------------------------------------------------------
    #                PRIVATE VLAN - GET / SET / DELETE
    #------------------------------------------------------------
    /**
     * setprivatevlan.yml / setprivatevlanport.yml overwrite the same output
     * files their GET playbooks write, with just "SUCCESS"/"FAILED". So a
     * cache file is only usable when it still holds the GET's list.
     */
    private function getPrivateVlanCached(string $playbook, string $hostname, string $yamlFile, string $key)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $hosts  = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $cached = file_exists($yamlFile) ? $this->parseYamlSafely($yamlFile) : null;

        if (is_array($cached[$key] ?? null)) {
            $this->runAnsibleAsync($playbook, $hosts);

            return ['entries' => $cached[$key], 'cached' => true];
        }

        $output = $this->runAnsiblejs($playbook, $hosts);
        $data   = file_exists($yamlFile) ? $this->parseYamlSafely($yamlFile) : null;

        if (!is_array($data)) {
            return $this->error("Private VLAN output file not found", $output);
        }

        return ['entries' => is_array($data[$key] ?? null) ? $data[$key] : [], 'cached' => false];
    }

    public function getprivatevlan($hostname)
    {
        $result = $this->getPrivateVlanCached(
            "{$this->pluginPath}/playbooks/private_vlan/getprivatevlan.yml",
            $hostname,
            "{$this->pluginPath}/output/{$hostname}_privatevlan.yml",
            'private_vlan'
        );

        if (!is_array($result)) {
            return $result;
        }

        $result['entries'] = array_map(fn ($vlan) => [
            'vlan_id'                 => $vlan['vlan_id'] ?? null,
            'vlan_type'               => $vlan['vlan_type'] ?? null,
            'associated_primary_vlan' => $vlan['associated_primary_vlan'] ?? '',
        ], $result['entries']);

        return $this->success($result);
    }

    public function setprivatevlan(Request $request, $hostname)
    {
        $rules = [
            'operation' => 'required|string|in:add,delete',
            'vlan_id'   => 'required|integer|min:1|max:4094',
        ];

        if ($request->input('operation') === 'add') {
            $rules['vlan_type'] = 'required|string|in:primary,community,isolated';
            // setprivatevlan.yml sends "private-vlan community|isolated <assoc>"
            // without checking assoc is set, so require it here.
            $rules['associated_primary_vlan'] = 'required_unless:vlan_type,primary|nullable|integer|min:1|max:4094|different:vlan_id';
        }

        $data = $request->validate($rules);

        $playbook = "{$this->pluginPath}/playbooks/private_vlan/setprivatevlan.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_privatevlan.yml";

        $output = $this->runAnsiblejs($playbook, $hosts, array_filter([
            'operation'               => $data['operation'],
            'vlan_id'                 => $data['vlan_id'],
            'vlan_type'               => $data['vlan_type'] ?? null,
            'associated_primary_vlan' => ($data['vlan_type'] ?? 'primary') === 'primary' ? null : ($data['associated_primary_vlan'] ?? null),
        ], fn ($value) => $value !== null && $value !== ''));

        $status = file_exists($yamlFile) ? trim(file_get_contents($yamlFile)) : null;

        // Refresh the GET cache synchronously - the set playbook just
        // overwrote it with its SUCCESS/FAILED status.
        $this->runAnsiblejs("{$this->pluginPath}/playbooks/private_vlan/getprivatevlan.yml", $hosts);

        if (stripos($output, 'FAILED!') !== false || $status !== 'SUCCESS') {
            return $this->error("Private VLAN {$data['operation']} failed for VLAN {$data['vlan_id']}", $output);
        }

        return $this->success([
            "message" => "Private VLAN {$data['vlan_id']} {$data['operation']} completed successfully",
            "raw"     => $output,
        ]);
    }

    public function getprivatevlanport($hostname)
    {
        $result = $this->getPrivateVlanCached(
            "{$this->pluginPath}/playbooks/private_vlan/getprivatevlanport.yml",
            $hostname,
            "{$this->pluginPath}/output/{$hostname}_privatevlanport.yml",
            'private_vlan_port'
        );

        if (!is_array($result)) {
            return $result;
        }

        // ext-yaml reads a bare "No"/"Yes" as a boolean.
        $yesNo = fn ($value) => is_bool($value) ? ($value ? 'Yes' : 'No') : (strtolower((string) $value) === 'yes' ? 'Yes' : 'No');

        $result['entries'] = array_map(fn ($port) => [
            'port'                   => $port['port'] ?? null,
            'vlan'                   => $port['vlan'] ?? null,
            'private_vlan_port_mode' => $port['private_vlan_port_mode'] ?? null,
            'primary_vlan'           => $port['primary_vlan'] ?? '',
            'secondary_vlan'         => $port['secondary_vlan'] ?? '',
            'outgoing_segment_tag'   => $yesNo($port['outcoming_segment_with_tag'] ?? 'No'),
            'tag_pvid'               => $port['tag_pvid'] ?? '',
            'tag_priority'           => $port['tag_priority'] ?? '',
        ], $result['entries']);

        return $this->success($result);
    }

    public function setprivatevlanport(Request $request, $hostname)
    {
        $data = $request->validate([
            'port'                   => ['required', 'string', 'regex:/^t?g\d+\/\d+$/i'],
            'port_vlan'              => 'required|integer|min:1|max:4094',
            'private_vlan_port_mode' => 'required|string|in:regular,host,promiscuous',
            'primary_vlan'           => 'required_unless:private_vlan_port_mode,regular|nullable|integer|min:1|max:4094',
            'secondary_vlan'         => 'required_unless:private_vlan_port_mode,regular|nullable|integer|min:1|max:4094|different:primary_vlan',
            'outgoing_segment_tag'   => 'required|string|in:Yes,No',
            'tag_pvid'               => 'nullable|integer|min:1|max:4094',
            'tag_priority'           => 'nullable|integer|min:0|max:7',
        ]);

        $isRegular = $data['private_vlan_port_mode'] === 'regular';

        $playbook = "{$this->pluginPath}/playbooks/private_vlan/setprivatevlanport.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_privatevlanport.yml";

        $output = $this->runAnsiblejs($playbook, $hosts, array_filter([
            'port'                   => strtolower($data['port']),
            'port_vlan'              => $data['port_vlan'],
            'private_vlan_port_mode' => $data['private_vlan_port_mode'],
            'primary_vlan'           => $isRegular ? null : $data['primary_vlan'],
            'secondary_vlan'         => $isRegular ? null : $data['secondary_vlan'],
            'outgoing_segment_tag'   => $data['outgoing_segment_tag'],
            'tag_pvid'               => $data['tag_pvid'] ?? null,
            'tag_priority'           => $data['tag_priority'] ?? null,
        ], fn ($value) => $value !== null && $value !== ''));

        $status = file_exists($yamlFile) ? trim(file_get_contents($yamlFile)) : null;

        $this->runAnsiblejs("{$this->pluginPath}/playbooks/private_vlan/getprivatevlanport.yml", $hosts);

        if (stripos($output, 'FAILED!') !== false || $status !== 'SUCCESS') {
            return $this->error("Private VLAN port configuration failed for {$data['port']}", $output);
        }

        return $this->success([
            "message" => "Private VLAN port {$data['port']} updated successfully",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #                 IPv6 MLD SNOOPING - GET / SET
    #------------------------------------------------------------
    /**
     * ipv6_mld_snooping_get.yml nests the six fields under "configuration",
     * as "Enable"/"Disable" - lowercase them for the frontend <select>s.
     */
    private function formatMldSnooping(?array $data): ?array
    {
        $config = $data['configuration'] ?? null;
        if (!is_array($config)) {
            return null;
        }

        $toggle = fn ($value) => strtolower((string) $value) === 'enable' ? 'enable' : 'disable';

        return [
            'mld_snooping'       => $toggle($config['mld_snooping'] ?? ''),
            'router_age_timer'   => $config['router_age_timer'] ?? '',
            'response_age_timer' => $config['response_age_timer'] ?? '',
            'querier'            => $toggle($config['querier'] ?? ''),
            'querier_address'    => $config['querier_address'] ?? '',
            'solicitation'       => $toggle($config['solicitation'] ?? ''),
        ];
    }

    public function getmldsnooping($hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $playbook = "{$this->pluginPath}/playbooks/ipv6_mld_snooping/ipv6_mld_snooping_get.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_ipv6_mld_snooping_get.yml";

        if (file_exists($yamlFile)) {
            $cached = $this->parseYamlSafely($yamlFile);

            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "mld"    => $this->formatMldSnooping($cached),
                "cached" => true,
            ]);
        }

        $output = $this->runAnsiblejs($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("IPv6 MLD snooping output file not found", $output);
        }

        return $this->success([
            "mld"    => $this->formatMldSnooping($this->parseYamlSafely($yamlFile)),
            "cached" => false,
        ]);
    }

    public function setmldsnooping(Request $request, $hostname)
    {
        // ipv6_mld_snooping_set.yml requires and validates both timers even
        // when mld_snooping is Disable, so they're always required here.
        $data = $request->validate([
            'mld_snooping'       => 'required|string|in:enable,disable',
            'router_age_timer'   => 'required|integer|min:10|max:2147483647',
            'response_age_timer' => 'required|integer|min:10|max:2147483647',
            'querier'            => 'required|string|in:enable,disable',
            'querier_address'    => 'nullable|ipv6',
            'solicitation'       => 'required|string|in:enable,disable',
        ]);

        $playbook = "{$this->pluginPath}/playbooks/ipv6_mld_snooping/ipv6_mld_snooping_set.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_ipv6_mld_snooping.yml";

        $output = $this->runAnsiblejs($playbook, $hosts, array_filter([
            'mld_snooping'       => ucfirst($data['mld_snooping']),
            'router_age_timer'   => $data['router_age_timer'],
            'response_age_timer' => $data['response_age_timer'],
            'querier'            => ucfirst($data['querier']),
            'querier_address'    => $data['querier_address'] ?? null,
            'solicitation'       => ucfirst($data['solicitation']),
        ], fn ($value) => $value !== null && $value !== ''));

        $result = file_exists($yamlFile) ? $this->parseYamlSafely($yamlFile) : null;
        if (stripos($output, 'FAILED!') !== false || !is_array($result) || ($result['status'] ?? null) !== 'success') {
            return $this->error($result['error'] ?? "IPv6 MLD snooping configuration failed", $output);
        }

        $this->runAnsiblejs("{$this->pluginPath}/playbooks/ipv6_mld_snooping/ipv6_mld_snooping_get.yml", $hosts);

        return $this->success([
            "message" => "IPv6 MLD snooping configuration updated successfully",
            "raw"     => $output,
        ]);
    }

    #------------------------------------------------------------
    #        MULTIPLE RING PROTECTION (MEAPS) - GET / SET / DELETE
    #------------------------------------------------------------
    private const MEAPS_RING_PORTS = [
        'none',
        'g0/1', 'g0/2', 'g0/3', 'g0/4', 'g0/5',
        'g0/6', 'g0/7', 'g0/8', 'g0/9', 'g0/10',
    ];

    /**
     * multiple_ring_protection_get.yml writes GUI-style keys ("Domain ID",
     * "Failed Time", ...) - map them to snake_case for the frontend.
     */
    private function formatMultipleRing(array $ring): array
    {
        return [
            'domain_id'        => $ring['Domain ID'] ?? null,
            'ring_id'          => $ring['Ring ID'] ?? null,
            'ring_type'        => $ring['Ring Type'] ?? null,
            'node_type'        => $ring['Node Type'] ?? null,
            'control_vlan'     => $ring['Control VLAN'] ?? null,
            'hello_time'       => $ring['Hello Time'] ?? null,
            'fail_time'        => $ring['Failed Time'] ?? null,
            'pre_forward_time' => $ring['Pre Forward Time'] ?? null,
            'primary_port'     => $ring['Primary Port'] ?? null,
            'secondary_port'   => $ring['Secondary Port'] ?? null,
        ];
    }

    public function getmultiplering($hostname)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $playbook = "{$this->pluginPath}/playbooks/multiple_ring_protection/multiple_ring_protection_get.yml";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";
        $yamlFile = "{$this->pluginPath}/output/{$hostname}_multiple_ring_protection_get.yml";

        if (file_exists($yamlFile)) {
            $cached = $this->parseYamlSafely($yamlFile);

            $this->runAnsibleAsync($playbook, $hosts);

            return $this->success([
                "entries" => array_map([$this, 'formatMultipleRing'], is_array($cached['rings'] ?? null) ? $cached['rings'] : []),
                "cached"  => true,
            ]);
        }

        $output = $this->runAnsiblejs($playbook, $hosts);

        if (!file_exists($yamlFile)) {
            return $this->error("Multiple Ring Protection output file not found", $output);
        }

        $data = $this->parseYamlSafely($yamlFile);

        return $this->success([
            "entries" => array_map([$this, 'formatMultipleRing'], is_array($data['rings'] ?? null) ? $data['rings'] : []),
            "cached"  => false,
        ]);
    }

    public function setmultiplering(Request $request, $hostname)
    {
        $portRule = 'required|string|in:' . implode(',', self::MEAPS_RING_PORTS);

        $rules = [
            'operation' => 'required|string|in:add,edit,delete',
            'domain_id' => 'required|integer|min:0|max:3',
            'ring_id'   => 'required|integer|min:0|max:7',
        ];

        if ($request->input('operation') !== 'delete') {
            // edit playbook requires ring_type/node_type too - it verifies
            // they match the existing ring and refuses to change them.
            $rules['ring_type']        = 'required|string|in:major ring,sub ring';
            $rules['node_type']        = 'required|string|in:master node,transit node,edge node,assistant node';
            $rules['control_vlan']     = 'required|integer|min:1|max:4094';
            $rules['hello_time']       = 'required|integer|min:1|max:10';
            $rules['fail_time']        = 'required|integer|min:3|max:30';
            $rules['pre_forward_time'] = 'required|integer|min:3|max:30';
            $rules['primary_port']     = $portRule;
            $rules['secondary_port']   = $portRule;
        }

        $data = $request->validate($rules);

        if ($data['operation'] !== 'delete'
            && $data['primary_port'] !== 'none'
            && $data['primary_port'] === $data['secondary_port']) {
            return $this->error("Primary and Secondary Port must be different", null);
        }

        $playbook = match ($data['operation']) {
            'add'    => 'multiple_ring_protection_set.yml',
            'edit'   => 'multiple_ring_protection_edit.yml',
            'delete' => 'multiple_ring_protection_delete.yml',
        };
        $playbook = "{$this->pluginPath}/playbooks/multiple_ring_protection/{$playbook}";
        $hosts    = "{$this->pluginPath}/hosts/{$hostname}.yml";

        $extraVars = array_filter([
            'domain_id'        => $data['domain_id'],
            'ring_id'          => $data['ring_id'],
            'ring_type'        => $data['ring_type'] ?? null,
            'node_type'        => $data['node_type'] ?? null,
            'control_vlan'     => $data['control_vlan'] ?? null,
            'hello_time'       => $data['hello_time'] ?? null,
            'fail_time'        => $data['fail_time'] ?? null,
            'pre_forward_time' => $data['pre_forward_time'] ?? null,
            'primary_port'     => $data['primary_port'] ?? null,
            'secondary_port'   => $data['secondary_port'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        $output = $this->runAnsiblejs($playbook, $hosts, $extraVars);

        $ringLabel = "domain {$data['domain_id']} ring {$data['ring_id']}";

        if (stripos($output, 'FAILED!') !== false) {
            return $this->error("Multiple Ring Protection {$data['operation']} failed for {$ringLabel}", $output);
        }

        $this->runAnsiblejs("{$this->pluginPath}/playbooks/multiple_ring_protection/multiple_ring_protection_get.yml", $hosts);

        return $this->success([
            "message" => "Multiple Ring Protection {$ringLabel} {$data['operation']} completed successfully",
            "raw"     => $output,
        ]);
    }

    private function success(array $data)
    {
        return response()->json(["status" => "success"] + $data);
    }

    /**
     * ansible-playbook's PLAY RECAP reports per-host failed=/unreachable= counts;
     * shell_exec() in runAnsible() discards the process exit code, so this is the
     * only signal left in $output to tell a failed run from a successful one.
     */
    private function ansiblePlaybookFailed(string $output): bool
    {
        if (preg_match_all('/\bfailed=(\d+)\b/', $output, $failedMatches)
            && array_sum($failedMatches[1]) > 0) {
            return true;
        }

        if (preg_match_all('/\bunreachable=(\d+)\b/', $output, $unreachableMatches)
            && array_sum($unreachableMatches[1]) > 0) {
            return true;
        }

        return false;
    }

    public function error(string $message, $raw = null)
    {
        if (is_array($raw) || is_object($raw)) {
            $raw = json_encode($raw, JSON_PRETTY_PRINT);
        }

        return response()->json([
            "status" => "error",
            "message" => $message,
            "raw_output" => $raw
        ], 400);
    }

    #------------------------------------------------------------
    #   L3 CONFIGURATION - IPv6 ROUTE / STATIC ROUTE /
    #   VLAN INTERFACE IPv4 / VLAN INTERFACE IPv6 - GET / SET
    #------------------------------------------------------------
    //
    // All values below end up inside the single-quoted --extra-vars JSON
    // that runAnsiblejs() builds, and the set playbooks paste them into
    // double-quoted Python strings and switch CLI commands - so every text
    // field is restricted by strict ip / in / regex rules (never a free
    // string that could carry ' " \ or spaces).
    //
    // Each module has a per-switch lock file. Synchronous GETs and SETs
    // take it with flock(); the background refresh after a cached GET runs
    // under `flock -n` on the same file, so it is skipped instead of
    // overlapping a SET (several set playbooks write the same output file
    // as their GET, with a different shape).

    private const L3_MODULES = [
        'ipv6route'  => ['dir' => 'ipv6routel3',       'get' => 'getipv6route',         'set' => 'setipv6route',         'get_out' => 'ipv6_route',                 'set_out' => 'ipv6route',                  'key' => 'ipv6_route_configuration_list_info', 'label' => 'IPv6 route'],
        'staticroute'=> ['dir' => 'static_route_l3',   'get' => 'getstaticroute',       'set' => 'setstaticroute',       'get_out' => 'staticroute',                'set_out' => 'staticroute',                'key' => 'static_routes',                      'label' => 'Static route'],
        'vlanip'     => ['dir' => 'vlan_interface_IP', 'get' => 'getvlaninterfaceip',   'set' => 'setvlaninterfaceip',   'get_out' => 'vlan_interface_ip_attribute', 'set_out' => 'vlan_interface_ip_attribute', 'key' => 'vlan_interface_ip_attribute',     'label' => 'VLAN interface IPv4'],
        'vlanipv6'   => ['dir' => 'vlan_IPv6_L3',      'get' => 'getvlaninterfaceipv6', 'set' => 'setvlaninterfaceipv6', 'get_out' => 'vlan_interface_ipv6',        'set_out' => 'vlan_interface_ipv6_set',    'key' => 'vlan_interface_ipv6',                'label' => 'VLAN interface IPv6'],
        // Only switchv1alphabridge/100g has these playbooks (igmp_proxy/switchv1alphabridge/100g/).
        'igmpproxy'  => ['dir' => 'igmp_proxy',        'get' => 'getigmpproxy',         'set' => 'setigmpproxy',         'get_out' => 'getigmpproxy',               'set_out' => 'setigmpproxy',               'key' => 'igmp_proxy',                         'label' => 'IGMP proxy'],
    ];

    private const L3_STATIC_INTERFACE_TYPES = ['Interface VLAN', 'Null0', 'Gateway IP Address'];
    private const L3_VLAN_IP_ATTRIBUTES     = ['Manual configuration', 'DHCP Auto configuration'];

    // Batch delete: the single-delete method that handles each item, and the
    // request fields copied from each item.
    private const L3_BATCH_DELETE = [
        'ipv6route'   => ['setipv6route',         ['ipv6_address', 'ipv6_gateway']],
        'staticroute' => ['setstaticroute',       ['dest_ip', 'dest_mask', 'interface_type', 'interface_vlan', 'forwarding_routing_address', 'gateway_ip', 'distance_metric', 'routing_tag']],
        'vlanip'      => ['setvlaninterfaceip',   ['vlan_id']],
        'vlanipv6'    => ['setvlaninterfaceipv6', ['vlan_id']],
    ];

    // While a batch runs, l3RunSet skips its per-item re-read (the batch
    // re-reads once at the end) and the management VLAN check reuses the
    // VLAN table read before the batch started.
    private bool $l3Batch = false;
    private ?array $l3BatchVlanIp = null;

    private function l3Playbook(string $module, string $which, ?string $hostname = null): string
    {
        $m = self::L3_MODULES[$module];

        return $this->devicePlaybook("{$m['dir']}/{$m[$which]}.yml", $hostname);
    }

    /** Path of a playbook relative to playbooks/ - e.g. "port_configuration/switchv1alphabridge/100g/getportconfigurationinterfacedata.yml". */
    private function playbookName(string $path): string
    {
        return substr($path, strlen("{$this->pluginPath}/playbooks/"));
    }

    /** The playbook $hostname gets, relative to playbooks/ - e.g. "static_route_l3/switchv1alphabridge/10g/getstaticroute.yml". */
    private function l3PlaybookName(string $module, string $which, string $hostname): string
    {
        return substr($this->l3Playbook($module, $which, $hostname), strlen("{$this->pluginPath}/playbooks/"));
    }

    /**
     * Playbook path for a device - the most specific one that exists:
     *
     *   playbooks/<dir>/<family>/<speed>/<file>   e.g. static_route_l3/switchv1alphabridge/10g/
     *   playbooks/<dir>/<family>/<file>           e.g. static_route_l3/switchv2alphabridge/
     *   playbooks/<dir>/<file>                    common playbook
     *
     * family is the detected OS (os_detection/<os>.yaml) and speed the
     * fastest physical port, both from discovery (App\Services\DeviceCapabilities),
     * so a variant is only needed where a family's or model's CLI differs.
     */
    private function devicePlaybook(string $relative, ?string $hostname): string
    {
        $base = "{$this->pluginPath}/playbooks/" . dirname($relative);
        $file = basename($relative);
        $caps = $hostname ? \App\Services\DeviceCapabilities::forHostname($hostname) : null;

        $candidates = [];
        if (!empty($caps['family'])) {
            if (!empty($caps['speed_slug'])) {
                $candidates[] = "{$base}/{$caps['family']}/{$caps['speed_slug']}/{$file}";
            }
            $candidates[] = "{$base}/{$caps['family']}/{$file}";
        }

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return "{$base}/{$file}";
    }

    /** GET devicecapabilities/{hostname}: family, firmware, speed and ports from discovery. */
    public function devicecapabilities($hostname)
    {
        $caps = \App\Services\DeviceCapabilities::forHostname($hostname);

        return $caps === null
            ? response()->json(["status" => "error", "message" => "Unknown device {$hostname}"], 404)
            : $this->success(["data" => $caps]);
    }

    private function l3OutputFile(string $hostname, string $module, string $which): string
    {
        return "{$this->pluginPath}/output/{$hostname}_" . self::L3_MODULES[$module][$which] . ".yml";
    }

    /**
     * Inventory file for $hostname, or null. The hostname is part of shell
     * commands, so it must look like a host/IP and have an inventory file.
     */
    private function l3Hosts(string $hostname): ?string
    {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $hostname)) {
            return null;
        }

        $hosts = "{$this->pluginPath}/hosts/{$hostname}.yml";

        return file_exists($hosts) ? $hosts : null;
    }

    private function l3LockPath(string $hostname, string $module): string
    {
        return "{$this->pluginPath}/tmp/{$hostname}_l3_{$module}.lock";
    }

    /**
     * Run $fn holding the module's lock. $waited tells $fn whether another
     * run (background refresh or SET) held the lock first.
     */
    private function l3WithLock(string $hostname, string $module, callable $fn)
    {
        $lock = @fopen($this->l3LockPath($hostname, $module), 'c');

        if ($lock === false) {
            return $fn(false);
        }

        $waited = false;
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            $waited = true;
            flock($lock, LOCK_EX);
        }

        try {
            return $fn($waited);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function l3RunAsync(string $hostname, string $module, string $hosts): void
    {
        $lock = escapeshellarg($this->l3LockPath($hostname, $module));
        $cmd  = "source {$this->venv} && flock -n {$lock} ansible-playbook -i {$hosts} " . $this->l3Playbook($module, 'get', $hostname) . " > /dev/null 2>&1 &";

        shell_exec($cmd);
    }

    private function l3ReadGet(string $hostname, string $module): ?array
    {
        $file = $this->l3OutputFile($hostname, $module, 'get_out');
        $data = file_exists($file) ? $this->parseYamlSafely($file) : null;
        $key  = self::L3_MODULES[$module]['key'];

        if (!is_array($data) || !array_key_exists($key, $data) || strtoupper((string) ($data['status'] ?? '')) !== 'SUCCESS') {
            return null;
        }

        return $data;
    }

    /**
     * Run the GET playbook synchronously (caller holds the lock) and return
     * its parsed output, or null with the ansible output in $output.
     */
    private function l3RunGet(string $hostname, string $module, string $hosts, ?string &$output = null): ?array
    {
        $output = $this->runAnsiblejs($this->l3Playbook($module, 'get', $hostname), $hosts);

        return $this->l3ReadGet($hostname, $module);
    }

    /**
     * Cached GET: serve the saved output (when it still has the GET's shape)
     * and refresh it in the background; ?refresh=1 or no usable file runs
     * the playbook live. ?peek=1 returns the saved output without running
     * anything (falls through to a live read when there is none).
     */
    private function l3CachedGet(Request $request, string $hostname, string $module, callable $format)
    {
        if (!function_exists('yaml_parse_file')) {
            return $this->error("PHP YAML extension missing", null);
        }

        $hosts = $this->l3Hosts($hostname);
        if (!$hosts) {
            return $this->error("Unknown device {$hostname}", null);
        }

        // ?peek=1: re-read the saved file only (the page's follow-up after a
        // cached response, once the background refresh has had time to run).
        if ($request->boolean('peek')) {
            $saved = $this->l3ReadGet($hostname, $module);
            if ($saved !== null) {
                return $this->success([
                    "data"       => $format($saved),
                    "cached"     => false,
                    "updated_at" => @filemtime($this->l3OutputFile($hostname, $module, 'get_out')) ?: null,
                    "playbook"   => $this->l3PlaybookName($module, 'get', $hostname),
                ]);
            }
        }

        if (!$request->boolean('refresh')) {
            $cached = $this->l3ReadGet($hostname, $module);

            if ($cached !== null) {
                $this->l3RunAsync($hostname, $module, $hosts);

                return $this->success([
                    "data"       => $format($cached),
                    "cached"     => true,
                    "updated_at" => @filemtime($this->l3OutputFile($hostname, $module, 'get_out')) ?: null,
                    "playbook"   => $this->l3PlaybookName($module, 'get', $hostname),
                ]);
            }
        }

        $output = null;
        $data   = $this->l3WithLock($hostname, $module, function (bool $waited) use ($hostname, $module, $hosts, &$output) {
            // Someone else just ran the GET (or a SET + GET) - use that result.
            if ($waited && ($fresh = $this->l3ReadGet($hostname, $module)) !== null) {
                return $fresh;
            }

            return $this->l3RunGet($hostname, $module, $hosts, $output);
        });

        if ($data === null) {
            $label = self::L3_MODULES[$module]['label'];

            return $this->error($this->l3ErrorMessage(null, (string) $output, "Failed to read {$label} configuration from the switch"), $output);
        }

        return $this->success([
            "data"       => $format($data),
            "cached"     => false,
            "updated_at" => @filemtime($this->l3OutputFile($hostname, $module, 'get_out')) ?: null,
            "playbook"   => $this->l3PlaybookName($module, 'get', $hostname),
        ]);
    }

    /**
     * Best error text from a failed set: the playbook's own error, the
     * script's "reason:" / "FAILED:" / "ERROR:" line, or an assert msg.
     */
    private function l3ErrorMessage(?array $result, string $output, string $fallback): string
    {
        if (is_array($result) && !empty($result['error'])) {
            return mb_substr(trim((string) $result['error']), 0, 400);
        }

        $patterns = [
            '/reason: (.*?)(?:\\\\n|"|$)/m',
            '/FAILED: (.*?)(?:\\\\n|"|$)/m',
            '/ERROR: (.*?)(?:\\\\n|"|$)/m',
            '/FAILED! => \{.*?"msg": "((?:[^"\\\\]|\\\\.)*)"/s',
            '/UNREACHABLE! => \{.*?"msg": "((?:[^"\\\\]|\\\\.)*)"/s',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $output, $m) && trim($m[1]) !== '') {
                $text = json_decode('"' . $m[1] . '"');

                return mb_substr(trim(is_string($text) ? $text : stripcslashes($m[1])), 0, 400);
            }
        }

        return $fallback;
    }

    /**
     * Run a SET playbook and then refresh its GET, both under the module
     * lock. Failure is taken from the ansible run (failed task / recap)
     * and from the status in the set's own output file, which is removed
     * first so an earlier run can't be mistaken for this one.
     *
     * Returns [errorResponse|null, refreshed GET data|null].
     */
    private function l3RunSet(string $hostname, string $module, array $extraVars, string $label): array
    {
        $hosts = $this->l3Hosts($hostname);
        if (!$hosts) {
            return [$this->error("Unknown device {$hostname}", null), null];
        }

        // Every playbook var is passed as a string: several asserts use
        // `| length`, which fails on JSON integers.
        $extraVars = array_map('strval', array_filter($extraVars, fn ($value) => $value !== null && $value !== ''));

        return $this->l3WithLock($hostname, $module, function () use ($hostname, $module, $hosts, $extraVars, $label) {
            $setFile = $this->l3OutputFile($hostname, $module, 'set_out');
            @unlink($setFile);

            $output = (string) $this->runAnsiblejs($this->l3Playbook($module, 'set', $hostname), $hosts, $extraVars);
            $result = file_exists($setFile) ? $this->parseYamlSafely($setFile) : null;

            $failed = $this->ansiblePlaybookFailed($output)
                || stripos($output, 'FAILED!') !== false
                || stripos($output, 'PLAY RECAP') === false
                || !is_array($result)
                || strtoupper((string) ($result['status'] ?? '')) !== 'SUCCESS';

            if ($failed) {
                // Static route / VLAN IP sets overwrite the GET's file even
                // on failure - re-read the switch so it is valid again.
                $m = self::L3_MODULES[$module];
                if ($m['set_out'] === $m['get_out'] && !$this->l3Batch) {
                    $this->l3RunGet($hostname, $module, $hosts);
                }

                return [$this->error($this->l3ErrorMessage($result, $output, "{$label} failed"), $output), null];
            }

            return [null, $this->l3Batch ? null : $this->l3RunGet($hostname, $module, $hosts)];
        });
    }

    private function l3SetResponse(string $message, ?array $fresh, callable $format)
    {
        if ($this->l3Batch) {
            return $this->success(["message" => $message]);
        }

        return $this->success([
            "message"   => $fresh === null ? "{$message}, but re-reading the switch failed - press Refresh" : $message,
            "data"      => $fresh === null ? null : $format($fresh),
            "refreshed" => $fresh !== null,
        ]);
    }

    private function l3ValidationError(string $field, string $message)
    {
        return response()->json([
            "status"  => "error",
            "message" => $message,
            "errors"  => [$field => [$message]],
        ], 422);
    }

    /** Validation rule: a dotted IPv4 netmask with contiguous bits. */
    private function l3NetmaskRule(bool $allowZero = false): \Closure
    {
        return function ($attribute, $value, $fail) use ($allowZero) {
            if (!is_string($value) || !filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $fail("The {$attribute} must be a dotted netmask such as 255.255.255.0.");

                return;
            }

            $bits = sprintf('%032b', ip2long($value));
            if (str_contains(rtrim($bits, '0'), '0') || (!$allowZero && $value === '0.0.0.0')) {
                $fail("The {$attribute} is not a valid netmask.");
            }
        };
    }

    /** Validation rule: IPv6 prefix X:X::X/<0-128> (the playbooks' regex plus a real address check). */
    private function l3Ipv6PrefixRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            if (!is_string($value) || !preg_match('/^([0-9A-Fa-f:]+)\/([0-9]{1,3})$/', $value, $m)
                || !filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)
                || (int) $m[2] > 128) {
                $fail("The {$attribute} must be an IPv6 prefix such as 2001:db8::/64.");
            }
        };
    }

    /**
     * Addresses the switch is managed on: the device hostname, what it
     * resolves to and the inventory's ansible_host.
     */
    private function l3ManagementIps(string $hostname): array
    {
        $ips = [$hostname];

        $resolved = @gethostbyname($hostname);
        if ($resolved && $resolved !== $hostname) {
            $ips[] = $resolved;
        }

        $inventory = $this->parseYamlSafely("{$this->pluginPath}/hosts/{$hostname}.yml") ?? [];
        array_walk_recursive($inventory, function ($value, $key) use (&$ips) {
            if ($key === 'ansible_host' && is_string($value) && $value !== '') {
                $ips[] = $value;
            }
        });

        return array_values(array_unique(array_filter($ips, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP))));
    }

    /** VLAN ID whose primary IPv4 address is a management address, or null. */
    private function l3ManagementVlan(array $vlanIpData, array $mgmtIps): ?int
    {
        foreach ($vlanIpData['vlan_interface_ip_attribute'] ?? [] as $row) {
            if (in_array((string) ($row['ip_address'] ?? ''), $mgmtIps, true)) {
                return (int) $row['vlan_id'];
            }
        }

        return null;
    }

    /**
     * Current VLAN IPv4 table for the management checks: the saved GET
     * output, or a live read when there is none.
     */
    private function l3CurrentVlanIp(string $hostname): ?array
    {
        if ($this->l3BatchVlanIp !== null) {
            return $this->l3BatchVlanIp;
        }

        $data = $this->l3ReadGet($hostname, 'vlanip');
        if ($data !== null) {
            return $data;
        }

        $hosts = $this->l3Hosts($hostname);

        return $hosts ? $this->l3WithLock($hostname, 'vlanip', fn () => $this->l3RunGet($hostname, 'vlanip', $hosts)) : null;
    }

    /** VLAN IDs known from the saved L2 VLAN list (getvlan.yml) - never runs ansible. */
    private function l3KnownVlans(string $hostname): array
    {
        $data = $this->parseYamlSafely("{$this->pluginPath}/output/{$hostname}_getvlan.yml") ?? [];
        $ids  = [];

        $vlans = is_array($data['vlans'] ?? null) ? $data['vlans'] : [];
        // 100G switches: vlan/switchv1alphabridge/100g/vlan_config/vlan_config_get.yml
        $data100g = $this->parseYamlSafely("{$this->pluginPath}/output/{$hostname}_vlan_config_get.yml") ?? [];
        foreach (is_array($data100g['vlans'] ?? null) ? $data100g['vlans'] : [] as $vlan) {
            $vlans[] = ['id' => $vlan['VlanId'] ?? 0];
        }

        foreach ($vlans as $vlan) {
            $id = (int) ($vlan['id'] ?? 0);
            if ($id >= 1 && $id <= 4094) {
                $ids[] = $id;
            }
        }

        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /* ---------------------------- IGMP PROXY ---------------------------- */

    /** null when this switch has an IGMP proxy playbook, otherwise the error response. */
    private function igmpProxyUnsupported(string $hostname)
    {
        return is_file($this->l3Playbook('igmpproxy', 'get', $hostname))
            ? null
            : $this->error("IGMP proxy is not supported on this switch (only on 100G V1 switches)", null);
    }

    private function formatL3IgmpProxy(array $d, string $hostname): array
    {
        $mappings = [];
        foreach (is_array($d['igmp_proxy'] ?? null) ? $d['igmp_proxy'] : [] as $m) {
            $agent  = (int) ($m['agent_vlan'] ?? 0);
            $client = (int) ($m['client_vlan'] ?? 0);
            if ($agent >= 1 && $client >= 1) {
                $mappings["{$agent}-{$client}"] = ['agent_vlan' => $agent, 'client_vlan' => $client];
            }
        }
        $mappings = array_values($mappings);
        usort($mappings, fn ($a, $b) => [$a['agent_vlan'], $a['client_vlan']] <=> [$b['agent_vlan'], $b['client_vlan']]);

        return [
            'igmp_snooping' => strtolower((string) ($d['igmp_snooping'] ?? 'unknown')),
            'igmp_proxy'    => strtolower((string) ($d['igmp_proxy_status'] ?? 'unknown')),
            'mappings'      => $mappings,
            'known_vlans'   => $this->l3KnownVlans($hostname),
        ];
    }

    /** GET l3/igmpproxy/show/{hostname}: IGMP snooping / proxy state and agent -> client VLAN maps. */
    public function getigmpproxy(Request $request, $hostname)
    {
        if ($unsupported = $this->igmpProxyUnsupported($hostname)) {
            return $unsupported;
        }

        return $this->l3CachedGet($request, $hostname, 'igmpproxy', fn (array $d) => $this->formatL3IgmpProxy($d, $hostname));
    }

    /**
     * POST l3/igmpproxy/set/{hostname}
     *   igmp_snooping:     enable|disable          (optional)
     *   igmp_proxy_status: enable|disable          (optional)
     *   proxy_action:      add|delete + agent_vlan, client_vlan (1-4094)
     * At least one is required. Adding a map creates missing VLANs and turns
     * IGMP snooping on; disabling snooping also disables the proxy.
     */
    public function setigmpproxy(Request $request, $hostname)
    {
        if ($unsupported = $this->igmpProxyUnsupported($hostname)) {
            return $unsupported;
        }

        $data = $request->validate([
            'igmp_snooping'     => 'nullable|string|in:enable,disable',
            'igmp_proxy_status' => 'nullable|string|in:enable,disable',
            'proxy_action'      => 'nullable|string|in:add,delete',
            'agent_vlan'        => 'required_with:proxy_action|nullable|integer|min:1|max:4094',
            'client_vlan'       => 'required_with:proxy_action|nullable|integer|min:1|max:4094|different:agent_vlan',
        ]);

        $snooping = $data['igmp_snooping'] ?? null;
        $proxy    = $data['igmp_proxy_status'] ?? null;
        $action   = $data['proxy_action'] ?? null;

        if (!$snooping && !$proxy && !$action) {
            return $this->l3ValidationError('igmp_snooping', 'Nothing to change: send igmp_snooping, igmp_proxy_status or proxy_action.');
        }
        if ($snooping === 'disable' && ($proxy === 'enable' || $action)) {
            return $this->l3ValidationError('igmp_snooping', 'IGMP proxy needs IGMP snooping: it can\'t be enabled or mapped while snooping is disabled.');
        }

        $vars = ['igmp_snooping' => $snooping, 'igmp_proxy_status' => $proxy];
        if ($action) {
            $vars += ['proxy_action' => $action, 'agent_vlan' => (int) $data['agent_vlan'], 'client_vlan' => (int) $data['client_vlan']];
        }

        [$error, $fresh] = $this->l3RunSet($hostname, 'igmpproxy', $vars, 'IGMP proxy change');
        if ($error) {
            return $error;
        }

        $message = match (true) {
            $action === 'add'    => "Mapped agent VLAN {$data['agent_vlan']} to client VLAN {$data['client_vlan']}",
            $action === 'delete' => "Removed the map agent VLAN {$data['agent_vlan']} -> client VLAN {$data['client_vlan']}",
            $proxy !== null      => 'IGMP proxy ' . ($proxy === 'enable' ? 'enabled' : 'disabled'),
            default              => 'IGMP snooping ' . ($snooping === 'enable' ? 'enabled' : 'disabled'),
        };

        return $this->l3SetResponse($message, $fresh, fn (array $d) => $this->formatL3IgmpProxy($d, $hostname));
    }

    /* ---------------------- DHCP (100G switches) ------------------------ */

    // playbooks/dhcp_config/<dir>/<name>.yml, output/<ip>_<name>.yml
    private const DHCP100G = [
        'function'       => 'dhcp_function_config/dhcp_function_config_get',
        'function_set'   => 'dhcp_function_config/dhcp_function_config_set',
        'pools'          => 'dhcp_pool_config/dhcp_pool_config_get',
        'pool_set'       => 'dhcp_pool_config/dhcp_pool_config_set',
        'pool_edit'      => 'dhcp_pool_config/dhcp_pool_config_edit',
        'pool_delete'    => 'dhcp_pool_config/dhcp_pool_config_delete',
        'bindings'       => 'ip_mac_address_bind/ip_mac_address_bind_get',
        'binding_set'    => 'ip_mac_address_bind/ip_mac_address_bind_set',
        'binding_edit'   => 'ip_mac_address_bind/ip_mac_address_bind_edit',
        'binding_delete' => 'ip_mac_address_bind/ip_mac_address_bind_delete',
        'leases'         => 'dhcp_statistical_info/dhcp_statistical_info_get',
    ];

    /** The dhcp_config playbooks use the 100G CLI ("show ip dhcpd ... json"). */
    private function dhcp100gUnsupported(string $hostname)
    {
        if (!$this->l3Hosts($hostname)) {
            return $this->error("Unknown device {$hostname}", null);
        }
        $caps = \App\Services\DeviceCapabilities::forHostname($hostname);

        return ($caps['speed_slug'] ?? null) === '100g'
            ? null
            : $this->error("This DHCP configuration is only for 100G switches", null);
    }

    private function dhcp100gOutput(string $hostname, string $key): string
    {
        return "{$this->pluginPath}/output/{$hostname}_" . basename(self::DHCP100G[$key]) . ".yml";
    }

    /**
     * Run one dhcp_config playbook under the switch's DHCP lock. Its result
     * file is removed first and must be written by this run with
     * status: success. Returns [errorResponse|null, parsed result|null].
     */
    private function dhcp100gRun(string $hostname, string $key, array $vars = []): array
    {
        return $this->run100gPlaybook(
            $hostname,
            'dhcp100g',
            "{$this->pluginPath}/playbooks/dhcp_config/" . self::DHCP100G[$key] . ".yml",
            $this->dhcp100gOutput($hostname, $key),
            $vars
        );
    }

    /**
     * Run one of the 100G "<x>_get/_set.yml" playbooks (they print JSON and
     * save output/<ip>_<name>.yml with status: success) under the switch's
     * $lock. The result file is removed first, so only a file written by
     * this run counts. Returns [errorResponse|null, parsed result|null].
     */
    private function run100gPlaybook(string $hostname, string $lock, string $playbook, string $file, array $vars = [], bool $keepEmpty = false): array
    {
        $hosts = $this->l3Hosts($hostname);
        if (!$hosts) {
            return [$this->error("Unknown device {$hostname}", null), null];
        }

        return $this->l3WithLock($hostname, $lock, function () use ($playbook, $file, $vars, $hosts, $keepEmpty) {
            if (is_file($file)) {
                unlink($file);
            }

            // $keepEmpty: the playbook needs empty strings (e.g. "" clears a VLAN list)
            $vars   = $keepEmpty ? array_map(fn ($v) => $v ?? '', $vars) : array_filter($vars, fn ($v) => $v !== null && $v !== '' && $v !== []);
            $output = (string) $this->runAnsiblejs($playbook, $hosts, $vars);
            $result = is_file($file) ? $this->parseYamlSafely($file) : null;

            if (!is_array($result) || strtolower((string) ($result['status'] ?? '')) !== 'success' || $this->ansiblePlaybookFailed($output)) {
                return [$this->error($this->l3ErrorMessage(null, $output, 'The switch did not answer'), $output), null];
            }

            return [null, $result];
        });
    }

    private function formatDhcp100g(string $key, array $d): array
    {
        $split = fn ($v) => array_values(array_filter(array_map('trim', explode(',', (string) $v)), 'strlen'));

        switch ($key) {
            case 'function':
                return [
                    'function'  => (string) ($d['DHCP Function'] ?? 'Disable'),
                    'server_ip' => $d['DHCP Server IP'] ?? null,
                ];
            case 'pools':
                return array_map(function ($p) use ($split) {
                    $lease = (string) ($p['Lease time'] ?? '');
                    preg_match('/(\d+)Day(\d+)Hour(\d+)Minute/i', $lease, $m);
                    $segments = [];
                    foreach ($split($p['Address Segment'] ?? '') as $seg) {
                        [$start, $end] = array_pad(array_map('trim', explode('-', $seg, 2)), 2, '');
                        $segments[] = ['start' => $start, 'end' => $end ?: $start];
                    }
                    $gw  = $split($p['Gateway'] ?? '');
                    $dns = $split($p['DNS'] ?? '');

                    return [
                        'pool_name' => (string) ($p['Pool Name'] ?? ''),
                        'network'   => (string) ($p['Network'] ?? ''),
                        'net_mask'  => (string) ($p['Net mask'] ?? ''),
                        'segments'  => $segments,
                        'master_gateway' => $gw[0] ?? '', 'backup_gateway' => $gw[1] ?? '',
                        'master_dns_server' => $dns[0] ?? '', 'backup_dns_server' => $dns[1] ?? '',
                        'lease'     => $lease,
                        // "lease infinite" has no day/hour/minute values
                        'forever'   => $lease === '' || (bool) preg_match('/forever|infinite/i', $lease) || ($m && (int) $m[1] + (int) $m[2] + (int) $m[3] === 0),
                        'lease_days' => (int) ($m[1] ?? 0), 'lease_hours' => (int) ($m[2] ?? 0), 'lease_minutes' => (int) ($m[3] ?? 0),
                    ];
                }, is_array($d['pools'] ?? null) ? $d['pools'] : []);
            case 'bindings':
                return array_map(fn ($b) => [
                    'pool_name'   => (string) ($b['Name'] ?? ''),
                    'ip_address'  => (string) ($b['IP Address'] ?? ''),
                    'mac_address' => (string) ($b['MAC Address'] ?? ''),
                ], is_array($d['bindings'] ?? null) ? $d['bindings'] : []);
            case 'leases':
                return array_map(fn ($l) => [
                    'ip_address'  => (string) ($l['IP Address'] ?? ''),
                    'mac_address' => (string) ($l['MAC Address'] ?? ''),
                    'hostname'    => (string) ($l['User Hostname'] ?? ''),
                    'start'       => (string) ($l['Leases Starting Time'] ?? ''),
                    'end'         => (string) ($l['Leases End Time'] ?? ''),
                ], is_array($d['leases'] ?? null) ? $d['leases'] : []);
        }

        return [];
    }

    /**
     * GET l3/dhcp100g/show/{section}/{hostname}   section: function|pools|bindings|leases
     * ?cached=1 returns the last saved result without contacting the switch
     * (404-style error when there is none); otherwise the switch is read live.
     */
    public function getdhcp100g(Request $request, $section, $hostname)
    {
        if (!in_array($section, ['function', 'pools', 'bindings', 'leases'], true)) {
            return $this->error("Unknown DHCP section {$section}", null);
        }
        if ($unsupported = $this->dhcp100gUnsupported($hostname)) {
            return $unsupported;
        }

        if ($request->boolean('cached')) {
            $file  = $this->dhcp100gOutput($hostname, $section);
            $saved = is_file($file) ? $this->parseYamlSafely($file) : null;

            return is_array($saved) && strtolower((string) ($saved['status'] ?? '')) === 'success'
                ? $this->success(['data' => $this->formatDhcp100g($section, $saved), 'cached' => true, 'updated_at' => filemtime($file)])
                : $this->error('No saved data yet', null);
        }

        [$error, $result] = $this->dhcp100gRun($hostname, $section);

        return $error ?: $this->success(['data' => $this->formatDhcp100g($section, $result), 'cached' => false, 'updated_at' => time()]);
    }

    /**
     * POST l3/dhcp100g/set/{hostname}
     *   action: function | pool_set | pool_edit | pool_delete | binding_set | binding_edit | binding_delete
     * Returns the re-read section (function, pools or bindings) as data.
     */
    public function setdhcp100g(Request $request, $hostname)
    {
        if ($unsupported = $this->dhcp100gUnsupported($hostname)) {
            return $unsupported;
        }

        $action = (string) $request->input('action');
        $ip     = ['required', 'ipv4'];
        $pool   = ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9_.-]+$/'];
        $mac    = ['required', 'string', 'regex:/^([0-9A-Fa-f]{2}[:-]){5}[0-9A-Fa-f]{2}$/'];
        $poolRules = [
            'pool_name' => $pool, 'network' => $ip, 'net_mask' => ['required', 'string', $this->l3NetmaskRule(false)],
            'master_gateway' => 'nullable|ipv4', 'backup_gateway' => 'nullable|ipv4',
            'master_dns_server' => 'nullable|ipv4', 'backup_dns_server' => 'nullable|ipv4',
            'lease_type' => 'required|in:Forever,Custom',
            'lease_days' => 'required_if:lease_type,Custom|nullable|integer|min:0|max:365',
            'lease_hours' => 'required_if:lease_type,Custom|nullable|integer|min:0|max:23',
            'lease_minutes' => 'required_if:lease_type,Custom|nullable|integer|min:0|max:59',
            'address_segments' => 'required|array|min:1|max:8',
            'address_segments.*.start' => $ip, 'address_segments.*.end' => $ip,
        ];

        [$rules, $section, $message] = match ($action) {
            'function'       => [['dhcp_function' => 'required|in:Disable,SERVER,RELAY', 'dhcp_server_ip' => 'required_if:dhcp_function,RELAY|nullable|ipv4'], 'function', 'DHCP function set'],
            'pool_set'       => [$poolRules, 'pools', 'DHCP pool saved'],
            'pool_edit'      => [$poolRules + ['old_pool_name' => $pool], 'pools', 'DHCP pool updated'],
            'pool_delete'    => [['pool_names' => 'required|array|min:1', 'pool_names.*' => $pool], 'pools', 'DHCP pool deleted'],
            'binding_set'    => [['pool_name' => $pool, 'ip_address' => $ip, 'mac_address' => $mac], 'bindings', 'IP-MAC binding added'],
            'binding_edit'   => [['pool_name' => $pool, 'old_ip_address' => $ip, 'ip_address' => $ip, 'mac_address' => $mac], 'bindings', 'IP-MAC binding updated'],
            'binding_delete' => [['bindings' => 'required|array|min:1', 'bindings.*.pool_name' => $pool, 'bindings.*.ip_address' => $ip], 'bindings', 'IP-MAC binding deleted'],
            default          => [null, null, null],
        };
        if ($rules === null) {
            return $this->l3ValidationError('action', 'Unknown action.');
        }

        $vars = $request->validate($rules);
        $key  = $action === 'function' ? 'function_set' : $action;

        if (isset($vars['mac_address'])) {
            $vars['mac_address'] = strtolower(str_replace('-', ':', $vars['mac_address']));
        }
        if (isset($vars['address_segments'])) {
            foreach ($vars['address_segments'] as $seg) {
                if (ip2long($seg['start']) > ip2long($seg['end'])) {
                    return $this->l3ValidationError('address_segments', "Address segment {$seg['start']} - {$seg['end']}: start must not be after end.");
                }
            }
            $vars['address_segments'] = array_values($vars['address_segments']);
        }
        if (($vars['lease_type'] ?? null) === 'Forever') {
            unset($vars['lease_days'], $vars['lease_hours'], $vars['lease_minutes']);
        }

        [$error] = $this->dhcp100gRun($hostname, $key, $vars);
        if ($error) {
            return $error;
        }

        [$readError, $fresh] = $this->dhcp100gRun($hostname, $section);

        return $this->success([
            'message' => $readError ? "{$message}, but re-reading the switch failed - press Refresh" : $message,
            'section' => $section,
            'data'    => $readError ? null : $this->formatDhcp100g($section, $fresh),
        ]);
    }

    /* ---------------------- LLDP (100G switches) ------------------------ */

    // playbooks/lldp/switchv1alphabridge/100g/<path>.yml -> output/<ip>_<basename>.yml
    private const LLDP100G = [
        'base'       => 'lldp_base_config/lldp_base_config_get',
        'base_set'   => 'lldp_base_config/lldp_base_config_set',
        'ports'      => 'lldp_config/lldp_port_config/lldp_port_config_get',
        'port_edit'  => 'lldp_config/lldp_port_config/lldp_port_config_edit',
        'neighbours' => 'lldp_neighbour_info/lldp_neighbour_info_get',
        'statistics' => 'lldp_statistics/lldp_statistics_get',
    ];

    private function lldp100gFile(string $hostname, string $key): string
    {
        return "{$this->pluginPath}/output/{$hostname}_" . basename(self::LLDP100G[$key]) . ".yml";
    }

    private function lldp100gRun(string $hostname, string $key, array $vars = []): array
    {
        return $this->run100gPlaybook(
            $hostname,
            'lldp100g',
            "{$this->pluginPath}/playbooks/lldp/switchv1alphabridge/100g/" . self::LLDP100G[$key] . ".yml",
            $this->lldp100gFile($hostname, $key),
            $vars
        );
    }

    private function lldp100gUnsupported(string $hostname)
    {
        if (!$this->l3Hosts($hostname)) {
            return $this->error("Unknown device {$hostname}", null);
        }
        $caps = \App\Services\DeviceCapabilities::forHostname($hostname);

        return ($caps['family'] ?? null) === 'switchv1alphabridge' && ($caps['speed_slug'] ?? null) === '100g'
            ? null
            : $this->error("This LLDP configuration is only for 100G V1 switches", null);
    }

    private function formatLldp100g(string $key, array $d): array
    {
        $list = fn (string $k) => is_array($d[$k] ?? null) ? $d[$k] : [];

        switch ($key) {
            case 'base':
                return [
                    'enable_lldp' => strcasecmp((string) ($d['Enable LLDP'] ?? ''), 'Enable') === 0 ? 'Enable' : 'Disable',
                    'holdtime'    => (int) ($d['HoldTime'] ?? 0),
                    'reinit'      => (int) ($d['Reinit'] ?? 0),
                    'send_period' => (int) ($d['Send Period'] ?? 0),
                ];
            case 'ports':
                return array_map(fn ($p) => [
                    'interface' => (string) ($p['Interface'] ?? ''),
                    'rx'        => (string) ($p['Rx LLDP Package'] ?? ''),
                    'tx'        => (string) ($p['Tx LLDP Package'] ?? ''),
                ], $list('ports'));
            case 'neighbours':
                return array_map(fn ($n) => [
                    'device_name'     => (string) ($n['Device Name'] ?? ''),
                    'local_interface' => (string) ($n['Local Interface'] ?? ''),
                    'hold_time'       => (int) ($n['Hold Time'] ?? 0),
                    'peer_port'       => (string) ($n['Peer Port'] ?? ''),
                    'capability'      => (string) ($n['Capability'] ?? ''),
                    'mng_address'     => (string) ($n['Neighbour Mng Address'] ?? ''),
                ], $list('neighbours'));
            case 'statistics':
                return array_map(fn ($r) => [
                    'port'             => (string) ($r['Port'] ?? ''),
                    'frames_out'       => (int) ($r['Frames Out'] ?? 0),
                    'ages_out'         => (int) ($r['Ages Out'] ?? 0),
                    'frames_discarded' => (int) ($r['Frames Discarded'] ?? 0),
                    'frames_in_error'  => (int) ($r['Frames Received In Error'] ?? 0),
                    'frames_in'        => (int) ($r['Frames Received In'] ?? 0),
                    'tlvs_discarded'   => (int) ($r['Frames TLVs Discarded'] ?? 0),
                    'tlvs_unrecognized'=> (int) ($r['Frames TLVs Unrecognized'] ?? 0),
                ], $list('statistics'));
        }

        return [];
    }

    /**
     * GET lldp/100g/show/{section}/{hostname}   section: base|ports|neighbours|statistics
     * ?cached=1 returns the last saved result without contacting the switch.
     */
    public function getlldp100g(Request $request, $section, $hostname)
    {
        if (!in_array($section, ['base', 'ports', 'neighbours', 'statistics'], true)) {
            return $this->error("Unknown LLDP section {$section}", null);
        }
        if ($unsupported = $this->lldp100gUnsupported($hostname)) {
            return $unsupported;
        }

        if ($request->boolean('cached')) {
            $file  = $this->lldp100gFile($hostname, $section);
            $saved = is_file($file) ? $this->parseYamlSafely($file) : null;

            return is_array($saved) && strtolower((string) ($saved['status'] ?? '')) === 'success'
                ? $this->success(['data' => $this->formatLldp100g($section, $saved), 'cached' => true, 'updated_at' => filemtime($file)])
                : $this->error('No saved data yet', null);
        }

        [$error, $result] = $this->lldp100gRun($hostname, $section);

        return $error ?: $this->success(['data' => $this->formatLldp100g($section, $result), 'cached' => false, 'updated_at' => time()]);
    }

    /** POST lldp/100g/base/set/{hostname}: enable_lldp, holdtime, reinit, send_period (all four are applied). */
    public function setlldp100gbase(Request $request, $hostname)
    {
        if ($unsupported = $this->lldp100gUnsupported($hostname)) {
            return $unsupported;
        }

        $vars = $request->validate([
            'enable_lldp' => 'required|in:Enable,Disable',
            'holdtime'    => 'required|integer|min:0|max:65535',
            'reinit'      => 'required|integer|min:1|max:10',
            'send_period' => 'required|integer|min:5|max:65534',
        ]);
        // 0 is a valid hold time; keep it through run100gPlaybook's empty-value filter
        $vars = array_map('strval', $vars);

        [$error] = $this->lldp100gRun($hostname, 'base_set', $vars);
        if ($error) {
            return $error;
        }

        [$readError, $fresh] = $this->lldp100gRun($hostname, 'base');

        return $this->success([
            'message' => $readError ? 'LLDP base config saved, but re-reading the switch failed - press Refresh' : 'LLDP base config saved',
            'data'    => $readError ? null : $this->formatLldp100g('base', $fresh),
        ]);
    }

    /** POST lldp/100g/ports/set/{hostname}: interface, rx (Allow|Disallow), tx (Allow|Disallow). */
    public function setlldp100gport(Request $request, $hostname)
    {
        if ($unsupported = $this->lldp100gUnsupported($hostname)) {
            return $unsupported;
        }

        $vars = $request->validate([
            'interface' => ['required', 'string', 'regex:/^[a-z]{2}\d+\/\d+\/\d+$/'],
            'rx'        => 'required|in:Allow,Disallow',
            'tx'        => 'required|in:Allow,Disallow',
        ]);

        // When the port list has been read before, only accept a port the switch reported.
        $file  = $this->lldp100gFile($hostname, 'ports');
        $saved = is_file($file) ? $this->parseYamlSafely($file) : null;
        if (is_array($saved) && is_array($saved['ports'] ?? null)) {
            $known = array_column($this->formatLldp100g('ports', $saved), 'interface');
            if ($known && !in_array($vars['interface'], $known, true)) {
                return $this->error("Interface {$vars['interface']} is not an LLDP port on this switch", null);
            }
        }

        [$error] = $this->lldp100gRun($hostname, 'port_edit', [
            'interface'       => $vars['interface'],
            'rx_lldp_package' => $vars['rx'],
            'tx_lldp_package' => $vars['tx'],
        ]);
        if ($error) {
            return $error;
        }

        [$readError, $fresh] = $this->lldp100gRun($hostname, 'ports');

        return $this->success([
            'message' => $readError
                ? "LLDP settings for {$vars['interface']} saved, but re-reading the switch failed - press Refresh"
                : "LLDP settings for {$vars['interface']} saved",
            'data'    => $readError ? null : $this->formatLldp100g('ports', $fresh),
        ]);
    }

    /* ---------------------- STP (100G switches) ------------------------- */

    // playbooks/stp/switchv1alphabridge/100g/<path>.yml => output file suffix
    // (these playbooks write message: SUCCESS|FAILED + reason, not status:)
    private const STP100G = [
        'state'     => ['stpstate/getstpstate', 'get_stp_state'],
        'state_set' => ['stpstate/setstpstate', 'stp_state'],
        'ports'     => ['stpconfig/getstpportconfig', 'get_stp_port_config'],
        'ports_set' => ['stpconfig/setstpportconfig', 'stp_port_config'],
        'guard'     => ['stpportguard/getstpportguard', 'get_stp_port_guard'],
        'guard_set' => ['stpportguard/setstpportguard', 'stp_guard_configuration'],
    ];

    private const STP100G_PROTOCOLS = ['Disable', 'STP', 'RSTP', 'MSTP', 'PVST'];

    private function stp100gFile(string $hostname, string $key): string
    {
        return "{$this->pluginPath}/output/{$hostname}_" . self::STP100G[$key][1] . '.yml';
    }

    /** Returns [errorResponse|null, parsed result|null]. */
    private function stp100gRun(string $hostname, string $key, array $vars = []): array
    {
        $hosts = $this->l3Hosts($hostname);
        if (!$hosts) {
            return [$this->error("Unknown device {$hostname}", null), null];
        }
        $playbook = "{$this->pluginPath}/playbooks/stp/switchv1alphabridge/100g/" . self::STP100G[$key][0] . '.yml';
        $file     = $this->stp100gFile($hostname, $key);

        return $this->l3WithLock($hostname, 'stp100g', function () use ($playbook, $file, $vars, $hosts) {
            if (is_file($file)) {
                unlink($file);
            }

            $vars   = array_filter($vars, fn ($v) => $v !== null && $v !== '');
            $output = (string) $this->runAnsiblejs($playbook, $hosts, $vars);
            $result = is_file($file) ? $this->parseYamlSafely($file) : null;

            if (!is_array($result) || strtoupper((string) ($result['message'] ?? '')) !== 'SUCCESS') {
                $reason = is_array($result) && !empty($result['reason'])
                    ? mb_substr(trim((string) $result['reason']), 0, 400)
                    : $this->l3ErrorMessage(null, $output, 'The switch did not answer');

                return [$this->error($reason, $output), null];
            }

            return [null, $result];
        });
    }

    private function stp100gUnsupported(string $hostname)
    {
        if (!$this->l3Hosts($hostname)) {
            return $this->error("Unknown device {$hostname}", null);
        }
        $caps = \App\Services\DeviceCapabilities::forHostname($hostname);

        return ($caps['family'] ?? null) === 'switchv1alphabridge' && ($caps['speed_slug'] ?? null) === '100g'
            ? null
            : $this->error('This STP configuration is only for 100G V1 switches', null);
    }

    private function formatStp100g(string $section, array $d): array
    {
        $s    = fn ($a, $k) => trim((string) ($a[$k] ?? ''));
        // g0/0/0 is the out-of-band management port, not a switching port
        $list = fn (string $k) => array_values(array_filter(
            is_array($d[$k] ?? null) ? $d[$k] : [],
            fn ($p) => !is_array($p) || strcasecmp(trim((string) ($p['port'] ?? '')), 'g0/0/0') !== 0
        ));

        switch ($section) {
            case 'state':
                $root  = is_array($d['root_stp_config'] ?? null) ? $d['root_stp_config'] : [];
                $local = is_array($d['local_stp_config'] ?? null) ? $d['local_stp_config'] : [];

                return [
                    'root' => [
                        'priority'      => $s($root, 'spanning_tree_priority'),
                        'mac_address'   => $s($root, 'mac_address'),
                        'hello_time'    => $s($root, 'hello_time'),
                        'max_age'       => $s($root, 'max_age'),
                        'forward_delay' => $s($root, 'forward_delay'),
                    ],
                    'local' => [
                        'protocol_type'  => $s($local, 'protocol_type'),
                        'vlan_id'        => $s($local, 'vlan_id'),
                        'mst_id'         => $s($local, 'mst_id'),
                        'priority'       => $s($local, 'spanning_tree_priority'),
                        'mac_address'    => $s($local, 'mac_address'),
                        'hello_time'     => $s($local, 'hello_time'),
                        'max_age'        => $s($local, 'max_age'),
                        'forward_delay'  => $s($local, 'forward_delay'),
                        'max_hops'       => $s($local, 'max_hops'),
                        'mst_compatible' => $s($local, 'mst_compatible'),
                        'bpdu_terminal'  => $s($local, 'bpdu_terminal'),
                        'loop_guard'     => $s($local, 'loop_guard'),
                    ],
                    'ports' => array_map(fn ($p) => [
                        'port'     => $s($p, 'port'),
                        'role'     => $s($p, 'role'),
                        'state'    => $s($p, 'state'),
                        'cost'     => $s($p, 'cost'),
                        'priority' => $s($p, 'priority_port_id'),
                        'type'     => $s($p, 'type'),
                    ], $list('stp_port_state')),
                ];
            case 'ports':
                return array_map(fn ($p) => [
                    'port'            => $s($p, 'port'),
                    'protocol_status' => $s($p, 'protocol_status'),
                    'priority'        => $s($p, 'priority'),
                    'path_cost'       => $s($p, 'path_cost'),
                ], $list('stp_port_config'));
            case 'guard':
                return array_map(fn ($p) => [
                    'port'       => $s($p, 'port'),
                    'bpdu_guard' => $s($p, 'bpdu_guard'),
                    // the switch reports root / loop in lower case
                    'guard'      => ucfirst(strtolower($s($p, 'guard'))),
                ], $list('stp_port_guard'));
        }

        return [];
    }

    /**
     * GET l2/stp100g/show/{section}/{hostname}   section: state|ports|guard
     * ?cached=1 returns the last saved result without contacting the switch.
     */
    public function getstp100g(Request $request, $section, $hostname)
    {
        if (!in_array($section, ['state', 'ports', 'guard'], true)) {
            return $this->error("Unknown STP section {$section}", null);
        }
        if ($unsupported = $this->stp100gUnsupported($hostname)) {
            return $unsupported;
        }

        if ($request->boolean('cached')) {
            $file  = $this->stp100gFile($hostname, $section);
            $saved = is_file($file) ? $this->parseYamlSafely($file) : null;

            return is_array($saved) && strtoupper((string) ($saved['message'] ?? '')) === 'SUCCESS'
                ? $this->success(['data' => $this->formatStp100g($section, $saved), 'cached' => true, 'updated_at' => filemtime($file)])
                : $this->error('No saved data yet', null);
        }

        [$error, $result] = $this->stp100gRun($hostname, $section);

        return $error ?: $this->success(['data' => $this->formatStp100g($section, $result), 'cached' => false, 'updated_at' => time()]);
    }

    /**
     * POST l2/stp100g/set/{hostname}
     *   action=state : protocol_type, bpdu_terminal, loop_guard
     *                  (+ RSTP: priority, hello_time, max_age, forward_delay; MSTP: mst_compatible)
     *   action=ports : interfaces[], protocol_status, priority?, path_cost?   (empty = unchanged)
     *   action=guard : interfaces[], bpdu_guard?, guard?                       (at least one)
     * Returns the re-read section as data.
     */
    public function setstp100g(Request $request, $hostname)
    {
        if ($unsupported = $this->stp100gUnsupported($hostname)) {
            return $unsupported;
        }

        $action = (string) $request->input('action');
        $ports  = ['interfaces' => 'required|array|min:1|max:128', 'interfaces.*' => ['required', 'string', 'regex:/^(g|tg|wg|cg)\d+\/\d+\/\d+$/']];
        $portMsg = ['interfaces.*.regex' => 'Port names look like tg0/0/1 or cg0/0/1.'];

        switch ($action) {
            case 'state':
                $v = $request->validate([
                    'protocol_type'  => ['required', 'in:' . implode(',', self::STP100G_PROTOCOLS)],
                    'bpdu_terminal'  => 'required|in:Enable,Disable',
                    'loop_guard'     => 'required|in:Enable,Disable',
                    'priority'       => 'required_if:protocol_type,RSTP|nullable|integer|min:0|max:61440',
                    'hello_time'     => 'required_if:protocol_type,RSTP|nullable|integer|min:1|max:10',
                    'max_age'        => 'required_if:protocol_type,RSTP|nullable|integer|min:6|max:40',
                    'forward_delay'  => 'required_if:protocol_type,RSTP|nullable|integer|min:4|max:30',
                    'mst_compatible' => 'required_if:protocol_type,MSTP|nullable|in:Enable,Disable',
                ]);
                $vars = ['protocol_type' => $v['protocol_type'], 'bpdu_terminal' => $v['bpdu_terminal'], 'loop_guard' => $v['loop_guard']];
                if ($v['protocol_type'] === 'RSTP') {
                    if ($v['priority'] % 4096 !== 0) {
                        return $this->l3ValidationError('priority', 'Priority must be a multiple of 4096 (0, 4096, 8192 ... 61440).');
                    }
                    if ($v['max_age'] > 2 * ($v['forward_delay'] - 1)) {
                        return $this->l3ValidationError('max_age', 'Max Age must be at most 2 x (Forward Delay - 1).');
                    }
                    if ($v['max_age'] < 2 * ($v['hello_time'] + 1)) {
                        return $this->l3ValidationError('max_age', 'Max Age must be at least 2 x (Hello Time + 1).');
                    }
                    $vars += array_map('strval', array_intersect_key($v, array_flip(['priority', 'hello_time', 'max_age', 'forward_delay'])));
                }
                if ($v['protocol_type'] === 'MSTP') {
                    $vars['mst_compatible'] = $v['mst_compatible'];
                }
                [$key, $section, $message] = ['state_set', 'state', 'STP state saved'];
                break;

            case 'ports':
                $v = $request->validate($ports + [
                    'protocol_status' => 'required|in:Enable,Disable',
                    'priority'        => 'nullable|integer|min:0|max:240',
                    'path_cost'       => 'nullable|integer|min:1|max:200000000',
                ], $portMsg);
                if (isset($v['priority']) && $v['priority'] % 16 !== 0) {
                    return $this->l3ValidationError('priority', 'Priority must be a multiple of 16 (0, 16, 32 ... 240).');
                }
                $vars = [
                    'operation'       => 'set',
                    'interface'       => implode(',', array_unique($v['interfaces'])),
                    'protocol_status' => $v['protocol_status'],
                    'priority'        => isset($v['priority']) ? (string) $v['priority'] : null,
                    'path_cost'       => isset($v['path_cost']) ? (string) $v['path_cost'] : null,
                ];
                [$key, $section, $message] = ['ports_set', 'ports', 'STP port config saved'];
                break;

            case 'guard':
                $v = $request->validate($ports + [
                    'bpdu_guard' => 'nullable|in:Default,Enable,Disable',
                    'guard'      => 'nullable|in:Disable,Root,Loop',
                ], $portMsg);
                if (empty($v['bpdu_guard']) && empty($v['guard'])) {
                    return $this->l3ValidationError('bpdu_guard', 'Choose a BPDU Guard or Guard value.');
                }
                $vars = [
                    'operation'  => 'set',
                    'interface'  => implode(',', array_unique($v['interfaces'])),
                    'bpdu_guard' => $v['bpdu_guard'] ?? null,
                    'guard'      => $v['guard'] ?? null,
                ];
                [$key, $section, $message] = ['guard_set', 'guard', 'STP port guard saved'];
                break;

            default:
                return $this->l3ValidationError('action', 'Unknown action.');
        }

        // Ports must be ones the switch reported (when the list was read before).
        if (isset($v['interfaces'])) {
            $saved = is_file($f = $this->stp100gFile($hostname, $section)) ? $this->parseYamlSafely($f) : null;
            if (is_array($saved) && strtoupper((string) ($saved['message'] ?? '')) === 'SUCCESS') {
                $known   = array_column($this->formatStp100g($section, $saved), 'port');
                $unknown = $known ? array_diff($v['interfaces'], $known) : [];
                if ($unknown) {
                    return $this->l3ValidationError('interfaces', 'Not a port on this switch: ' . implode(', ', $unknown));
                }
            }
        }

        [$error] = $this->stp100gRun($hostname, $key, $vars);
        if ($error) {
            return $error;
        }

        // Answer at once with the saved list updated by what the switch just
        // accepted (the page confirms with a live read in the background);
        // only without a saved list is the switch read again here.
        if (($data = $this->stp100gApplySaved($hostname, $section, $v)) !== null) {
            return $this->success(['message' => $message, 'section' => $section, 'data' => $data, 'confirm' => true]);
        }

        [$readError, $fresh] = $this->stp100gRun($hostname, $section);

        return $this->success([
            'message' => $readError ? "{$message}, but re-reading the switch failed - press Refresh" : $message,
            'section' => $section,
            'data'    => $readError ? null : $this->formatStp100g($section, $fresh),
        ]);
    }

    /**
     * Put the values just set into the saved read of $section (same keys the
     * get playbooks write) and return it formatted; null when nothing is saved.
     */
    private function stp100gApplySaved(string $hostname, string $section, array $v): ?array
    {
        $file  = $this->stp100gFile($hostname, $section);
        $saved = is_file($file) ? $this->parseYamlSafely($file) : null;
        if (!is_array($saved) || strtoupper((string) ($saved['message'] ?? '')) !== 'SUCCESS') {
            return null;
        }

        if ($section === 'state') {
            $local = is_array($saved['local_stp_config'] ?? null) ? $saved['local_stp_config'] : [];
            $local['protocol_type'] = $v['protocol_type'];
            $local['bpdu_terminal'] = $v['bpdu_terminal'];
            $local['loop_guard']    = $v['loop_guard'];
            if ($v['protocol_type'] === 'RSTP') {
                $local['spanning_tree_priority'] = (string) $v['priority'];
                $local['hello_time']    = (string) $v['hello_time'];
                $local['max_age']       = (string) $v['max_age'];
                $local['forward_delay'] = (string) $v['forward_delay'];
            }
            if ($v['protocol_type'] === 'MSTP') {
                $local['mst_compatible'] = $v['mst_compatible'];
            }
            $saved['local_stp_config'] = $local;
        } else {
            $listKey = $section === 'ports' ? 'stp_port_config' : 'stp_port_guard';
            $targets = array_flip($v['interfaces']);
            foreach ((array) ($saved[$listKey] ?? []) as $i => $p) {
                if (!is_array($p) || !isset($targets[$p['port'] ?? ''])) {
                    continue;
                }
                if ($section === 'ports') {
                    $p['protocol_status'] = $v['protocol_status'];
                    if (isset($v['priority'])) {
                        $p['priority'] = (string) $v['priority'];
                    }
                    if (isset($v['path_cost'])) {
                        $p['path_cost'] = (string) $v['path_cost'];
                    }
                } else {
                    if (!empty($v['bpdu_guard'])) {
                        $p['bpdu_guard'] = $v['bpdu_guard'];
                    }
                    if (!empty($v['guard'])) {
                        // the get playbook reports "Disable" / "root" / "loop"
                        $p['guard'] = $v['guard'] === 'Disable' ? 'Disable' : strtolower($v['guard']);
                    }
                }
                $saved[$listKey][$i] = $p;
            }
        }

        @file_put_contents($file, \Symfony\Component\Yaml\Yaml::dump($saved, 4, 2));

        return $this->formatStp100g($section, $saved);
    }

    /* --------------------------- OSPF (100G switches) --------------------------- */

    // playbooks/ospf/switchv1alphabridge/100g/<path>.yml -> output/<ip>_<basename>.yml
    private const OSPF100G = [
        'instances'       => 'instances/ospf_router_instances_get',
        'instance_set'    => 'instances/ospf_router_instances_set',
        'instance_edit'   => 'instances/ospf_router_instances_edit',
        'instance_delete' => 'instances/ospf_router_instances_delete',
        'interfaces'      => 'interfaces/ospf_router_interfaces_get',
        'interface_edit'  => 'interfaces/ospf_router_interfaces_edit',
        'neighbors'       => 'neighbors/ospf_router_neighbors_get',
    ];

    private const OSPF_AREA_TYPES = ['Default', 'Stub', 'Totally Stub', 'NSSA', 'Totally NSSA'];
    private const OSPF_AUTH_TYPES = ['No Auth', 'Simple', 'MD5'];
    private const OSPF_PROTOCOLS  = ['connected', 'static', 'rip', 'bgp'];

    private function ospf100gFile(string $hostname, string $key): string
    {
        return "{$this->pluginPath}/output/{$hostname}_" . basename(self::OSPF100G[$key]) . ".yml";
    }

    private function ospf100gRun(string $hostname, string $key, array $vars = [], bool $keepEmpty = false): array
    {
        return $this->run100gPlaybook(
            $hostname,
            'ospf100g',
            "{$this->pluginPath}/playbooks/ospf/switchv1alphabridge/100g/" . self::OSPF100G[$key] . ".yml",
            $this->ospf100gFile($hostname, $key),
            $vars,
            $keepEmpty
        );
    }

    private function ospf100gUnsupported(string $hostname)
    {
        if (!$this->l3Hosts($hostname)) {
            return $this->error("Unknown device {$hostname}", null);
        }
        $caps = \App\Services\DeviceCapabilities::forHostname($hostname);

        return ($caps['family'] ?? null) === 'switchv1alphabridge' && ($caps['speed_slug'] ?? null) === '100g'
            ? null
            : $this->error('This OSPF configuration is only for 100G V1 switches', null);
    }

    /** Last saved read of a section (formatted), or null. */
    private function ospf100gSaved(string $hostname, string $section): ?array
    {
        $file  = $this->ospf100gFile($hostname, $section);
        $saved = is_file($file) ? $this->parseYamlSafely($file) : null;

        return is_array($saved) && strtolower((string) ($saved['status'] ?? '')) === 'success'
            ? $this->formatOspf100g($section, $saved)
            : null;
    }

    private function formatOspf100g(string $key, array $d): array
    {
        $list  = fn (string $k) => is_array($d[$k] ?? null) ? $d[$k] : [];
        $split = fn ($v) => array_values(array_filter(array_map('trim', explode(',', (string) $v)), 'strlen'));

        switch ($key) {
            case 'instances':
                return array_map(function ($r) use ($split) {
                    $redistribute = [];
                    foreach (self::OSPF_PROTOCOLS as $p) {
                        $redistribute[$p] = (bool) ($r['Redistribute'][$p] ?? false);
                    }

                    return [
                        'instance_id'   => (string) ($r['Instance ID'] ?? ''),
                        'router_id'     => (string) ($r['Router ID'] ?? ''),
                        'vpn'           => (string) ($r['VPN'] ?? '') ?: 'default',
                        'interfaces'    => $split($r['Interfaces'] ?? ''),
                        'areas'         => $split($r['Areas'] ?? ''),
                        'redistribute'  => $redistribute,
                        'area_settings' => array_map(fn ($a) => [
                            'area_id'        => (string) ($a['Area ID'] ?? ''),
                            'area_type'      => (string) ($a['Area Type'] ?? 'Default'),
                            'area_auth_type' => (string) ($a['Area auth Type'] ?? 'No Auth'),
                        ], is_array($r['Area Settings'] ?? null) ? $r['Area Settings'] : []),
                    ];
                }, $list('instances'));
            case 'interfaces':
                return array_map(fn ($r) => [
                    'interface'           => (string) ($r['Interface'] ?? ''),
                    'instance_id'         => (string) ($r['Instance ID'] ?? ''),
                    'area'                => (string) ($r['Area'] ?? ''),
                    'vpn'                 => (string) ($r['VPN'] ?? '') ?: 'default',
                    'priority'            => (string) ($r['Priority'] ?? ''),
                    'network'             => (string) ($r['Network'] ?? ''),
                    'cost'                => (string) ($r['Cost'] ?? ''),
                    'mtu_ignore'          => (string) ($r['MTU Ignore'] ?? 'No'),
                    'hello_interval'      => (string) ($r['Hello Interval'] ?? ''),
                    'dead_interval'       => (string) ($r['Dead Interval'] ?? ''),
                    'retransmit_interval' => (string) ($r['Re-transmit Interval'] ?? ''),
                    'transmit_delay'      => (string) ($r['Transmit Delay'] ?? ''),
                    'auth_type'           => (string) ($r['Auth Type'] ?? 'No Auth') ?: 'No Auth',
                    'md5_key_ids'         => array_values(array_map('strval', is_array($r['MD5 Key IDs'] ?? null) ? $r['MD5 Key IDs'] : [])),
                ], $list('interfaces'));
            case 'neighbors':
                return array_map(fn ($r) => [
                    'neighbor_id' => (string) ($r['Neighbor ID'] ?? ''),
                    'instance_id' => (string) ($r['Instance ID'] ?? ''),
                    'vpn'         => (string) ($r['VPN'] ?? ''),
                    'priority'    => (string) ($r['Priority'] ?? ''),
                    'state'       => (string) ($r['State'] ?? ''),
                    'dead_time'   => (string) ($r['Dead Time(s)'] ?? ''),
                    'address'     => (string) ($r['Address'] ?? ''),
                    'interface'   => (string) ($r['Interface'] ?? ''),
                ], $list('neighbors'));
        }

        return [];
    }

    /** Interfaces offered in "Network Configure": VLAN interfaces with an IP (saved L3 read) and interfaces already in OSPF. */
    private function ospf100gCandidates(string $hostname, array $interfaces): array
    {
        $names = array_column($interfaces, 'interface');
        $vlanIp = $this->l3ReadGet($hostname, 'vlanip') ?? [];
        foreach ($vlanIp['vlan_interface_ip_attribute'] ?? [] as $row) {
            if (!empty($row['vlan_id'])) {
                $names[] = 'vlan' . (int) $row['vlan_id'];
            }
        }
        $names = array_values(array_unique($names));
        natsort($names);

        return array_values($names);
    }

    /**
     * GET l3/ospf100g/show/{section}/{hostname}   section: instances|interfaces|neighbors
     * ?cached=1 returns the last saved result without contacting the switch.
     */
    public function getospf100g(Request $request, $section, $hostname)
    {
        if (!in_array($section, ['instances', 'interfaces', 'neighbors'], true)) {
            return $this->error("Unknown OSPF section {$section}", null);
        }
        if ($unsupported = $this->ospf100gUnsupported($hostname)) {
            return $unsupported;
        }

        if ($request->boolean('cached')) {
            $file = $this->ospf100gFile($hostname, $section);
            $data = $this->ospf100gSaved($hostname, $section);

            return $data !== null
                ? $this->success($this->ospf100gPayload($hostname, $section, $data, true, filemtime($file)))
                : $this->error('No saved data yet', null);
        }

        [$error, $result] = $this->ospf100gRun($hostname, $section);

        return $error ?: $this->success($this->ospf100gPayload($hostname, $section, $this->formatOspf100g($section, $result), false, time()));
    }

    private function ospf100gPayload(string $hostname, string $section, array $data, bool $cached, int $time): array
    {
        $payload = ['data' => $data, 'cached' => $cached, 'updated_at' => $time];
        if ($section === 'instances') {
            $payload['candidates'] = $this->ospf100gCandidates($hostname, $this->ospf100gSaved($hostname, 'interfaces') ?? []);
        }

        return $payload;
    }

    /** Validate the Network Configure rows; returns [error message|null, rows]. */
    private function ospf100gNetworkRows(array $rows, string $instanceId, array $interfaces): array
    {
        $seen  = [];
        $areas = [];
        $out   = [];
        $boundTo = array_column($interfaces, 'instance_id', 'interface');

        foreach ($rows as $i => $row) {
            $n     = $i + 1;
            $iface = strtolower(trim((string) ($row['interface'] ?? '')));
            $area  = trim((string) ($row['area_id'] ?? ''));
            $type  = (string) ($row['area_type'] ?? 'Default');
            $auth  = (string) ($row['area_auth_type'] ?? 'No Auth');

            if (!preg_match('/^(vlan\d{1,4}|loopback\d{1,4}|[a-z]{2}\d+\/\d+\/\d+)$/', $iface)) {
                return ["Network Configure row {$n}: enter an interface like vlan100 or loopback1", []];
            }
            if (isset($seen[$iface])) {
                return ["Interface {$iface} is listed twice", []];
            }
            $seen[$iface] = true;
            if (isset($boundTo[$iface]) && $boundTo[$iface] !== $instanceId) {
                return ["Interface {$iface} already belongs to OSPF instance {$boundTo[$iface]}", []];
            }
            $areaOk = (ctype_digit($area) && (int) $area <= 4294967295) || filter_var($area, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4);
            if (!$areaOk) {
                return ["Network Configure row {$n}: Area ID must be 0-4294967295 or an IPv4 address", []];
            }
            if (!in_array($type, self::OSPF_AREA_TYPES, true) || !in_array($auth, self::OSPF_AUTH_TYPES, true)) {
                return ["Network Configure row {$n}: unknown Area Type or Area auth Type", []];
            }
            $areaKey = ctype_digit($area) ? (string) (int) $area : (string) ip2long($area);
            if ($areaKey === '0' && in_array($type, ['Stub', 'Totally Stub', 'NSSA', 'Totally NSSA'], true)) {
                return ['Area 0 is the backbone area and cannot be Stub or NSSA', []];
            }
            if (isset($areas[$areaKey]) && $areas[$areaKey] !== [$type, $auth]) {
                return ["Area {$area} has different Area Type / Area auth Type in two rows", []];
            }
            $areas[$areaKey] = [$type, $auth];
            $out[] = ['interface' => $iface, 'area_id' => $area, 'area_type' => $type, 'area_auth_type' => $auth];
        }

        return [null, $out];
    }

    /**
     * POST l3/ospf100g/set/{hostname}
     *   action=instance_set     instance_id, router_id?, vpn?, network[], redistribute{connected,static,rip,bgp}
     *   action=instance_edit    instance_id, vpn, router_id?, network[], redistribute{...}, metric_type{...}, metric{...}
     *   action=instance_delete  instance_ids[]
     *   action=interface_edit   interface, instance_id, area_id, cost?, priority, network, mtu_ignore,
     *                           retransmit_interval, transmit_delay, hello_interval, dead_interval,
     *                           auth_type, md5_keys[{id,key}]
     */
    public function setospf100g(Request $request, $hostname)
    {
        if ($unsupported = $this->ospf100gUnsupported($hostname)) {
            return $unsupported;
        }

        $action = (string) $request->input('action');
        $instances  = $this->ospf100gSaved($hostname, 'instances') ?? [];
        $interfaces = $this->ospf100gSaved($hostname, 'interfaces') ?? [];
        $existing   = array_column($instances, 'instance_id');

        switch ($action) {
            case 'instance_set':
            case 'instance_edit':
                $v = $request->validate([
                    'instance_id'            => 'required|integer|min:1|max:65535',
                    'router_id'              => 'nullable|ipv4',
                    'vpn'                    => ['nullable', 'string', 'max:31', 'regex:/^[A-Za-z0-9_.-]+$/'],
                    'network'                => 'present|array|max:64',
                    'redistribute'           => 'array',
                    'redistribute.*'         => 'boolean',
                    'metric_type'            => 'array',
                    'metric_type.*'          => 'nullable|in:Default,1,2',
                    'metric'                 => 'array',
                    'metric.*'               => 'nullable|integer|min:0|max:16777214',
                ]);
                $id = (string) (int) $v['instance_id'];
                if (($v['router_id'] ?? '') === '0.0.0.0') {
                    return $this->error('Router ID cannot be 0.0.0.0', null);
                }
                if ($action === 'instance_set' && in_array($id, $existing, true)) {
                    return $this->error("OSPF instance {$id} already exists - use Edit", null);
                }
                if ($action === 'instance_edit' && $instances && !in_array($id, $existing, true)) {
                    return $this->error("OSPF instance {$id} does not exist - press Refresh", null);
                }
                [$rowError, $rows] = $this->ospf100gNetworkRows($v['network'], $id, $interfaces);
                if ($rowError) {
                    return $this->error($rowError, null);
                }

                $vars = [
                    'instance_id'       => $id,
                    'vpn'               => $v['vpn'] ?? 'default' ?: 'default',
                    'network_configure' => $rows,
                ];
                foreach (self::OSPF_PROTOCOLS as $p) {
                    $on = (bool) ($v['redistribute'][$p] ?? false);
                    $vars["redistribute_{$p}"] = $on ? 'true' : 'false';
                    if ($action === 'instance_edit') {
                        $type   = (string) ($v['metric_type'][$p] ?? 'Default');
                        $metric = $v['metric'][$p] ?? null;
                        if (!$on && ($type !== 'Default' || ($metric !== null && $metric !== ''))) {
                            return $this->error("Enable Redistribute " . strtoupper($p) . " before setting its metric", null);
                        }
                        $vars["redistribute_{$p}_metric_type"] = $type;
                        $vars["redistribute_{$p}_metric"]      = $metric === null ? '' : (string) (int) $metric;
                    }
                }

                if ($action === 'instance_set') {
                    // New instance: router-id only when given; empty values are left out.
                    $vars['router_id'] = $v['router_id'] ?? null;
                    [$error] = $this->ospf100gRun($hostname, 'instance_set', $vars);
                } else {
                    // Edit: "" router_id clears it, [] network_configure removes every binding.
                    $vars['router_id'] = $v['router_id'] ?? '';
                    [$error] = $this->ospf100gRun($hostname, 'instance_edit', $vars, true);
                }
                $message = $action === 'instance_set' ? "OSPF instance {$id} created" : "OSPF instance {$id} saved";
                break;

            case 'instance_delete':
                $v = $request->validate([
                    'instance_ids'   => 'required|array|min:1|max:64',
                    'instance_ids.*' => 'integer|min:1|max:65535',
                ]);
                $ids = array_values(array_unique(array_map(fn ($i) => (string) (int) $i, $v['instance_ids'])));
                if ($instances && ($missing = array_diff($ids, $existing))) {
                    return $this->error('OSPF instance(s) not found: ' . implode(', ', $missing) . ' - press Refresh', null);
                }
                [$error] = $this->ospf100gRun($hostname, 'instance_delete', ['instance_ids' => implode(',', $ids)]);
                $message = 'Deleted OSPF instance(s) ' . implode(', ', $ids);
                break;

            case 'interface_edit':
                $v = $request->validate([
                    'interface'           => ['required', 'string', 'regex:/^(vlan\d{1,4}|loopback\d{1,4}|[a-z]{2}\d+\/\d+\/\d+)$/'],
                    'instance_id'         => 'required|integer|min:1|max:65535',
                    'area_id'             => 'required|string|regex:/^\d{1,10}$/',
                    'cost'                => 'nullable|integer|min:1|max:65535',
                    'priority'            => 'required|integer|min:0|max:255',
                    'network'             => 'required|in:Loopback,Broadcast,Point-to-Point,Non-Broadcast,Point-to-Multipoint',
                    'mtu_ignore'          => 'required|boolean',
                    'retransmit_interval' => 'required|integer|min:3|max:65535',
                    'transmit_delay'      => 'required|integer|min:1|max:65535',
                    'hello_interval'      => 'required|integer|min:1|max:65535',
                    'dead_interval'       => 'required|integer|min:1|max:65535',
                    'auth_type'           => 'required|in:No Auth,Simple,MD5',
                    'md5_keys'            => 'array|max:16',
                    'md5_keys.*.id'       => 'required|integer|min:1|max:255',
                    'md5_keys.*.key'      => ['required', 'string', 'max:16', 'regex:/^[\x21-\x7E]+$/'],
                ]);
                if ((int) $v['dead_interval'] <= (int) $v['hello_interval']) {
                    return $this->error('Dead Interval must be greater than Hello Interval', null);
                }
                $keys = array_map(fn ($k) => ['id' => (string) (int) $k['id'], 'key' => (string) $k['key']], $v['md5_keys'] ?? []);
                if ($v['auth_type'] === 'MD5' && !$keys) {
                    return $this->error('MD5 needs at least one MD5 Auth ID and Key', null);
                }
                if (count(array_unique(array_column($keys, 'id'))) !== count($keys)) {
                    return $this->error('Each MD5 Auth ID can be used only once', null);
                }
                $current = collect($interfaces)->firstWhere('interface', $v['interface']);
                if ($interfaces && !$current) {
                    return $this->error("{$v['interface']} is not an OSPF interface - press Refresh", null);
                }

                $vars = [
                    'interface'           => $v['interface'],
                    'instance_id'         => (string) (int) $v['instance_id'],
                    'area_id'             => (string) $v['area_id'],
                    'cost'                => ($v['cost'] ?? null) === null ? '' : (string) (int) $v['cost'],
                    'priority'            => (string) (int) $v['priority'],
                    'network'             => strtolower($v['network']),
                    'mtu_ignore'          => $v['mtu_ignore'] ? 'true' : 'false',
                    'retransmit_interval' => (string) (int) $v['retransmit_interval'],
                    'transmit_delay'      => (string) (int) $v['transmit_delay'],
                    'hello_interval'      => (string) (int) $v['hello_interval'],
                    'dead_interval'       => (string) (int) $v['dead_interval'],
                    'auth_type'           => $v['auth_type'],
                    'md5_keys'            => $v['auth_type'] === 'MD5' ? $keys : [],
                ];
                [$error] = $this->ospf100gRun($hostname, 'interface_edit', $vars, true);
                $message = "OSPF settings for {$v['interface']} saved";
                break;

            default:
                return $this->error('Unknown action', null);
        }

        if ($error) {
            return $error;
        }

        // Re-read what the change touches so the page shows the switch's state.
        $fresh = [];
        foreach (['instances', 'interfaces'] as $section) {
            [$readError, $result] = $this->ospf100gRun($hostname, $section);
            $fresh[$section] = $readError ? null : $this->formatOspf100g($section, $result);
        }

        return $this->success([
            'message'    => in_array(null, $fresh, true) ? "{$message}, but re-reading the switch failed - press Refresh" : $message,
            'instances'  => $fresh['instances'],
            'interfaces' => $fresh['interfaces'],
            'candidates' => $this->ospf100gCandidates($hostname, $fresh['interfaces'] ?? $interfaces),
        ]);
    }

    /* ------------------ DHCP SNOOPING (100G switches) ------------------- */

    // playbooks/dhcp_snooping/switchv1alphabridge/100g/<path>.yml -> output/<ip>_<basename>.yml
    private const DHCPSNOOP100G = [
        'global'         => 'global_config/dhcp_snooping_global_config_get',
        'global_set'     => 'global_config/dhcp_snooping_global_config_set',
        'vlan'           => 'vlan_config/dhcp_snooping_vlan_config_get',
        'vlan_set'       => 'vlan_config/dhcp_snooping_vlan_config_set',
        'ports'          => 'interface_conf/dhcp_snooping_interface_config_get',
        'ports_edit'     => 'interface_conf/dhcp_snooping_interface_config_edit',
        'bindings'       => 'interface_binding_list/dhcp_snooping_interface_binding_list_get',
        'binding_set'    => 'interface_binding_list/dhcp_snooping_interface_binding_list_set',
        'binding_delete' => 'interface_binding_list/dhcp_snooping_interface_binding_list_delete',
    ];

    private function dhcpSnoop100gFile(string $hostname, string $key): string
    {
        return "{$this->pluginPath}/output/{$hostname}_" . basename(self::DHCPSNOOP100G[$key]) . ".yml";
    }

    private function dhcpSnoop100gRun(string $hostname, string $key, array $vars = [], bool $keepEmpty = false): array
    {
        return $this->run100gPlaybook(
            $hostname,
            'dhcpsnoop100g',
            "{$this->pluginPath}/playbooks/dhcp_snooping/switchv1alphabridge/100g/" . self::DHCPSNOOP100G[$key] . ".yml",
            $this->dhcpSnoop100gFile($hostname, $key),
            $vars,
            $keepEmpty
        );
    }

    private function dhcpSnoop100gUnsupported(string $hostname)
    {
        if (!$this->l3Hosts($hostname)) {
            return $this->error("Unknown device {$hostname}", null);
        }
        $caps = \App\Services\DeviceCapabilities::forHostname($hostname);

        return ($caps['family'] ?? null) === 'switchv1alphabridge' && ($caps['speed_slug'] ?? null) === '100g'
            ? null
            : $this->error("This DHCP snooping configuration is only for 100G V1 switches", null);
    }

    private function formatDhcpSnoop100g(string $key, array $d): array
    {
        $onOff = fn ($v) => strcasecmp((string) $v, 'Enable') === 0 ? 'Enable' : 'Disable';
        $trust = fn ($v) => strcasecmp((string) $v, 'trust') === 0 ? 'Trust' : 'Distrust';
        $list  = fn (string $k) => is_array($d[$k] ?? null) ? $d[$k] : [];

        switch ($key) {
            case 'global':
                return [
                    'dhcp_snooping'          => $onOff($d['DHCP Snooping Global Config'] ?? ''),
                    'filter_upper_interface' => $onOff($d['Filter Packet Port From Upper Interface'] ?? ''),
                ];
            case 'vlan':
                return [
                    'dhcp_snooping_vlan'          => (string) ($d['Enable DHCP Snooping VLAN'] ?? ''),
                    'dynamic_arp_inspection_vlan' => (string) ($d['Enable Dynamic ARP Inspection VLAN'] ?? ''),
                    'verify_source_vlan'          => (string) ($d['Enable Verify Source VLAN'] ?? ''),
                ];
            case 'ports':
                return array_map(fn ($p) => [
                    'port'      => (string) ($p['Port'] ?? ''),
                    'dhcp'      => $trust($p['DHCP Trust Port'] ?? ''),
                    'arp'       => $trust($p['ARP Inspection Trust Port'] ?? ''),
                    'ip_source' => $trust($p['IP Source Trust Port'] ?? ''),
                ], $list('ports'));
            case 'bindings':
                return array_map(fn ($b) => [
                    'mac_address'    => strtolower((string) ($b['MAC Address'] ?? '')),
                    'ip_address'     => (string) ($b['IP Address'] ?? ''),
                    'interface_name' => (string) ($b['Interface Name'] ?? ''),
                    'vlan_id'        => (int) ($b['Vlan ID'] ?? 0),
                ], $list('bindings'));
        }

        return [];
    }

    /**
     * GET dhcpsnooping/100g/show/{section}/{hostname}   section: global|vlan|ports|bindings
     * ?cached=1 returns the last saved result without contacting the switch.
     */
    public function getdhcpsnoop100g(Request $request, $section, $hostname)
    {
        if (!in_array($section, ['global', 'vlan', 'ports', 'bindings'], true)) {
            return $this->error("Unknown DHCP snooping section {$section}", null);
        }
        if ($unsupported = $this->dhcpSnoop100gUnsupported($hostname)) {
            return $unsupported;
        }

        if ($request->boolean('cached')) {
            $file  = $this->dhcpSnoop100gFile($hostname, $section);
            $saved = is_file($file) ? $this->parseYamlSafely($file) : null;

            return is_array($saved) && strtolower((string) ($saved['status'] ?? '')) === 'success'
                ? $this->success(['data' => $this->formatDhcpSnoop100g($section, $saved), 'cached' => true, 'updated_at' => filemtime($file)])
                : $this->error('No saved data yet', null);
        }

        [$error, $result] = $this->dhcpSnoop100gRun($hostname, $section);

        return $error ?: $this->success(['data' => $this->formatDhcpSnoop100g($section, $result), 'cached' => false, 'updated_at' => time()]);
    }

    /**
     * POST dhcpsnooping/100g/set/{hostname}
     *   action: global | vlan | ports | binding_set | binding_delete
     * Returns the re-read section as data.
     */
    public function setdhcpsnoop100g(Request $request, $hostname)
    {
        if ($unsupported = $this->dhcpSnoop100gUnsupported($hostname)) {
            return $unsupported;
        }

        $vlanList = ['nullable', 'string', 'max:200', 'regex:/^\s*(\d{1,4}(\s*-\s*\d{1,4})?)(\s*,\s*\d{1,4}(\s*-\s*\d{1,4})?)*\s*$/'];
        $port     = ['required', 'string', 'regex:#^(tg|cg|wg)\d+/\d+/\d+$#i'];
        $mac      = ['required', 'string', 'regex:/^([0-9A-Fa-f]{2}[:-]){5}[0-9A-Fa-f]{2}$/'];
        $trust    = 'required|in:Trust,Distrust';

        $action = (string) $request->input('action');
        [$rules, $section, $key, $message] = match ($action) {
            'global' => [['dhcp_snooping' => 'required|in:Enable,Disable', 'filter_upper_interface' => 'required|in:Enable,Disable'], 'global', 'global_set', 'DHCP snooping global config saved'],
            'vlan'   => [['dhcp_snooping_vlan' => $vlanList, 'dynamic_arp_inspection_vlan' => $vlanList, 'verify_source_vlan' => $vlanList], 'vlan', 'vlan_set', 'DHCP snooping VLAN config saved'],
            'ports'  => [['ports' => 'required|array|min:1', 'ports.*' => $port, 'dhcp_trust_port' => $trust, 'arp_inspection_trust_port' => $trust, 'ip_source_trust_port' => $trust], 'ports', 'ports_edit', 'Interface trust settings saved'],
            'binding_set'    => [['mac_address' => $mac, 'ip_address' => 'required|ipv4', 'interface_name' => $port, 'vlan_id' => 'required|integer|min:1|max:4094'], 'bindings', 'binding_set', 'Binding added'],
            'binding_delete' => [['bindings' => 'required|array|min:1', 'bindings.*.mac_address' => $mac, 'bindings.*.ip_address' => 'required|ipv4', 'bindings.*.vlan_id' => 'required|integer|min:1|max:4094'], 'bindings', 'binding_delete', 'Binding deleted'],
            default  => [null, null, null, null],
        };
        if ($rules === null) {
            return $this->l3ValidationError('action', 'Unknown action.');
        }

        $vars = $request->validate($rules);
        $keepEmpty = false;

        if ($action === 'vlan') {
            // All three are always sent; an empty one clears that setting on the switch.
            foreach (['dhcp_snooping_vlan', 'dynamic_arp_inspection_vlan', 'verify_source_vlan'] as $f) {
                $value = preg_replace('/\s+/', '', (string) ($vars[$f] ?? ''));
                foreach (preg_split('/[,-]/', $value, -1, PREG_SPLIT_NO_EMPTY) as $id) {
                    if ((int) $id < 1 || (int) $id > 4094) {
                        return $this->l3ValidationError($f, "VLAN {$id} is out of range (1-4094).");
                    }
                }
                $vars[$f] = $value;
            }
            $keepEmpty = true;
        }
        if ($action === 'ports') {
            $vars['ports'] = implode(';', array_map('strtolower', $vars['ports']));
        }
        if (isset($vars['mac_address'])) {
            $vars['mac_address'] = strtolower(str_replace('-', ':', $vars['mac_address']));
        }
        if ($action === 'binding_set') {
            $vars['interface_name'] = strtolower($vars['interface_name']);
        }
        if ($action === 'binding_delete') {
            $vars['bindings'] = array_map(fn ($b) => [
                'mac_address' => strtolower(str_replace('-', ':', $b['mac_address'])),
                'ip_address'  => $b['ip_address'],
                'vlan_id'     => (int) $b['vlan_id'],
            ], array_values($vars['bindings']));
        }

        [$error] = $this->dhcpSnoop100gRun($hostname, $key, $vars, $keepEmpty);
        if ($error) {
            return $error;
        }

        [$readError, $fresh] = $this->dhcpSnoop100gRun($hostname, $section);

        return $this->success([
            'message' => $readError ? "{$message}, but re-reading the switch failed - press Refresh" : $message,
            'section' => $section,
            'data'    => $readError ? null : $this->formatDhcpSnoop100g($section, $fresh),
        ]);
    }

    /* ------------------------ VLAN (100G switches) ----------------------- */

    // <folder>/<playbook> under playbooks/vlan/switchv1alphabridge/100g/
    private const VLAN100G = [
        'get'       => 'vlan_config/vlan_config_get',
        'set'       => 'vlan_config/vlan_config_set',
        'delete'    => 'vlan_config/vlan_config_delete',
        'ports'     => 'port_vlan_config/port_vlan_config_get',
        'port_edit' => 'port_vlan_config/port_vlan_config_edit',
    ];

    private function vlan100gRun(string $hostname, string $key, array $vars = []): array
    {
        $path = self::VLAN100G[$key];

        return $this->run100gPlaybook(
            $hostname,
            'vlan100g',
            "{$this->pluginPath}/playbooks/vlan/switchv1alphabridge/100g/{$path}.yml",
            "{$this->pluginPath}/output/{$hostname}_" . basename($path) . ".yml",
            $vars
        );
    }

    private function vlan100gUnsupported(string $hostname)
    {
        if (!$this->l3Hosts($hostname)) {
            return $this->error("Unknown device {$hostname}", null);
        }
        $caps = \App\Services\DeviceCapabilities::forHostname($hostname);

        return ($caps['family'] ?? null) === 'switchv1alphabridge' && ($caps['speed_slug'] ?? null) === '100g'
            ? null
            : $this->error("This VLAN configuration is only for 100G V1 switches", null);
    }

    /** The VLAN carrying the management IP, from the saved VLAN interface list (never runs ansible). */
    private function vlan100gSavedManagementVlan(string $hostname): ?int
    {
        $vlanIp = $this->l3ReadGet($hostname, 'vlanip');

        return $vlanIp ? $this->l3ManagementVlan($vlanIp, $this->l3ManagementIps($hostname)) : null;
    }

    private function formatVlan100g(array $d, string $hostname): array
    {
        $vlans = [];
        foreach (is_array($d['vlans'] ?? null) ? $d['vlans'] : [] as $v) {
            $id = (int) ($v['VlanId'] ?? 0);
            if ($id >= 1) {
                $vlans[] = ['vlan_id' => $id, 'name' => (string) ($v['VlanName'] ?? '')];
            }
        }
        usort($vlans, fn ($a, $b) => $a['vlan_id'] <=> $b['vlan_id']);

        return ['vlans' => $vlans, 'management_vlan' => $this->vlan100gSavedManagementVlan($hostname)];
    }

    /** "3,5-7" -> [3,5,6,7]; null when the text is not a valid VLAN list. */
    private function vlan100gExpand(string $text): ?array
    {
        $ids = [];
        foreach (explode(',', preg_replace('/\s+/', '', $text)) as $item) {
            if (!preg_match('/^(\d{1,4})(?:-(\d{1,4}))?$/', $item, $m)) {
                return null;
            }
            $start = (int) $m[1];
            $end   = (int) ($m[2] ?? $start);
            if ($start < 1 || $end > 4094 || $end < $start) {
                return null;
            }
            $ids = array_merge($ids, range($start, $end));
        }

        return array_values(array_unique($ids));
    }

    private function formatPortVlan100g(array $d): array
    {
        $ports = [];
        foreach (is_array($d['ports'] ?? null) ? $d['ports'] : [] as $p) {
            $ports[] = [
                'port'           => (string) ($p['Port'] ?? ''),
                'pvid'           => (int) ($p['PVID'] ?? 0),
                'mode'           => ucfirst(strtolower((string) ($p['Mode'] ?? ''))),
                'allowed_range'  => (string) ($p['Allowed Range'] ?? ''),
                'untagged_range' => (string) ($p['Untagged Range'] ?? ''),
            ];
        }

        return $ports;
    }

    /** Does a port with these settings carry $vlan? (PVID, untagged, or allowed on a trunk) */
    private function portVlan100gCarries(int $vlan, int $pvid, string $mode, string $allowed, string $untagged): bool
    {
        $in = fn (string $list) => in_array($vlan, $this->vlan100gExpand($list === '' ? '0' : $list) ?? [], true);

        return $pvid === $vlan || $in($untagged) || (strtolower($mode) === 'trunk' && $in($allowed));
    }

    /** GET vlan/100g/ports/show/{hostname}  (?cached=1: last saved list) */
    public function getportvlan100g(Request $request, $hostname)
    {
        if ($unsupported = $this->vlan100gUnsupported($hostname)) {
            return $unsupported;
        }

        $extra = ['management_vlan' => $this->vlan100gSavedManagementVlan($hostname)];

        if ($request->boolean('cached')) {
            $file  = "{$this->pluginPath}/output/{$hostname}_port_vlan_config_get.yml";
            $saved = is_file($file) ? $this->parseYamlSafely($file) : null;

            return is_array($saved) && strtolower((string) ($saved['status'] ?? '')) === 'success'
                ? $this->success(['data' => $this->formatPortVlan100g($saved), 'cached' => true, 'updated_at' => filemtime($file)] + $extra)
                : $this->error('No saved data yet', null);
        }

        [$error, $result] = $this->vlan100gRun($hostname, 'ports');

        return $error ?: $this->success(['data' => $this->formatPortVlan100g($result), 'cached' => false, 'updated_at' => time()] + $extra);
    }

    /**
     * POST vlan/100g/ports/set/{hostname}
     *   port, vlan_id (PVID), mode (Access|Trunk), allowed_range, untagged_range
     * An edit that takes the management VLAN off a port that carries it
     * (likely the uplink to this server) needs confirm_management: true.
     */
    public function setportvlan100g(Request $request, $hostname)
    {
        if ($unsupported = $this->vlan100gUnsupported($hostname)) {
            return $unsupported;
        }

        $range = ['required', 'string', 'max:300'];
        $data = $request->validate([
            'port'               => ['required', 'string', 'regex:#^(tg|cg|wg)\d+/\d+/\d+$#i'],
            'vlan_id'            => 'required|integer|min:1|max:4094',
            'mode'               => 'required|in:Access,Trunk',
            'allowed_range'      => $range,
            'untagged_range'     => $range,
            'confirm_management' => 'sometimes|boolean',
        ]);
        foreach (['allowed_range', 'untagged_range'] as $f) {
            $data[$f] = preg_replace('/\s+/', '', $data[$f]);
            if ($this->vlan100gExpand($data[$f]) === null) {
                return $this->l3ValidationError($f, 'VLANs as 1-4094 or 10,20-25 (1-4094, ranges ascending).');
            }
        }
        $port = strtolower($data['port']);

        // ---- Management VLAN guard -------------------------------------
        $current = $this->l3CurrentVlanIp($hostname);
        $mgmt    = $current ? $this->l3ManagementVlan($current, $this->l3ManagementIps($hostname)) : null;
        if ($mgmt !== null && !$request->boolean('confirm_management')) {
            $saved = $this->parseYamlSafely("{$this->pluginPath}/output/{$hostname}_port_vlan_config_get.yml");
            $now   = collect($this->formatPortVlan100g($saved ?? []))->firstWhere('port', $port);
            if ($now && $this->portVlan100gCarries($mgmt, $now['pvid'], $now['mode'], $now['allowed_range'], $now['untagged_range'])
                && !$this->portVlan100gCarries($mgmt, (int) $data['vlan_id'], $data['mode'], $data['allowed_range'], $data['untagged_range'])) {
                return response()->json([
                    'status'  => 'error',
                    'code'    => 'management_vlan',
                    'message' => "{$port} carries the management VLAN {$mgmt}. This change removes it from the port, which can cut TeleQuill off from the switch.",
                    'errors'  => ['port' => ["{$port} carries the management VLAN {$mgmt}."]],
                ], 409);
            }
        }

        [$error] = $this->vlan100gRun($hostname, 'port_edit', [
            'port'           => $port,
            'vlan_id'        => (string) $data['vlan_id'],
            'mode'           => $data['mode'],
            'allowed_range'  => $data['allowed_range'],
            'untagged_range' => $data['untagged_range'],
        ]);
        if ($error) {
            return $error;
        }

        [$readError, $fresh] = $this->vlan100gRun($hostname, 'ports');
        $message = "Port {$port} updated";

        return $this->success([
            'message'         => $readError ? "{$message}, but re-reading the switch failed - press Refresh" : $message,
            'data'            => $readError ? null : $this->formatPortVlan100g($fresh),
            'management_vlan' => $mgmt,
        ]);
    }

    /** GET vlan/100g/show/{hostname}  (?cached=1: last saved list, no switch access) */
    public function getvlan100g(Request $request, $hostname)
    {
        if ($unsupported = $this->vlan100gUnsupported($hostname)) {
            return $unsupported;
        }

        if ($request->boolean('cached')) {
            $file  = "{$this->pluginPath}/output/{$hostname}_vlan_config_get.yml";
            $saved = is_file($file) ? $this->parseYamlSafely($file) : null;

            return is_array($saved) && strtolower((string) ($saved['status'] ?? '')) === 'success'
                ? $this->success(['data' => $this->formatVlan100g($saved, $hostname), 'cached' => true, 'updated_at' => filemtime($file)])
                : $this->error('No saved data yet', null);
        }

        [$error, $result] = $this->vlan100gRun($hostname, 'get');

        return $error ?: $this->success(['data' => $this->formatVlan100g($result, $hostname), 'cached' => false, 'updated_at' => time()]);
    }

    /**
     * POST vlan/100g/set/{hostname}
     *   action: create | delete,  vlan_id: "12" / "3,5-7"
     * VLAN 1 and the management VLAN can't be deleted.
     */
    public function setvlan100g(Request $request, $hostname)
    {
        if ($unsupported = $this->vlan100gUnsupported($hostname)) {
            return $unsupported;
        }

        $data = $request->validate([
            'action'  => 'required|in:create,delete',
            'vlan_id' => 'required|string|max:300',
        ]);
        $ids = $this->vlan100gExpand($data['vlan_id']);
        if ($ids === null) {
            return $this->l3ValidationError('vlan_id', 'VLAN IDs as 12, 3,5-7 (1-4094, ranges ascending).');
        }
        if (count($ids) > 500) {
            return $this->l3ValidationError('vlan_id', 'At most 500 VLANs at a time.');
        }

        if ($data['action'] === 'delete') {
            if (in_array(1, $ids, true)) {
                return $this->l3ValidationError('vlan_id', 'VLAN 1 is the default VLAN and can\'t be deleted.');
            }
            // Deleting the management VLAN would cut this server off from the switch.
            $current = $this->l3CurrentVlanIp($hostname);
            $mgmt    = $current ? $this->l3ManagementVlan($current, $this->l3ManagementIps($hostname)) : null;
            if ($mgmt !== null && in_array($mgmt, $ids, true)) {
                return $this->l3ValidationError('vlan_id', "VLAN {$mgmt} carries this switch's management address and can't be deleted.");
            }
        }

        $list = preg_replace('/\s+/', '', $data['vlan_id']);
        [$error] = $this->vlan100gRun($hostname, $data['action'] === 'create' ? 'set' : 'delete', ['vlan_id' => $list]);
        if ($error) {
            return $error;
        }

        [$readError, $fresh] = $this->vlan100gRun($hostname, 'get');
        $message = ($data['action'] === 'create' ? 'Created VLAN ' : 'Deleted VLAN ') . $list;

        return $this->success([
            'message' => $readError ? "{$message}, but re-reading the switch failed - press Refresh" : $message,
            'data'    => $readError ? null : $this->formatVlan100g($fresh, $hostname),
        ]);
    }

    /* ------------------ IGMP SNOOPING (100G switches) ------------------- */

    // playbooks/igmp/switchv1alphabridge/100g/<path>.yml -> output/<ip>_<basename>.yml
    private const IGMP100G = [
        'config'         => 'igmp_snooping_config/igmp_snooping_config_get',
        'config_set'     => 'igmp_snooping_config/igmp_snooping_config_set',
        'vlans'          => 'igmp_snooping_vlan_list/igmp_snooping_vlan_list_get',
        'vlan_set'       => 'igmp_snooping_vlan_list/igmp_snooping_vlan_list_set',
        'vlan_edit'      => 'igmp_snooping_vlan_list/igmp_snooping_vlan_list_edit',
        'vlan_delete'    => 'igmp_snooping_vlan_list/igmp_snooping_vlan_list_delete',
        'static'         => 'static_multicast_address_list/static_multicast_address_list_get',
        'static_set'     => 'static_multicast_address_list/static_multicast_address_list_set',
        'static_delete'  => 'static_multicast_address_list/static_multicast_address_list_delete',
        'multicast'      => 'multicast_list/static_multicast_address_list',
        'statistics'     => 'igmp_snooping_statistics_info/igmp_snooping_statistics_info_get',
    ];

    private function igmp100gFile(string $hostname, string $key): string
    {
        return "{$this->pluginPath}/output/{$hostname}_" . basename(self::IGMP100G[$key]) . ".yml";
    }

    private function igmp100gRun(string $hostname, string $key, array $vars = [], bool $keepEmpty = false): array
    {
        return $this->run100gPlaybook(
            $hostname,
            'igmp100g',
            "{$this->pluginPath}/playbooks/igmp/switchv1alphabridge/100g/" . self::IGMP100G[$key] . ".yml",
            $this->igmp100gFile($hostname, $key),
            $vars,
            $keepEmpty
        );
    }

    private function igmp100gUnsupported(string $hostname)
    {
        if (!$this->l3Hosts($hostname)) {
            return $this->error("Unknown device {$hostname}", null);
        }
        $caps = \App\Services\DeviceCapabilities::forHostname($hostname);

        return ($caps['family'] ?? null) === 'switchv1alphabridge' && ($caps['speed_slug'] ?? null) === '100g'
            ? null
            : $this->error("This IGMP snooping configuration is only for 100G V1 switches", null);
    }

    private function formatIgmp100g(string $key, array $d): array
    {
        $onOff = fn ($v) => strcasecmp((string) $v, 'Enable') === 0 ? 'Enable' : 'Disable';
        $list  = fn (string $k) => is_array($d[$k] ?? null) ? $d[$k] : [];
        $ports = fn ($v) => array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string) $v)), 'strlen'));

        switch ($key) {
            case 'config':
                return [
                    'igmp_snooping'                  => $onOff($d['IGMP Snooping'] ?? ''),
                    'destination_looking_up_failure' => stripos((string) ($d['Destination Looking-up Failure'] ?? ''), 'discard') !== false ? 'Discard Unknown' : 'Transfer Unknown',
                    'enable_auto_query'              => $onOff($d['Enable Auto Query'] ?? ''),
                ];
            case 'vlans':
                return array_map(fn ($v) => [
                    'vlan_id'         => (int) ($v['VLAN ID'] ?? 0),
                    'status'          => $onOff($v['IGMP Snooping Vlan Status'] ?? ''),
                    'immediate_leave' => $onOff($v['Immediate-leave'] ?? ''),
                    'router_ports'    => $ports($v['Multicast Router Port'] ?? ''),
                ], $list('vlans'));
            case 'static':
                return array_map(fn ($e) => [
                    'vlan_id'      => (int) ($e['VLAN ID'] ?? 0),
                    'multicast_ip' => (string) ($e['Multicast IP Address'] ?? ''),
                    'port'         => (string) ($e['Assignment Port'] ?? ''),
                ], $list('entries'));
            case 'multicast':
                return array_map(fn ($e) => [
                    'vlan_id' => (int) ($e['VLAN ID'] ?? 0),
                    'group'   => (string) ($e['Group'] ?? ''),
                    'type'    => (string) ($e['Type'] ?? ''),
                    'port'    => (string) ($e['Port'] ?? ''),
                ], $list('entries'));
            case 'statistics':
                $row = $list('statistics')[0] ?? [];
                $out = [];
                foreach ($row as $label => $value) {
                    $out[] = ['name' => (string) $label, 'value' => (int) $value];
                }

                return $out;
        }

        return [];
    }

    /**
     * GET igmp/100g/show/{section}/{hostname}
     *   section: config|vlans|static|multicast|statistics   (?cached=1: last saved result)
     */
    public function getigmp100g(Request $request, $section, $hostname)
    {
        if (!in_array($section, ['config', 'vlans', 'static', 'multicast', 'statistics'], true)) {
            return $this->error("Unknown IGMP section {$section}", null);
        }
        if ($unsupported = $this->igmp100gUnsupported($hostname)) {
            return $unsupported;
        }

        if ($request->boolean('cached')) {
            $file  = $this->igmp100gFile($hostname, $section);
            $saved = is_file($file) ? $this->parseYamlSafely($file) : null;

            return is_array($saved) && strtolower((string) ($saved['status'] ?? '')) === 'success'
                ? $this->success(['data' => $this->formatIgmp100g($section, $saved), 'cached' => true, 'updated_at' => filemtime($file)])
                : $this->error('No saved data yet', null);
        }

        [$error, $result] = $this->igmp100gRun($hostname, $section);

        return $error ?: $this->success(['data' => $this->formatIgmp100g($section, $result), 'cached' => false, 'updated_at' => time()]);
    }

    /**
     * POST igmp/100g/set/{hostname}
     *   action: config | vlan_set | vlan_edit | vlan_delete | static_set | static_delete
     * Returns the re-read section as data.
     */
    public function setigmp100g(Request $request, $hostname)
    {
        if ($unsupported = $this->igmp100gUnsupported($hostname)) {
            return $unsupported;
        }

        $onOff = 'required|in:Enable,Disable';
        $port  = ['required', 'string', 'regex:#^(tg|cg|wg)\d+/\d+/\d+$#i'];
        $vlan  = 'required|integer|min:1|max:4094';
        $vlanRules = [
            'vlan_id'              => $vlan,
            'status_snooping_vlan' => $onOff,
            'immediate_leave'      => 'required_if:status_snooping_vlan,Enable|nullable|in:Enable,Disable',
            'member_ports'         => 'nullable|array|max:64',
            'member_ports.*'       => $port,
        ];
        $staticRules = [
            'vlan_id'              => $vlan,
            'multicast_ip_address' => ['required', 'ipv4', function ($attr, $value, $fail) {
                $long = ip2long($value);
                if ($long === false || $long < ip2long('224.0.0.0') || $long > ip2long('239.255.255.255')) {
                    $fail('Enter an IPv4 multicast address (224.0.1.0 - 239.255.255.255).');
                } elseif ($long <= ip2long('224.0.0.255')) {
                    $fail('224.0.0.x addresses are reserved and can\'t be static.');
                }
            }],
            'assignment_port'      => $port,
        ];

        $action = (string) $request->input('action');
        [$rules, $section, $message] = match ($action) {
            'config'        => [['igmp_snooping' => $onOff, 'destination_looking_up_failure' => 'required|in:Transfer Unknown,Discard Unknown', 'enable_auto_query' => $onOff], 'config', 'IGMP snooping config saved'],
            'vlan_set'      => [$vlanRules, 'vlans', 'IGMP snooping VLAN added'],
            'vlan_edit'     => [$vlanRules, 'vlans', 'IGMP snooping VLAN updated'],
            'vlan_delete'   => [['vlan_id' => $vlan], 'vlans', 'IGMP snooping VLAN removed'],
            'static_set'    => [$staticRules, 'static', 'Static multicast address added'],
            'static_delete' => [['vlan_id' => $vlan, 'multicast_ip_address' => 'required|ipv4', 'assignment_port' => $port], 'static', 'Static multicast address removed'],
            default         => [null, null, null],
        };
        if ($rules === null) {
            return $this->l3ValidationError('action', 'Unknown action.');
        }

        $vars = $request->validate($rules);
        $keepEmpty = false;

        if (in_array($action, ['vlan_set', 'vlan_edit'], true)) {
            $vars['member_ports'] = implode(',', array_map('strtolower', $vars['member_ports'] ?? []));
            if ($vars['status_snooping_vlan'] === 'Disable') {
                unset($vars['immediate_leave'], $vars['member_ports']);
            } else {
                // An empty member_ports removes all router ports (edit) - pass it through.
                $keepEmpty = true;
            }
        }
        if (isset($vars['assignment_port'])) {
            $vars['assignment_port'] = strtolower($vars['assignment_port']);
        }
        $vars = array_map(fn ($v) => (string) $v, $vars);

        [$error] = $this->igmp100gRun($hostname, $action === 'config' ? 'config_set' : $action, $vars, $keepEmpty);
        if ($error) {
            return $error;
        }

        [$readError, $fresh] = $this->igmp100gRun($hostname, $section);

        return $this->success([
            'message' => $readError ? "{$message}, but re-reading the switch failed - press Refresh" : $message,
            'section' => $section,
            'data'    => $readError ? null : $this->formatIgmp100g($section, $fresh),
        ]);
    }

    /* ---------------------------- IPv6 ROUTE ---------------------------- */

    private function formatL3Ipv6Route(array $d): array
    {
        $g = is_array($d['ipv6_route_configuration'] ?? null) ? $d['ipv6_route_configuration'] : [];

        return [
            'global' => [
                'equal_cost_paths'    => $g['maximum_of_equal_cost_paths'] ?? null,
                'max_number_routes'   => $g['maximum_number_of_routes'] ?? null,
                'max_static_routes'   => $g['maximum_static_routes'] ?? null,
                'max_dynamic_routes'  => $g['maximum_dynamic_routes'] ?? null,
                'prefixlen_unlimited' => strtolower((string) ($g['unlimited_the_length_of_prefix'] ?? '')) === 'enable' ? 'enable' : 'disable',
            ],
            'routes' => array_values(array_map(fn ($r) => [
                'ipv6_address' => (string) ($r['ipv6_address'] ?? ''),
                'ipv6_gateway' => (string) ($r['gateway_address'] ?? ''),
            ], is_array($d['ipv6_route_configuration_list_info'] ?? null) ? $d['ipv6_route_configuration_list_info'] : [])),
        ];
    }

    public function getipv6route(Request $request, $hostname)
    {
        return $this->l3CachedGet($request, $hostname, 'ipv6route', fn (array $d) => $this->formatL3Ipv6Route($d));
    }

    /**
     * setipv6route.yml: operation=set needs a route AND all global values
     * (it always runs "ipv6 route <prefix> <gw>" plus every global command);
     * operation=delete needs only the route.
     */
    public function setipv6route(Request $request, $hostname)
    {
        $data = $request->validate([
            'operation'           => 'required|string|in:set,delete',
            'ipv6_address'        => ['required', 'string', 'max:49', $this->l3Ipv6PrefixRule()],
            'ipv6_gateway'        => ['required', 'string', 'max:45', 'regex:/^[0-9A-Fa-f:]+$/', 'ipv6'],
            'equal_cost_paths'    => 'required_if:operation,set|nullable|integer|min:1|max:8',
            'max_number_routes'   => 'required_if:operation,set|nullable|integer|min:64|max:640000',
            'max_static_routes'   => 'required_if:operation,set|nullable|integer|min:1|max:32000',
            'max_dynamic_routes'  => 'required_if:operation,set|nullable|integer|min:1|max:128000',
            'prefixlen_unlimited' => 'required_if:operation,set|nullable|string|in:enable,disable',
        ]);

        $extraVars = [
            'operation'    => $data['operation'],
            'ipv6_address' => $data['ipv6_address'],
            'ipv6_gateway' => $data['ipv6_gateway'],
        ];

        if ($data['operation'] === 'set') {
            $extraVars += [
                'equal_cost_paths'    => (int) $data['equal_cost_paths'],
                'max_number_routes'   => (int) $data['max_number_routes'],
                'max_static_routes'   => (int) $data['max_static_routes'],
                'max_dynamic_routes'  => (int) $data['max_dynamic_routes'],
                'prefixlen_unlimited' => $data['prefixlen_unlimited'],
            ];
        }

        $route = "{$data['ipv6_address']} via {$data['ipv6_gateway']}";
        [$error, $fresh] = $this->l3RunSet($hostname, 'ipv6route', $extraVars, "IPv6 route {$data['operation']} ({$route})");

        if ($error) {
            return $error;
        }

        $message = $data['operation'] === 'delete'
            ? "IPv6 route {$route} deleted successfully"
            : "IPv6 route {$route} and global route settings applied successfully";

        return $this->l3SetResponse($message, $fresh, fn (array $d) => $this->formatL3Ipv6Route($d));
    }

    /* --------------------------- STATIC ROUTE --------------------------- */

    private function formatL3StaticRoute(array $d): array
    {
        $routes = [];

        foreach (is_array($d['static_routes'] ?? null) ? $d['static_routes'] : [] as $r) {
            $iface   = (string) ($r['interface'] ?? '');
            $forward = $r['forwarding_routing_address'] ?? null;
            $type    = null;
            $vlan    = null;
            $gateway = null;

            if (preg_match('/^vlan\s*(\d+)$/i', $iface, $m)) {
                $type = 'Interface VLAN';
                $vlan = (int) $m[1];
            } elseif (strcasecmp($iface, 'Null0') === 0) {
                $type = 'Null0';
            } elseif ($iface === '' && $forward) {
                $type    = 'Gateway IP Address';
                $gateway = $forward;
                $forward = null;
            }

            $default = (bool) ($r['default_route'] ?? false);

            // The running config leaves out the default administrative
            // distance (1 for a static route), so a route listed without
            // one has distance 1 - which is what the delete line needs.
            $distanceDefault = ($r['distance_metric'] ?? null) === null;
            if ($distanceDefault) {
                $r['distance_metric'] = 1;
            }

            // setstaticroute.yml's delete rebuilds the exact line
            // "no ip route <dst> <mask> <type...> <distance> tag <tag>",
            // so every part must be known.
            $notDeletable = match (true) {
                $default                                                 => 'Default routes are not supported by setstaticroute.yml',
                $type === null                                           => 'Unsupported interface ' . ($iface ?: '-'),
                empty($r['destination_ip']) || empty($r['destination_ip_mask']) => 'Destination is not known',
                ($r['distance_metric'] ?? null) === null                 => 'Distance metric is not known',
                ($r['routing_tag'] ?? null) === null                     => 'Route has no tag - the delete command needs one',
                $type !== 'Gateway IP Address' && empty($forward)        => 'Forwarding address is not known',
                default                                                  => null,
            };

            $routes[] = [
                'default_route'              => $default,
                'destination_ip'             => $r['destination_ip'] ?? null,
                'destination_ip_mask'        => $r['destination_ip_mask'] ?? null,
                'interface'                  => $iface !== '' ? $iface : null,
                'interface_type'             => $type,
                'interface_vlan'             => $vlan,
                'gateway_ip'                 => $gateway,
                'forwarding_routing_address' => $forward,
                'distance_metric'            => $r['distance_metric'] ?? null,
                'distance_default'           => $distanceDefault,
                'routing_tag'                => $r['routing_tag'] ?? null,
                'route_description'          => $r['route_description'] ?? null,
                'deletable'                  => $notDeletable === null,
                'not_deletable_reason'       => $notDeletable,
            ];
        }

        return ['routes' => $routes];
    }

    public function getstaticroute(Request $request, $hostname)
    {
        return $this->l3CachedGet($request, $hostname, 'staticroute', fn (array $d) => $this->formatL3StaticRoute($d));
    }

    private function l3StaticRouteRules(): array
    {
        return [
            'operation'                  => 'required|string|in:set,delete',
            'dest_ip'                    => 'required|ipv4',
            'dest_mask'                  => ['required', 'string', $this->l3NetmaskRule(true)],
            'interface_type'             => ['required', 'string', \Illuminate\Validation\Rule::in(self::L3_STATIC_INTERFACE_TYPES)],
            'interface_vlan'             => 'required_if:interface_type,Interface VLAN|nullable|integer|min:1|max:4094',
            'forwarding_routing_address' => 'required_if:interface_type,Interface VLAN,Null0|nullable|ipv4',
            'gateway_ip'                 => 'required_if:interface_type,Gateway IP Address|nullable|ipv4',
            'distance_metric'            => 'required|integer|min:1|max:255',
            'routing_tag'                => 'required|integer|min:0|max:4294967295',
            'route_description'          => ['required_if:operation,set', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_.-]+$/'],
        ];
    }

    public function setstaticroute(Request $request, $hostname)
    {
        $data = $request->validate($this->l3StaticRouteRules());

        $type = $data['interface_type'];

        $extraVars = [
            'operation'       => $data['operation'],
            'dest_ip'         => $data['dest_ip'],
            'dest_mask'       => $data['dest_mask'],
            'interface_type'  => $type,
            'distance_metric' => (int) $data['distance_metric'],
            'routing_tag'     => (int) $data['routing_tag'],
        ];

        if ($type === 'Interface VLAN') {
            $extraVars['interface_vlan'] = (int) $data['interface_vlan'];
        }
        if ($type === 'Interface VLAN' || $type === 'Null0') {
            $extraVars['forwarding_routing_address'] = $data['forwarding_routing_address'];
        }
        if ($type === 'Gateway IP Address') {
            $extraVars['gateway_ip'] = $data['gateway_ip'];
        }
        if ($data['operation'] === 'set') {
            $extraVars['route_description'] = $data['route_description'];
        }

        $route = "{$data['dest_ip']} {$data['dest_mask']}";
        [$error, $fresh] = $this->l3RunSet($hostname, 'staticroute', $extraVars, "Static route {$data['operation']} ({$route})");

        if ($error) {
            return $error;
        }

        $verb = $data['operation'] === 'delete' ? 'deleted' : 'added';

        return $this->l3SetResponse("Static route {$route} {$verb} successfully", $fresh, fn (array $d) => $this->formatL3StaticRoute($d));
    }

    /* ------------------------ VLAN INTERFACE IPv4 ----------------------- */

    private function formatL3VlanIp(array $d, string $hostname): array
    {
        $mgmtIps  = $this->l3ManagementIps($hostname);
        $mgmtVlan = $this->l3ManagementVlan($d, $mgmtIps);

        return [
            'interfaces' => array_values(array_map(fn ($r) => [
                'vlan_id'      => (int) ($r['vlan_id'] ?? 0),
                'ip_attribute' => (string) ($r['ip_attribute'] ?? ''),
                'ip_address'   => (string) ($r['ip_address'] ?? ''),
                'operate'      => (string) ($r['operate'] ?? ''),
                'management'   => $mgmtVlan !== null && (int) ($r['vlan_id'] ?? 0) === $mgmtVlan,
            ], is_array($d['vlan_interface_ip_attribute'] ?? null) ? $d['vlan_interface_ip_attribute'] : [])),
            'management_vlan' => $mgmtVlan,
            'management_ips'  => $mgmtIps,
            'known_vlans'     => $this->l3KnownVlans($hostname),
        ];
    }

    public function getvlaninterfaceip(Request $request, $hostname)
    {
        return $this->l3CachedGet($request, $hostname, 'vlanip', fn (array $d) => $this->formatL3VlanIp($d, $hostname));
    }

    public function setvlaninterfaceip(Request $request, $hostname)
    {
        $rules = [
            'operation' => 'required|string|in:set,delete',
            'vlan_id'   => 'required|integer|min:1|max:4094',
        ];

        if ($request->input('operation') === 'set') {
            $mask = ['nullable', 'string', $this->l3NetmaskRule(false)];

            $rules += [
                'ip_attribute'           => ['required', 'string', \Illuminate\Validation\Rule::in(self::L3_VLAN_IP_ATTRIBUTES)],
                'ip_address'             => 'required_if:ip_attribute,Manual configuration|nullable|ipv4',
                'ip_mask'                => array_merge(['required_if:ip_attribute,Manual configuration'], $mask),
                'secondary_ip_address_1' => 'nullable|ipv4',
                'secondary_ip_mask_1'    => array_merge(['required_with:secondary_ip_address_1'], $mask),
                'secondary_ip_address_2' => 'nullable|ipv4',
                'secondary_ip_mask_2'    => array_merge(['required_with:secondary_ip_address_2'], $mask),
            ];
        }

        $data   = $request->validate($rules);
        $vlanId = (int) $data['vlan_id'];

        // ---- Management VLAN protection -------------------------------
        $current = $this->l3CurrentVlanIp($hostname);
        if ($current === null) {
            return $this->error("Could not read the current VLAN interface IPs from the switch, so the management VLAN can't be verified - nothing was changed", null);
        }

        $mgmtIps  = $this->l3ManagementIps($hostname);
        $mgmtVlan = $this->l3ManagementVlan($current, $mgmtIps);

        if ($mgmtVlan !== null && $vlanId === $mgmtVlan) {
            if ($data['operation'] === 'delete') {
                return $this->l3ValidationError('vlan_id', "VLAN {$vlanId} carries the management address {$hostname}. Deleting its interface would cut this server off from the switch, so it is refused.");
            }

            if ($data['ip_attribute'] !== 'Manual configuration' || !in_array($data['ip_address'] ?? '', $mgmtIps, true)) {
                return $this->l3ValidationError('ip_address', "VLAN {$vlanId} carries the management address {$hostname}. Changing its primary IP or switching it to DHCP would cut this server off from the switch, so it is refused.");
            }

            // Same primary IP: setvlaninterfaceip.yml still sends "no ip address"
            // before re-adding it, over the SSH session that uses that address.
            return $this->l3ValidationError('vlan_id', "VLAN {$vlanId} carries the management address {$hostname}. setvlaninterfaceip.yml always removes the primary IP (\"no ip address\") before setting it again, which drops the SSH session in the middle of the change and leaves the switch unreachable - so the management VLAN can't be edited from here. Change it from the switch console.");
        }

        if ($data['operation'] === 'set') {
            foreach (['ip_address', 'secondary_ip_address_1', 'secondary_ip_address_2'] as $field) {
                if (!empty($data[$field]) && in_array($data[$field], $mgmtIps, true)) {
                    return $this->l3ValidationError($field, "{$data[$field]} is the switch's management address and can't be assigned to VLAN {$vlanId}.");
                }
            }
        }

        // ---- Run --------------------------------------------------------
        $extraVars = ['operation' => $data['operation'], 'vlan_id' => $vlanId];

        if ($data['operation'] === 'set') {
            $extraVars['ip_attribute'] = $data['ip_attribute'];

            if ($data['ip_attribute'] === 'Manual configuration') {
                $extraVars['ip_address'] = $data['ip_address'];
                $extraVars['ip_mask']    = $data['ip_mask'];
            }

            foreach ([1, 2] as $n) {
                if (!empty($data["secondary_ip_address_{$n}"])) {
                    $extraVars["secondary_ip_address_{$n}"] = $data["secondary_ip_address_{$n}"];
                    $extraVars["secondary_ip_mask_{$n}"]    = $data["secondary_ip_mask_{$n}"];
                }
            }
        }

        [$error, $fresh] = $this->l3RunSet($hostname, 'vlanip', $extraVars, "VLAN {$vlanId} interface IPv4 {$data['operation']}");

        if ($error) {
            return $error;
        }

        $message = $data['operation'] === 'delete'
            ? "VLAN {$vlanId} interface deleted successfully"
            : "VLAN {$vlanId} interface IPv4 configured successfully";

        return $this->l3SetResponse($message, $fresh, fn (array $d) => $this->formatL3VlanIp($d, $hostname));
    }

    /* ------------------------ VLAN INTERFACE IPv6 ----------------------- */

    private function formatL3VlanIpv6(array $d, string $hostname): array
    {
        $ipv4     = $this->l3ReadGet($hostname, 'vlanip');
        $mgmtVlan = $ipv4 !== null ? $this->l3ManagementVlan($ipv4, $this->l3ManagementIps($hostname)) : null;

        return [
            'interfaces' => array_values(array_map(fn ($r) => [
                'vlan_id'      => (int) ($r['vlan_id'] ?? 0),
                'ip_attribute' => (string) ($r['ip_attribute'] ?? ''),
                'autoconfig'   => stripos((string) ($r['ip_attribute'] ?? ''), 'auto') !== false ? 'Enable' : 'Disable',
                'ipv6_enable'  => strtolower((string) ($r['ipv6_enable'] ?? '')) === 'enable' ? 'Enable' : 'Disable',
                'ipv6_address' => (string) ($r['ipv6_address'] ?? ''),
                'operate'      => (string) ($r['operate'] ?? ''),
                'management'   => $mgmtVlan !== null && (int) ($r['vlan_id'] ?? 0) === $mgmtVlan,
            ], is_array($d['vlan_interface_ipv6'] ?? null) ? $d['vlan_interface_ipv6'] : [])),
            'management_vlan' => $mgmtVlan,
            'known_vlans'     => $this->l3KnownVlans($hostname),
        ];
    }

    public function getvlaninterfaceipv6(Request $request, $hostname)
    {
        return $this->l3CachedGet($request, $hostname, 'vlanipv6', fn (array $d) => $this->formatL3VlanIpv6($d, $hostname));
    }

    /**
     * setvlaninterfaceipv6.yml: set = (no) ipv6 address autoconfig, optional
     * "ipv6 address <prefix>", (no) ipv6 enable; delete = "no interface vlan
     * <id>", which removes the whole L3 VLAN interface (IPv4 included).
     */
    public function setvlaninterfaceipv6(Request $request, $hostname)
    {
        $rules = [
            'operation' => 'required|string|in:set,delete',
            'vlan_id'   => 'required|integer|min:1|max:4094',
        ];

        if ($request->input('operation') === 'set') {
            $rules += [
                'ip_attribute' => 'required|string|in:Enable,Disable',
                'ipv6_enable'  => 'required|string|in:Enable,Disable',
                'ipv6_address' => ['nullable', 'string', 'max:49', $this->l3Ipv6PrefixRule()],
            ];
        }

        $data   = $request->validate($rules);
        $vlanId = (int) $data['vlan_id'];

        if ($data['operation'] === 'delete') {
            $current = $this->l3CurrentVlanIp($hostname);
            if ($current === null) {
                return $this->error("Could not read the current VLAN interface IPs from the switch, so the management VLAN can't be verified - nothing was changed", null);
            }

            $mgmtVlan = $this->l3ManagementVlan($current, $this->l3ManagementIps($hostname));
            if ($mgmtVlan !== null && $vlanId === $mgmtVlan) {
                return $this->l3ValidationError('vlan_id', "VLAN {$vlanId} carries the management address {$hostname}. The IPv6 delete runs \"no interface vlan {$vlanId}\", which also removes its IPv4 address and would cut this server off from the switch, so it is refused.");
            }
        }

        $extraVars = ['operation' => $data['operation'], 'vlan_id' => $vlanId];

        if ($data['operation'] === 'set') {
            $extraVars += [
                'ip_attribute' => $data['ip_attribute'],
                'ipv6_enable'  => $data['ipv6_enable'],
                'ipv6_address' => $data['ipv6_address'] ?? null,
            ];
        }

        [$error, $fresh] = $this->l3RunSet($hostname, 'vlanipv6', $extraVars, "VLAN {$vlanId} interface IPv6 {$data['operation']}");

        if ($error) {
            return $error;
        }

        if ($data['operation'] === 'delete' && !$this->l3Batch) {
            // The IPv4 table lost this interface too - refresh it in the background.
            $hosts = $this->l3Hosts($hostname);
            if ($hosts) {
                $this->l3RunAsync($hostname, 'vlanip', $hosts);
            }
        }

        $message = $data['operation'] === 'delete'
            ? "VLAN {$vlanId} interface deleted successfully"
            : "VLAN {$vlanId} interface IPv6 configured successfully";

        return $this->l3SetResponse($message, $fresh, fn (array $d) => $this->formatL3VlanIpv6($d, $hostname));
    }

    /* --------------------------- BATCH DELETE --------------------------- */

    /**
     * Delete several entries in one request: body {"items": [{...}, ...]},
     * each item holding the same fields as that module's single delete.
     * Every item goes through the single-delete method (same validation and
     * management VLAN protection); the switch is re-read once at the end.
     */
    private function l3BatchDelete(Request $request, string $hostname, string $module, callable $format)
    {
        $data = $request->validate([
            'items'   => 'required|array|min:1|max:50',
            'items.*' => 'required|array',
        ]);

        $hosts = $this->l3Hosts($hostname);
        if (!$hosts) {
            return $this->error("Unknown device {$hostname}", null);
        }

        [$method, $fields] = self::L3_BATCH_DELETE[$module];

        $vlanTable = null;
        if ($module === 'vlanip' || $module === 'vlanipv6') {
            $vlanTable = $this->l3CurrentVlanIp($hostname);
            if ($vlanTable === null) {
                return $this->error("Could not read the current VLAN interface IPs from the switch, so the management VLAN can't be verified - nothing was changed", null);
            }
        }

        $results = [];
        $this->l3Batch       = true;
        $this->l3BatchVlanIp = $vlanTable;

        try {
            foreach ($data['items'] as $item) {
                $item  = array_intersect_key($item, array_flip($fields));
                $label = implode(' ', array_filter($item, fn ($value) => is_scalar($value) && $value !== ''));

                try {
                    $response = $this->{$method}(Request::create('', 'POST', ['operation' => 'delete'] + $item), $hostname);
                    $body     = $response->getData(true);
                    $ok       = $response->getStatusCode() === 200;
                    $message  = $body['message'] ?? ($ok ? 'Deleted' : 'Delete failed');
                } catch (\Illuminate\Validation\ValidationException $e) {
                    $ok      = false;
                    $message = collect($e->errors())->flatten()->first() ?? $e->getMessage();
                }

                $results[] = ['item' => $item, 'label' => $label, 'status' => $ok ? 'success' : 'error', 'message' => $message];
            }
        } finally {
            $this->l3Batch       = false;
            $this->l3BatchVlanIp = null;
        }

        $deleted = count(array_filter($results, fn ($r) => $r['status'] === 'success'));
        $total   = count($results);

        // One re-read for the whole batch (several set playbooks also
        // overwrite the GET's output file, so this makes it valid again).
        $fresh = $this->l3WithLock($hostname, $module, fn () => $this->l3RunGet($hostname, $module, $hosts));

        if ($module === 'vlanipv6' && $deleted > 0) {
            // "no interface vlan" removed the IPv4 side too.
            $this->l3RunAsync($hostname, 'vlanip', $hosts);
        }

        $label = self::L3_MODULES[$module]['label'];

        return response()->json([
            "status"    => $deleted > 0 ? "success" : "error",
            "message"   => "{$label}: deleted {$deleted} of {$total}" . ($fresh === null ? " - re-reading the switch failed, press Refresh" : ""),
            "deleted"   => $deleted,
            "failed"    => $total - $deleted,
            "results"   => $results,
            "data"      => $fresh === null ? null : $format($fresh),
            "refreshed" => $fresh !== null,
        ], $deleted > 0 ? 200 : 400);
    }

    public function batchdeleteipv6route(Request $request, $hostname)
    {
        return $this->l3BatchDelete($request, $hostname, 'ipv6route', fn (array $d) => $this->formatL3Ipv6Route($d));
    }

    public function batchdeletestaticroute(Request $request, $hostname)
    {
        return $this->l3BatchDelete($request, $hostname, 'staticroute', fn (array $d) => $this->formatL3StaticRoute($d));
    }

    public function batchdeletevlaninterfaceip(Request $request, $hostname)
    {
        return $this->l3BatchDelete($request, $hostname, 'vlanip', fn (array $d) => $this->formatL3VlanIp($d, $hostname));
    }

    public function batchdeletevlaninterfaceipv6(Request $request, $hostname)
    {
        return $this->l3BatchDelete($request, $hostname, 'vlanipv6', fn (array $d) => $this->formatL3VlanIpv6($d, $hostname));
    }

    /* ------------------------ STATIC ROUTE EDIT ------------------------- */

    private const L3_STATIC_ROUTE_FIELDS = ['dest_ip', 'dest_mask', 'interface_type', 'interface_vlan', 'forwarding_routing_address', 'gateway_ip', 'distance_metric', 'routing_tag', 'route_description'];

    /** Destination + next hop of a static route (what makes it "the same route"). */
    private function l3StaticRouteKey(array $r): string
    {
        $hop = match ($r['interface_type']) {
            'Interface VLAN' => 'vlan' . (int) $r['interface_vlan'] . ' ' . $r['forwarding_routing_address'],
            'Null0'          => 'Null0 ' . $r['forwarding_routing_address'],
            default          => $r['gateway_ip'],
        };

        return "{$r['dest_ip']} {$r['dest_mask']} {$hop}";
    }

    /**
     * Edit a static route. The switch only knows "ip route" (add) and the
     * exact-line "no ip route ... <distance> tag <tag>" (delete), so an edit
     * replaces the old route with the new one:
     *  - same destination and next hop (only distance / tag / description
     *    change): delete the old line, then add the new one; if the add
     *    fails the old route is put back;
     *  - different route: add the new one first, then delete the old one,
     *    so the destination never goes without a route.
     * Body: "old" = the route as listed (same fields as a delete, plus
     * route_description), and the new route's fields at the top level.
     */
    public function editstaticroute(Request $request, $hostname)
    {
        $request->validate(['old' => 'required|array']);

        $fields = self::L3_STATIC_ROUTE_FIELDS;
        $old    = array_intersect_key((array) $request->input('old'), array_flip($fields));
        $new    = array_intersect_key($request->all(), array_flip($fields));

        // Check both routes before touching the switch.
        $rules = $this->l3StaticRouteRules();
        $oldOk = \Illuminate\Support\Facades\Validator::make(['operation' => 'delete'] + $old, array_diff_key($rules, ['route_description' => 1]));
        if ($oldOk->fails()) {
            return $this->l3ValidationError('old', 'The route being edited is not valid: ' . $oldOk->errors()->first());
        }
        \Illuminate\Support\Facades\Validator::make(['operation' => 'set'] + $new, $rules)->validate();

        $hosts = $this->l3Hosts($hostname);
        if (!$hosts) {
            return $this->error("Unknown device {$hostname}", null);
        }

        $sameRoute = $this->l3StaticRouteKey($old) === $this->l3StaticRouteKey($new);
        $sameLine  = $sameRoute
            && (int) $old['distance_metric'] === (int) $new['distance_metric']
            && (string) $old['routing_tag'] === (string) $new['routing_tag'];

        if ($sameLine && (string) ($old['route_description'] ?? '') === (string) $new['route_description']) {
            return $this->l3ValidationError('route_description', 'Nothing was changed.');
        }

        // Put-back copy of the old route: "set" needs a valid description.
        $restoreDescription = preg_match('/^[A-Za-z0-9_.-]{1,64}$/', (string) ($old['route_description'] ?? '')) ? $old['route_description'] : 'restored';

        // A delete doesn't use the description, and the switch's own
        // description may not pass the set's strict pattern - leave it out.
        $run     = fn (string $operation, array $route) => $this->setstaticroute(Request::create('', 'POST', ['operation' => $operation]
            + ($operation === 'delete' ? array_diff_key($route, ['route_description' => 1]) : $route)), $hostname);
        $ok      = fn ($response) => $response->getStatusCode() === 200;
        $message = fn ($response) => (string) ($response->getData(true)['message'] ?? 'failed');

        $this->l3Batch = true;

        try {
            if ($sameRoute) {
                $delete = $run('delete', $old);

                if (!$ok($delete)) {
                    [$success, $text] = [false, 'Could not remove the old route, nothing was changed: ' . $message($delete)];
                } else {
                    $add = $run('set', $new);

                    if ($ok($add)) {
                        [$success, $text] = [true, 'Static route ' . $this->l3StaticRouteKey($new) . ' updated successfully'];
                    } else {
                        $restore = $run('set', ['route_description' => $restoreDescription] + $old);
                        [$success, $text] = [false, 'Could not add the new route: ' . $message($add)
                            . ($ok($restore) ? ' - the old route was put back.' : ' - putting the old route back ALSO failed (' . $message($restore) . '). Re-add it manually.')];
                    }
                }
            } else {
                $add = $run('set', $new);

                if (!$ok($add)) {
                    [$success, $text] = [false, 'Could not add the new route, the old route was not changed: ' . $message($add)];
                } else {
                    $delete = $run('delete', $old);
                    [$success, $text] = $ok($delete)
                        ? [true, 'Static route updated: ' . $this->l3StaticRouteKey($old) . ' replaced by ' . $this->l3StaticRouteKey($new)]
                        : [false, 'The new route was added, but removing the old one failed: ' . $message($delete) . '. Delete it from the list.'];
                }
            }
        } finally {
            $this->l3Batch = false;
        }

        $fresh = $this->l3WithLock($hostname, 'staticroute', fn () => $this->l3RunGet($hostname, 'staticroute', $hosts));

        return response()->json([
            "status"    => $success ? "success" : "error",
            "message"   => $text . ($fresh === null ? ' (re-reading the switch failed - press Refresh)' : ''),
            "data"      => $fresh === null ? null : $this->formatL3StaticRoute($fresh),
            "refreshed" => $fresh !== null,
        ], $success ? 200 : 400);
    }
}
