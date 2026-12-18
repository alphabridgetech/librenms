{{--
    Telequill override of resources/views/device/tabs/configuration.blade.php – Design C
    (icon rail for the categories, the chosen category's settings list, page header with the
    connection status, then the setting's own screen, unchanged).
    Same menu, same items, same screens as the stock file. Delete this file to go back to it.
--}}
@extends('layouts.librenmsv1')

@section('content')
    <x-device.page :device="$device" :dropdown-links="$data['dropdownLinks'] ?? []">
    @isset($data['submenu'])
        @php
            $cfgSelected = $vars;
            $cfgIsSelected = fn ($url) => $url === $cfgSelected;
            $cfgIcons = [
                'Overview' => 'fa-home',
                'Basic Configuration' => 'fa-pencil',
                'L2 Configuration' => 'fa-exchange',
                'L3 Configuration' => 'fa-sitemap',
                'Port Configuration' => 'fa-th',
                'System Management' => 'fa-cog',
            ];
            $cfgShort = [
                'Overview' => 'Overview',
                'Basic Configuration' => 'Basic',
                'L2 Configuration' => 'Layer 2',
                'L3 Configuration' => 'Layer 3',
                'Port Configuration' => 'Ports',
                'System Management' => 'System',
            ];
            // The un-named first group (Detail) is the "Overview" category.
            $cfgGroups = [];
            foreach ($data['submenu'] as $header => $items) {
                if (! empty($items)) {
                    $cfgGroups[is_int($header) ? 'Overview' : $header] = $items;
                }
            }
            $cfgActiveGroup = array_key_first($cfgGroups);
            $cfgActiveItem = null;
            foreach ($cfgGroups as $g => $items) {
                foreach ($items as $sm) {
                    if ($cfgIsSelected($sm['url'])) {
                        $cfgActiveGroup = $g;
                        $cfgActiveItem = $sm;
                    }
                }
            }
            $cfgTitle = $cfgActiveItem['name'] ?? __('Detail');
            $cfgCaps = \App\Services\DeviceCapabilities::for($device);
            $cfgSsh = $data['ssh_check'] ?? null;
        @endphp

        <div class="tqc">
            <nav class="tqc-rail" aria-label="{{ __('Configuration categories') }}">
                @foreach($cfgGroups as $g => $items)
                    <button type="button" class="tqc-rail-btn {{ $g === $cfgActiveGroup ? 'on' : '' }}" data-tqc-group="{{ \Illuminate\Support\Str::slug($g) }}" title="{{ $g }}">
                        <i class="fa {{ $cfgIcons[$g] ?? 'fa-circle' }}" aria-hidden="true"></i>
                        <span>{{ $cfgShort[$g] ?? $g }}</span>
                    </button>
                @endforeach
            </nav>

            <div class="tqc-list">
                @foreach($cfgGroups as $g => $items)
                    <div class="tqc-list-group {{ $g === $cfgActiveGroup ? 'on' : '' }}" id="tqc-group-{{ \Illuminate\Support\Str::slug($g) }}">
                        <div class="tqc-list-head">
                            <b>{{ $g === 'Overview' ? 'Overview' : $g }}</b>
                            <span>{{ count($items) }} {{ count($items) === 1 ? 'setting' : 'settings' }}</span>
                        </div>
                        @foreach($items as $sm)
                            <a class="tqc-item {{ $cfgIsSelected($sm['url']) ? 'on' : '' }}" href="{{ route('device.legacy', ['device' => $device_id, 'tab' => $current_tab, 'vars' => $sm['url']]) }}">
                                <span>{{ $sm['name'] }}</span><i class="fa fa-angle-right" aria-hidden="true"></i>
                            </a>
                        @endforeach
                    </div>
                @endforeach
            </div>

            <div class="tqc-content cfgsidebar-content">
                <div class="tqc-head">
                    <div class="tqc-head-main">
                        <div class="tqc-crumb">
                            {{ $title }} ›
                            @if($cfgActiveGroup !== 'Overview'){{ $cfgActiveGroup }} › @endif
                            <b>{{ $cfgTitle }}</b>
                        </div>
                        <h1>{{ $cfgTitle }}</h1>
                        <div class="tqc-caps" title="Worked out from discovery: OS detection, firmware and the fastest physical port">
                            <i class="fa fa-microchip"></i>
                            <strong>{{ $cfgCaps['hardware'] ?: '-' }}</strong>
                            · {{ $cfgCaps['family_text'] }}
                            @if($cfgCaps['speed'])
                                · <span class="label label-info">{{ $cfgCaps['speed'] }}</span>
                            @endif
                            · {{ $cfgCaps['port_count'] }} ports
                            · firmware {{ $cfgCaps['version'] ?: '-' }}
                        </div>
                    </div>
                    <div class="tqc-head-status">
                        @if($data['tab'] === 'noaccess')
                            <span class="tqc-chip warn"><i class="fa fa-lock"></i> {{ __('No permission') }}</span>
                        @elseif($data['tab'] === 'notsupported')
                            <span class="tqc-chip info"><i class="fa fa-info-circle"></i> {{ __('Not available on this switch') }}</span>
                        @elseif($cfgSsh && ! $cfgSsh['ok'])
                            <span class="tqc-chip crit"><i class="fa fa-plug"></i> {{ $cfgSsh['reason'] === 'refused' ? __('SSH is off on the switch') : ($cfgSsh['reason'] === 'no-inventory' ? __('No inventory file') : __('Switch not answering on SSH')) }}</span>
                            <a class="tqc-recheck" href="{{ url()->current() }}?recheck=1"><i class="fa fa-rotate-right"></i> {{ __('Check again') }}</a>
                        @elseif($cfgSsh)
                            <span class="tqc-chip ok"><i class="fa fa-circle"></i> {{ __('SSH port reachable') }}</span>
                        @endif
                        <span class="tqc-polled">{{ __('Last polled') }} {{ $device->last_polled ? $device->last_polled->format('d M H:i') : '—' }}</span>
                    </div>
                </div>

                <div class="tqc-body">
                    @includeFirst(['device.tabs.config.' . $data['tab'], 'device.tabs.config.home'])
                </div>
            </div>
        </div>
        <script>
            // Rail: switch the visible settings list without reloading; the chosen category is remembered.
            (function () {
                var rail = document.querySelector('.tqc-rail');
                if (!rail) return;
                rail.addEventListener('click', function (e) {
                    var btn = e.target.closest('.tqc-rail-btn');
                    if (!btn) return;
                    rail.querySelectorAll('.tqc-rail-btn').forEach(function (b) { b.classList.toggle('on', b === btn); });
                    document.querySelectorAll('.tqc-list-group').forEach(function (g) {
                        g.classList.toggle('on', g.id === 'tqc-group-' + btn.dataset.tqcGroup);
                    });
                });
                var active = document.querySelector('.tqc-item.on');
                if (active && active.scrollIntoView && window.matchMedia('(max-width: 991px)').matches) {
                    active.scrollIntoView({block: 'nearest', inline: 'center'});
                }
            })();
        </script>
    @else
        @includeFirst(['device.tabs.config.' . $data['tab'], 'device.tabs.config.home'])
    @endif
    </x-device.page>
@endsection
