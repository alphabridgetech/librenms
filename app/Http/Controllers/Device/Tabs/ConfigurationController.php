<?php

/**
 * ConfigurationController.php
 *
 * -Description-
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 *
 * @link       https://www.librenms.org
 *
 * @copyright  2020 Tony Murray
 * @author     Tony Murray <murraytony@gmail.com>
 */

namespace App\Http\Controllers\Device\Tabs;

use App\Facades\LibrenmsConfig;
use App\Models\Device;
use App\Models\Link;
use App\Models\Port;
use App\Models\Pseudowire;
use App\Models\UserPref;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use LibreNMS\Interfaces\UI\DeviceTab;
use App\Http\Middleware\TelequillDeviceAccess;
use App\Services\ChatbotApi;
use App\Services\SwitchSsh;
use Illuminate\Support\Facades\File;

class ConfigurationController implements DeviceTab
{
    private bool $detail = true;
    private array $settings = [];
    private array $defaults = [
        'perPage' => 32,
        'sort' => 'ifIndex',
        'order' => 'asc',
        'disabled' => false,
        'ignored' => false,
        'admin' => 'up',
        'status' => 'any',
    ];

    public function visible(Device $device): bool
    {
        return $device->ports()->exists();
    }

    public function slug(): string
    {
        return 'configuration';
    }

    public function icon(): string
    {
        return 'fa-solid fa-screwdriver-wrench';
    }

    public function name(): string
    {
        return __('Configuration');
    }

    public function data(Device $device, Request $request): array
    {
        Validator::validate($request->all(), [
            'page' => 'int',
            'perPage' => ['regex:/^(\d+|all)$/'],
            'sort' => 'in:media,mac,port,traffic,speed',
            'order' => 'in:asc,desc',
            'disabled' => 'in:0,1',
            'ignored' => 'in:0,1',
            'admin' => 'in:up,down,testing,any',
            'status' => 'in:up,down,testing,unknown,dormant,notPresent,lowerLayerDown,any',
            'type' => 'in:bits,upkts,nupkts,errors,etherlike',
            'from' => ['regex:/^(int|[+-]\d+[hdmy])$/'],
            'to' => ['regex:/^(int|[+-]\d+[hdmy])$/'],
        ]);

        $this->loadSettings($request);
        $tab = $this->parseTab($request);
        $this->detail = $tab == 'detail';
        $data = match ($tab) {
            default => $this->portData($device, $request),
        };

        /*
    |--------------------------------------------------------------------------
    | Read files from /tftpboot
    |--------------------------------------------------------------------------
    */
    $tftpFiles = [];
    $tftpPath  = '/tftpboot';

    if (File::exists($tftpPath)) {
        $tftpFiles = collect(File::files($tftpPath))
            ->filter(fn ($file) => $file->isFile() && str_contains($file->getFilename(), $device->hostname))
            ->map(fn ($file) => $file->getFilename())
            ->sortDesc()
            ->values()
            ->toArray();
    }
    $tftpServer = $request->getHost();

        
        // Tabs this switch doesn't support (resources/definitions/
        // config_module_support.yaml) are left out of the menu, and opening
        // one by its url shows a notice instead of the page.
        $submenu = $this->supportedTabs($device, [
            $this->getTabs($device),
            'Basic Configuration'  => $this->getbasicconfigTabs($device),
            'L2 Configuration'  => $this->getl2configTabs($device),
            'L3 Configuration'  => $this->getl3configTabs($device),
            'Port Configuration'  => $this->getportconfigTabs($device),
            'System Management'  => $this->getsysmanageconfigTabs($device),
        ]);

        $unsupportedTab = null;
        if (!\App\Services\DeviceCapabilities::supports($device, $tab)) {
            $unsupportedTab = $tab;
            $tab = 'notsupported';
        }

        // Every Configuration page drives the switch through the /api/v0
        // configuration routes: admins may configure any device, other users
        // only devices granted to them (TelequillDeviceAccess). Show a notice
        // instead of forms that would only fail for users without permission.
        $canConfigure = $request->user() && TelequillDeviceAccess::canConfigure($request->user(), $device);
        if (! $canConfigure) {
            $tab = 'noaccess';
        }

        // Nearly every Configuration page logs in to the switch over SSH. When
        // SSH is off, say so instead of showing empty forms and failed calls.
        $sshCheck = null;
        if ($canConfigure && $tab !== 'notsupported') {
            $sshCheck = SwitchSsh::check($device->hostname, $request->boolean('recheck'));
            if (! $sshCheck['ok']) {
                $tab = 'nossh';
            }
        }

        return array_merge([
            'tab' => $tab,
            'unsupported_tab' => $unsupportedTab,
            'ssh_check' => $sshCheck,
            'ssh_message' => $sshCheck && ! $sshCheck['ok'] ? SwitchSsh::message($sshCheck) : null,
            'details' => $this->detail,
            
            'submenu' => $submenu,
            'tftpServer' => $tftpServer,
            'tftp_files' => $tftpFiles,
            'backup_time' => \DB::table('config')->where('config_name', 'backup_time')->value('config_value') ?: '01:30',
            'tftp_server_ip' => \DB::table('config')->where('config_name', 'tftp_server_ip')->value('config_value'),
            'backup_retention_days' => \DB::table('config')->where('config_name', 'backup_retention_days')->value('config_value') ?: 30,
            'config_backup_logs' => \App\Models\ConfigBackupLog::with('user')->where('device_id', $device->device_id)->latest()->limit(10)->get(),
            'interfaces' => $device->ports()->pluck('ifName')->toArray(),
            'api_token' => $canConfigure ? $this->getUserLibreNMSToken() : null,
            'dropdownLinks' => $this->pageLinks($request),
            'perPage' => $this->settings['perPage'],
            'sort' => $this->settings['sort'],
            'next_order' => $this->settings['order'] == 'asc' ? 'desc' : 'asc',
        ], $data);
    }

      

