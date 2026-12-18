{{--
    Telequill override of resources/views/components/device/page.blade.php – Design B.
    Keeps everything from the stock header: logo, VM host link, maintenance icon, device link + popup,
    type icon, location, overview mini graphs, the tabs and the stock links menu (primary link + ⋮).
    Overview tab: navy profile panel on the left + Telequill summary, then the original overview panels.
    Other tabs: the same profile as a banner on top, tab content full width.
    Delete this file to return to the stock LibreNMS device header.
--}}
@php
    $tqp = \App\Services\TelequillDeviceSummary::profile($device);
    $tqTab = str_replace('tab=', '', (string) request()->route('tab')) ?: 'overview';
    $tqOverview = request()->routeIs('device') && $tqTab === 'overview';
@endphp
<div class="container-fluid tq-device-page tq-b {{ $tqOverview ? 'tq-b-ov' : 'tq-b-tab' }}">
    <div class="tq-b-lay">
        <aside class="tq-b-prof {{ $alertClass }} {{ $tqp['disabled'] ? 'is-disabled' : ($tqp['up'] ? 'is-up' : 'is-down') }}">
            <div class="tq-b-id">
                <div class="tq-b-logo"><img src="{{ url($device->logo()) }}" title="{{ $device->logo() }}" alt=""></div>
                <div class="tq-b-idtext">
                    <div class="tq-b-name">
                        @if($parentDeviceId)
                            <a href="{{ route('device.legacy', $parentDeviceId) }}" title="{{ __('device.vm_host') }}"><i class="fa fa-server fa-fw"></i></a>
                        @endif
                        @if($device->isUnderMaintenance())
                            <span title="{{ __('device.scheduled_maintenance') }}" class="fa fa-wrench fa-fw"></span>
                        @endif
                        <x-device-link :device="$device"/>
                        @if($typeIcon)
                            <i class="fa-solid fa-{{ $typeIcon }}" title="{{ $typeText }}"></i>
                        @endif
                    </div>
                    <div class="tq-b-sub">
                        @php($tqSub = array_filter([
                            $tqp['name'] !== $device->displayName() ? $tqp['name'] : null,
                            $tqp['ip'] !== $device->displayName() ? $tqp['ip'] : null,
                            $tqOverview ? null : $tqp['hardware'],
                        ]))
                        {{ implode(' · ', $tqSub) }}
                    </div>
                    <span class="tq-b-status">
                        <i></i>
                        @if($tqp['disabled'])
                            {{ __('Disabled') }}
                        @elseif($tqp['up'])
                            {{ __('Online') }}@if($tqp['uptime'] && ! $tqOverview) · {{ $tqp['uptime'] }}@endif
                        @else
                            {{ __('Offline') }}
                        @endif
                    </span>
                </div>
            </div>

            @if($tqOverview)
                {{-- the original System (device information) panel is moved here by the page script --}}
                <div class="tq-b-sysinfo-slot" id="tq-b-sysinfo-slot"></div>
            @endif

            <dl class="tq-b-facts">
                {{-- On Overview these are listed once, in the original System panel below --}}
                @unless($tqOverview)
                @if($tqp['hardware'])<div><dt>{{ __('Hardware') }}</dt><dd>{{ $tqp['hardware'] }}</dd></div>@endif
                @if($tqp['version'])<div><dt>{{ __('Firmware') }}</dt><dd>{{ $tqp['version'] }}</dd></div>@endif
                @if($tqp['serial'])<div><dt>{{ __('Serial') }}</dt><dd>{{ $tqp['serial'] }}</dd></div>@endif
                <div><dt>{{ __('Location') }}</dt><dd>
                    @if($device->location)
                        <a href="{{ url('/devices/location=' . urlencode($device->location)) }}">{{ $device->location }}</a>
                    @else
                        —
                    @endif
                </dd></div>
                @endunless
                <div><dt>{{ __('Last polled') }}</dt><dd>{{ $tqp['last_polled'] ? $tqp['last_polled']->format('d M H:i') : '—' }}</dd></div>
                @unless($tqOverview)
                    <div><dt>{{ __('Last discovered') }}</dt><dd>{{ $tqp['last_discovered'] ? $tqp['last_discovered']->format('d M H:i') : '—' }}</dd></div>
                @endunless
                <div><dt>{{ __('Open alerts') }}</dt><dd>
                    <a href="{{ route('device.legacy', [$device->device_id, 'alerts']) }}" class="{{ $tqp['alerts']['total'] ? 'tq-b-bad' : '' }}">{{ $tqp['alerts']['total'] }}@if($tqp['alerts']['total']) <small>({{ $tqp['alerts']['critical'] }} {{ __('crit') }} · {{ $tqp['alerts']['warning'] }} {{ __('warn') }})</small>@endif</a>
                </dd></div>
            </dl>

            <div class="tq-b-acts">
                @if($tqp['can_update'])
                    <button type="button" class="tq-b-act gold" data-rediscover="{{ route('device.rediscover', [$device->device_id]) }}" title="{{ __('Schedule the device for immediate rediscovery by the poller') }}"><i class="fa fa-retweet"></i> {{ __('Rediscover') }}</button>
                    <a class="tq-b-act" href="{{ route('device.legacy', [$device->device_id, 'edit']) }}"><i class="fa fa-gear"></i> {{ __('Edit') }}</a>
                @endif
                <a class="tq-b-act" href="https://{{ $device->hostname }}" target="_blank" rel="noopener" onclick="http_fallback(this); return false;"><i class="fa fa-globe"></i> {{ __('Web') }}</a>
                <a class="tq-b-act" href="{{ route('device.legacy', [$device->device_id, 'configuration']) }}"><i class="fa fa-file-text-o"></i> {{ __('Config') }}</a>
            </div>

            @php($tqGraphs = $overviewGraphs())
            @if(count($tqGraphs))
                <div class="tq-b-graphs">
                    @foreach($tqGraphs as $graph)
                        {{-- drawn at the size it is shown (sidebar on Overview, small tiles on other tabs) so it stays sharp --}}
                        @php($graph = array_merge($graph, $tqOverview ? ['width' => 236, 'height' => 52] : ['width' => 170, 'height' => 40]))
                        <div class="tq-b-graph">
                            <div class="tq-b-graph-title">{{ $graph['popup_title'] }}</div>
                            <x-graph-popup :vars="$graph" :type="$graph['type']" :width="$graph['width']" :height="$graph['height']"
                                           :popup-title="$graph['popup_title']" :device="$device"></x-graph-popup>
                        </div>
                    @endforeach
                </div>
            @endif
        </aside>

        <div class="tq-b-main">
            <x-device.page-tabs :device="$device" :dropdown-links="$dropdownLinks"/>

            @if($tqOverview)
                @include('device-overview-summary')
            @endif

            <div class="tab-content tw:mt-4">
                <div class="tab-pane active">

                    {{ $slot }}

                </div>
            </div>
            @if($tqOverview)
                <script>
                    // Show the original System panel (device information, location map…) once, in the left profile panel.
                    // The panel element itself is moved, so all its data, buttons and map keep working.
                    (function () {
                        var slot = document.getElementById('tq-b-sysinfo-slot');
                        var panel = document.querySelector('.tq-b-ov .tab-content .device-overview');
                        if (!slot || !panel) return;
                        var wrapper = panel.closest('.row');
                        slot.appendChild(panel);
                        panel.classList.add('tq-sysinfo');
                        if (wrapper && !wrapper.querySelector('.panel')) wrapper.style.display = 'none';
                    })();
                </script>
            @endif
        </div>
    </div>
</div>
@if($tqp['can_update'])
    @push('scripts')
        <script>
            document.addEventListener('click', function (e) {
                const btn = e.target.closest('[data-rediscover]');
                if (!btn) return;
                fetch(btn.dataset.rediscover, {
                    method: 'POST',
                    headers: {'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').content}
                })
                    .then(r => r.json())
                    .then(d => toastr[d.status === 'ok' ? 'success' : 'error'](d.message))
                    .catch(() => toastr.error('An error occurred setting this device to be rediscovered'));
            });
        </script>
    @endpush
@endif