     #------------------------------------------------------------

    /**
     * The logged-in user's "Telequill UI (auto)" token (created if missing),
     * shared with the chatbot. Kept separate from tokens handed out to external
     * API users, so deleting or disabling those never breaks the web UI.
     *
     * Only called for users allowed to configure the device being viewed; the
     * API still checks each request (TelequillDeviceAccess), so a non-admin's
     * token only reaches the devices granted to them.
     */
    private function getUserLibreNMSToken(): ?string
    {
        $user = Auth::user();

        return $user ? ChatbotApi::uiToken($user) : null;
    }

    private function portData(Device $device, Request $request): array
    {
        $relationships = ['groups', 'ipv4', 'ipv6', 'vlans', 'adsl', 'vdsl'];
        if ($this->detail) {
            $relationships[] = 'links';
            $relationships[] = 'transceivers';
            $relationships[] = 'pseudowires.endpoints';
            $relationships[] = 'ipv4Networks.ipv4';
            $relationships[] = 'ipv6Networks.ipv6';
            $relationships['stackParent'] = fn ($q) => $q->select('port_id');
            $relationships['stackChildren'] = fn ($q) => $q->select('port_id');
        }

        /** @var Collection<Port>|LengthAwarePaginator<Port> $ports */
        $ports = $this->getFilteredPortsQuery($device, $relationships)
            ->paginate(fn ($total) => $this->settings['perPage'] == 'all' ? $total : (int) $this->settings['perPage']) // @phpstan-ignore-line missing closure type
            ->appends('perPage', $this->settings['perPage']);

        $data = [
            'ports' => $ports,
            'neighbors' => $ports->keyBy('port_id')->map(fn (Port $port) => $this->findPortNeighbors($port)),
            'graphs' => [
                'bits' => [['type' => 'port_bits', 'title' => trans('Traffic'), 'vars' => [['from' => '-1d'], ['from' => '-7d'], ['from' => '-30d'], ['from' => '-1y']]]],
                'upkts' => [['type' => 'port_upkts', 'title' => trans('Packets (Unicast)'), 'vars' => [['from' => '-1d'], ['from' => '-7d'], ['from' => '-30d'], ['from' => '-1y']]]],
                'errors' => [['type' => 'port_errors', 'title' => trans('Errors'), 'vars' => [['from' => '-1d'], ['from' => '-7d'], ['from' => '-30d'], ['from' => '-1y']]]],
            ],
        ];

        if ($this->detail) {
            $data['neighbor_ports'] = Port::with('device')
                ->hasAccess(Auth::user())
                ->whereIn('port_id', $data['neighbors']->map(fn ($a) => array_keys($a))->flatten())
                ->get()->keyBy('port_id');
        }

        return $data;
    }

    public function findPortNeighbors(Port $port): array
    {
        // only do for detail
        if (! $this->detail) {
            return [];
        }

        // skip ports that cannot have neighbors
        if (in_array($port->ifType, ['softwareLoopback', 'rs232'])) {
            return [];
        }

        $neighbors = [];

        // Links always included
        // fa-plus black portlink on devicelink
        foreach ($port->links as $link) {
            /** @var Link $link */
            if ($link->remote_port_id) {
                $this->addPortNeighbor($neighbors, 'link', $link->remote_port_id);
            }
        }

        if ($this->detail) {
            // IPv4 + IPv6 subnet if detailed
            // fa-arrow-right green portlink on devicelink
            if ($port->ipv4Networks->isNotEmpty()) {
                $ids = $port->ipv4Networks->map(fn ($net) => $net->ipv4->pluck('port_id'))->flatten();
                foreach ($ids as $port_id) {
                    if ($port_id !== $port->port_id) {
                        $this->addPortNeighbor($neighbors, 'ipv4_network', $port_id);
                    }
                }
            }

            if ($port->ipv6Networks->isNotEmpty()) {
                $ids = $port->ipv6Networks->map(fn ($net) => $net->ipv6->pluck('port_id'))->flatten();
                foreach ($ids as $port_id) {
                    if ($port_id !== $port->port_id) {
                        $this->addPortNeighbor($neighbors, 'ipv6_network', $port_id);
                    }
                }
            }
        }

        // pseudowires
        // fa-cube green portlink on devicelink: cpwVcID
        /** @var Pseudowire $pseudowire */
        foreach ($port->pseudowires as $pseudowire) {
            foreach ($pseudowire->endpoints as $endpoint) {
                if ($endpoint->port_id != $port->port_id) {
                    $this->addPortNeighbor($neighbors, 'pseudowire', $endpoint->port_id);
                }
            }
        }

        // port stack
        // fa-expand stack_parent: local is a child port
        // fa-compress stack_child: local is a parent port
        foreach ($port->stackParent as $stackParent) {
            $this->addPortNeighbor($neighbors, 'stack_parent', $stackParent->port_id);
        }
        foreach ($port->stackChildren as $stackChild) {
            $this->addPortNeighbor($neighbors, 'stack_child', $stackChild->port_id);
        }

        // PAGP members/parent
        // fa-cube portlink: pagpGroupIfIndex = ifIndex parent
        // fa-cube portlink: if (not parent, pagpGroupIfIndex != ifIndex) ifIndex = pagpGroupIfIndex member
        if ($port->pagpGroupIfIndex) {
            if ($port->pagpGroupIfIndex == $port->ifIndex) {
                $this->addPortNeighbor($neighbors, 'pagp', $port->port_id);
            } else {
                $this->addPortNeighbor($neighbors, 'pagp', $port->pagpParent->port_id);
            }
        }

        return $neighbors;
    }

    private function addPortNeighbor(array &$neighbors, string $type, int $port_id): void
    {
        if (empty($neighbors[$port_id])) {
            $neighbors[$port_id] = [
                'port_id' => $port_id,
            ];
        }

        $neighbors[$port_id][$type] = 1;
    }


   
    /** $groups without the tabs $device doesn't support, and without groups left empty. */
    private function supportedTabs(Device $device, array $groups): array
    {
        foreach ($groups as $header => $items) {
            $items = array_values(array_filter($items, fn ($sm) => \App\Services\DeviceCapabilities::supports($device, $sm['url'])));

            if ($items || is_int($header)) {
                $groups[$header] = $items;
            } else {
                unset($groups[$header]);
            }
        }

        return $groups;
    }

    private function getTabs(Device $device): array
    {
        $tabs = [
            ['name' => __('Detail'), 'url' => ''],
        ];

        if ($device->macs()->exists()) {
            // $tabs[] = ['name' => __('Test Page'), 'url' => 'kiwi'];
        }

        return $tabs;
    }

    private function getbasicconfigTabs(Device $device): array
    {
        $tabs = [
            ['name' => __('Hostname'), 'url' => 'hostname'],
        ];

        if ($device->macs()->exists()) {
            // $tabs[] = ['name' => __('Clock Management'), 'url' => 'kiwi'];
        }

        return $tabs;
    }   

    public function getl2configTabs(Device $device): array
    {
        $tabs = [
            ['name' => __('VLAN Configuration'), 'url' => 'vlansconfig'],
           
        ];

        if ($device->macs()->exists()) {
            $tabs[] = ['name' => __('MTU configuration'), 'url' => 'mtuconfig'];
            $tabs[] = ['name' => __('LLDP configuration'), 'url' => 'lldpconfig'];
            $tabs[] = ['name' => __('ARP configuration'), 'url' => 'arpconfig'];
            $tabs[] = ['name' => __('BackupLink configuration'), 'url' => 'backuplinkconfig'];
            $tabs[] = ['name' => __('Port Channel'), 'url' => 'portchannelconfig'];
            $tabs[] = ['name' => __('PDP configuration'), 'url' => 'pdpconfig'];
            $tabs[] = ['name' => __('MQTT configuration'), 'url' => 'mqttconfig'];
            $tabs[] = ['name' => __('GVRP Configuration'), 'url' => 'gvrpconfig'];
            $tabs[] = ['name' => __('Private VLAN'), 'url' => 'privatevlanconfig'];
            $tabs[] = ['name' => __('DDM Configuration'), 'url' => 'ddm'];
            $tabs[] = ['name' => __('IGMP Configuration'), 'url' => 'igmpconfig'];
            $tabs[] = ['name' => __('IPv6 MLD Snooping'), 'url' => 'mldsnoopingconfig'];
            $tabs[] = ['name' => __('DHCP Snooping'), 'url' => 'dhcpsnoopingconfig'];
            $tabs[] = ['name' => __('STP Configuration'), 'url' => 'stpconfig'];
            $tabs[] = ['name' => __('Ring Protection'), 'url' => 'ringprotection'];
            $tabs[] = ['name' => __('Multiple Ring Protection'), 'url' => 'multipleringprotection'];
        }

        // 100G switches: same order as the vendor's 100G L2 menu
        // (the other L2 tabs are hidden there by config_module_support.yaml).
        if ((\App\Services\DeviceCapabilities::for($device)['speed_slug'] ?? null) === '100g') {
            $order = ['vlansconfig', 'stpconfig', 'igmpconfig', 'arpconfig', 'lldpconfig', 'portchannelconfig', 'dhcpsnoopingconfig'];
            $rank = fn ($t) => ($i = array_search($t['url'], $order, true)) === false ? PHP_INT_MAX : $i;
            usort($tabs, fn ($a, $b) => $rank($a) <=> $rank($b));
        }

        return $tabs;
    }

    public function getl3configTabs(Device $device): array
    {
        $tabs = [
            ['name' => __('VLAN Interfaces and IP Addresses'), 'url' => 'vlansinterfaceandipadress'],
            ['name' => __('VLAN Interface IPv6'), 'url' => 'vlaninterfaceipv6config'],
            ['name' => __('Static Route'), 'url' => 'staticrouteconfig'],
            ['name' => __('IPv6 Route'), 'url' => 'ipv6routeconfig'],
            ['name' => __('OSPF'), 'url' => 'ospf100gconfig'],
            ['name' => __('IGMP Proxy'), 'url' => 'igmpproxyconfig'],
            ['name' => __('DHCP Configuration'), 'url' => 'dhcp100gconfig'],
            ['name' => __('DHCP Client'), 'url' => 'dhcpclientconfig'],
            ['name' => __('DHCP Server'), 'url' => 'dhcpserverconfig'],
            ['name' => __('IPv6 DHCP Client'), 'url' => 'ipv6dhcpclientconfig'],
            ['name' => __('IPv6 DHCP Server'), 'url' => 'ipv6dhcpserverconfig'],
        ];

        if ($device->macs()->exists()) {
            
        }

        return $tabs;
    }

    public function getportconfigTabs(Device $device): array
    {
        $tabs = [
            ['name' => __('Port Configuration'), 'url' => 'portconfig'],
            ['name' => __('Rate Limit'), 'url' => 'ratelimitconfig'],
            ['name' => __('Port Mirror'), 'url' => 'portmirrorconfig'],
            ['name' => __('Keepalive'), 'url' => 'keepaliveconfig'],
            ['name' => __('Loopback Detection'), 'url' => 'loopbackdetectionconfig'],
            ['name' => __('Cable Information'), 'url' => 'cableinfoconfig'],
            ['name' => __('Port Filter'), 'url' => 'portfilterconfig'],
            ['name' => __('Storm Control'), 'url' => 'stormcontrolconfig'],
            ['name' => __('Port Protect Group'), 'url' => 'portprotectgroupconfig'],
            ['name' => __('Port Security'), 'url' => 'portsecurityconfig'],
        ];

        return $tabs;
    }

    public function getsysmanageconfigTabs(Device $device): array
    {
        $tabs = [
            ['name' => __('System Software'), 'url' => 'systemsoftware'],
            ['name' => __('NTP'), 'url' => 'ntp'],
        ];

        if ($device->macs()->exists()) {
            $tabs[] = ['name' => __('Startup-Config'), 'url' => 'startupconfig'];
            $tabs[] = ['name' => __('Port Config'), 'url' => 'dayfirst'];
            $tabs[] = ['name' => __('Reboot'), 'url' => 'reboot'];
        }

        return $tabs;
    }

    /**
     * @return array[]
     */
    

    private function loadSettings(Request $request): void
    {
        $input = $request->only(['perPage', 'sort', 'order', 'disabled', 'ignored', 'admin', 'status']);
        $saved = UserPref::getPref($request->user(), 'ports_ui_settings') ?? [];

        $this->settings = $input + $saved + $this->defaults;

        if ($this->settings != $saved) {
            if ($this->settings == $this->defaults) {
                UserPref::forgetPref($request->user(), 'ports_ui_settings');
            } else {
                UserPref::setPref($request->user(), 'ports_ui_settings', $this->settings);
            }
        }
    }

    private function getFilteredPortsQuery(Device $device, array $relationships = []): Builder
    {
        $orderBy = match ($this->settings['sort']) {
            'traffic' => \DB::raw('ports.ifInOctets_rate + ports.ifOutOctets_rate'),
            'speed' => 'ifSpeed',
            'media' => 'ifType',
            'mac' => 'ifPhysAddress',
            'port' => 'ifName',
            default => 'ifIndex',
        };

        return Port::where('device_id', $device->device_id)
            ->isNotDeleted()
            ->hasAccess(Auth::user())->with($relationships)
            ->when(! $this->settings['disabled'], fn (Builder $q, $disabled) => $q->where('disabled', 0))
            ->when(! $this->settings['ignored'], fn (Builder $q, $disabled) => $q->where('ignore', 0))
            ->when($this->settings['admin'] != 'any', fn (Builder $q, $admin) => $q->where('ifAdminStatus', $this->settings['admin']))
            ->when($this->settings['status'] != 'any', fn (Builder $q, $admin) => $q->where('ifOperStatus', $this->settings['status']))
            ->when($this->settings['sort'] == 'port', fn (Builder $q, $sort) => $q
                ->orderByRaw('SOUNDEX(ifName) ' . $this->settings['order'])
                ->orderByRaw('CHAR_LENGTH(ifName) ' . $this->settings['order'])
                ->orderByRaw('lower(ifName) ' . $this->settings['order'])
            )
            ->orderBy($orderBy, $this->settings['order']);
    }

    /**
     * get the ports sub tab name including handling legacy urls
     */
    private function parseTab(Request $request): string
    {
        if (preg_match('#view=([^/?&]+)#', $request->fullUrl(), $matches)) {
            return match ($matches[1]) {
                'neighbours' => 'links',
                default => $matches[1],
            };
        }

        return $request->route('vars', 'detail'); // fourth segment is called vars to handle legacy urls
    }

    private function pageLinks(Request $request): array
    {
        $disabled = $this->settings['disabled'];
        $ignored = $this->settings['ignored'];
        $admin = $this->settings['admin'] == 'any';
        $status = $this->settings['status'] == 'up';

        return [
            [
                'icon' => $status ? 'fa-regular fa-square-check' : 'fa-regular fa-square',
                'url' => $request->fullUrlWithQuery(['status' => $status ? $this->defaults['status'] : 'up']),
                'title' => __('port.filters.status_up'),
                'external' => false,
            ],
            [
                'icon' => $admin ? 'fa-regular fa-square-check' : 'fa-regular fa-square',
                'url' => $request->fullUrlWithQuery(['admin' => $admin ? $this->defaults['admin'] : 'any']),
                'title' => __('port.filters.admin_down'),
                'external' => false,
            ],
            [
                'icon' => $disabled ? 'fa-regular fa-square-check' : 'fa-regular fa-square',
                'url' => $request->fullUrlWithQuery(['disabled' => ! $disabled]),
                'title' => __('port.filters.disabled'),
                'external' => false,
            ],
            [
                'icon' => $ignored ? 'fa-regular fa-square-check' : 'fa-regular fa-square',
                'url' => $request->fullUrlWithQuery(['ignored' => ! $ignored]),
                'title' => __('port.filters.ignored'),
                'external' => false,
            ],
        ];
    }
}
