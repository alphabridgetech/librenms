{{-- Telequill device overview (Design B). Shown above the original overview panels; nothing is removed. --}}
@php
    $tq = \App\Services\TelequillDeviceSummary::overview($device, (string) request('range', '24h'));
    $ring = function (?float $pct) { $pct = max(0, min(100, (float) $pct)); return round(213.6 * (1 - $pct / 100), 1); };
    $temp = $tq['env']['temperature'];
    $tempPct = $temp ? ($temp['high'] ? $temp['value'] / $temp['high'] * 100 : $temp['value']) : null;
    $portsPct = $tq['ports']['total'] ? $tq['ports']['up'] / $tq['ports']['total'] * 100 : 0;
@endphp
<div class="tq-b-ovw">
    <div class="tq-b-rings">
        <div class="tq-b-ring">
            <svg viewBox="0 0 80 80"><circle cx="40" cy="40" r="34" class="trk"/>
                @if($tq['cpu'] !== null)<circle cx="40" cy="40" r="34" class="val {{ $tq['cpu'] >= 85 ? 'crit' : ($tq['cpu'] >= 60 ? 'warn' : 'ok') }}" stroke-dashoffset="{{ $ring($tq['cpu']) }}"/>@endif
                <text x="40" y="45">{{ $tq['cpu'] !== null ? $tq['cpu'] . '%' : '—' }}</text></svg>
            <b>{{ __('CPU') }}</b><span>{{ __('Processor') }}</span>
        </div>
        <div class="tq-b-ring">
            <svg viewBox="0 0 80 80"><circle cx="40" cy="40" r="34" class="trk"/>
                @if($tq['memory'])<circle cx="40" cy="40" r="34" class="val {{ $tq['memory']['perc'] >= 85 ? 'crit' : ($tq['memory']['perc'] >= 50 ? 'warn' : 'ok') }}" stroke-dashoffset="{{ $ring($tq['memory']['perc']) }}"/>@endif
                <text x="40" y="45">{{ $tq['memory'] ? $tq['memory']['perc'] . '%' : '—' }}</text></svg>
            <b>{{ __('Memory') }}</b><span>{{ $tq['memory']['descr'] ?? __('Not reported') }}</span>
        </div>
        <div class="tq-b-ring">
            <svg viewBox="0 0 80 80"><circle cx="40" cy="40" r="34" class="trk"/>
                @if($temp)<circle cx="40" cy="40" r="34" class="val {{ $tempPct >= 90 ? 'crit' : ($tempPct >= 75 ? 'warn' : 'info') }}" stroke-dashoffset="{{ $ring($tempPct) }}"/>@endif
                <text x="40" y="45">{{ $temp ? round($temp['value']) . '°' : '—' }}</text></svg>
            <b>{{ __('Temperature') }}</b><span>@if($temp){{ $temp['high'] ? __('limit') . ' ' . round($temp['high']) . ' °C' : '°C' }}@else{{ __('Not reported') }}@endif</span>
        </div>
        <a class="tq-b-ring" href="{{ route('device.legacy', [$device->device_id, 'ports']) }}">
            <svg viewBox="0 0 80 80"><circle cx="40" cy="40" r="34" class="trk"/>
                <circle cx="40" cy="40" r="34" class="val gold" stroke-dashoffset="{{ $ring($portsPct) }}"/>
                <text x="40" y="45" class="sm">{{ $tq['ports']['up'] }}/{{ $tq['ports']['total'] }}</text></svg>
            <b>{{ __('Ports up') }}</b><span>{{ $tq['ports']['down'] }} {{ __('down') }}@if($tq['ports']['off']) · {{ $tq['ports']['off'] }} {{ __('off') }}@endif</span>
        </a>
    </div>

    @if($tq['panel']['total'])
        <div class="tq-b-card">
            <div class="tq-b-head"><h3>{{ __('Front panel') }}</h3>
                <span class="tq-b-legend"><i class="up"></i>{{ __('link up') }} <i class="down"></i>{{ __('down') }} <i class="off"></i>{{ __('disabled') }}</span></div>
            <div class="tq-b-face">
                <span class="tq-b-brand">TELEQUILL</span>
                @if(count($tq['panel']['copper']))
                    <div class="tq-b-rj">
                        @foreach($tq['panel']['copper'] as $i => $p)
                            <a href="{{ $p['url'] }}" class="{{ $p['state'] }}" style="grid-row: {{ $i % 2 + 1 }}; grid-column: {{ intdiv($i, 2) + 1 }}"
                               title="{{ $p['name'] }}{{ $p['alias'] ? ' – ' . $p['alias'] : '' }} ({{ $p['state'] }})">{{ $p['label'] }}</a>
                        @endforeach
                    </div>
                @endif
                @if(count($tq['panel']['sfp']))
                    <div class="tq-b-sfp">
                        @foreach($tq['panel']['sfp'] as $i => $p)
                            <a href="{{ $p['url'] }}" class="{{ $p['state'] }}" style="grid-row: {{ $i % 2 + 1 }}; grid-column: {{ intdiv($i, 2) + 1 }}"
                               title="{{ $p['name'] }}{{ $p['alias'] ? ' – ' . $p['alias'] : '' }} ({{ $p['state'] }}, SFP)">{{ $p['label'] }}</a>
                        @endforeach
                    </div>
                @endif
            </div>
            <div class="tq-b-note">{{ $tq['panel']['total'] }} {{ __('physical ports') }} · {{ __('hover a port for its name, click to open it') }}</div>
        </div>
    @endif

    <div class="tq-b-two">
        <div class="tq-b-card">
            <div class="tq-b-head"><h3>{{ __('Traffic') }}</h3>
                <div class="tq-b-range">
                    @foreach(array_keys(\App\Services\TelequillDeviceSummary::RANGES) as $r)
                        <a href="{{ route('device.legacy', [$device->device_id, 'overview']) }}?range={{ $r }}" class="{{ $tq['range'] === $r ? 'on' : '' }}">{{ $r }}</a>
                    @endforeach
                </div></div>
            <a href="{{ route('device.legacy', [$device->device_id, 'graphs']) }}" class="tq-b-graphimg">{!! $tq['traffic'] !!}</a>
        </div>

        <div class="tq-b-card">
            <div class="tq-b-head"><h3>{{ __('Environment') }}</h3>
                @if($tq['env']['power'])<span class="tq-b-pill {{ $tq['env']['power']['class'] }}">{{ __('Power') }}: {{ $tq['env']['power']['text'] }}</span>@endif</div>
            <div class="tq-b-mini">
                <div><span>{{ __('Humidity') }}</span><b>{{ $tq['env']['humidity'] ? $tq['env']['humidity']['value'] . ' %' : '—' }}</b></div>
                <div><span>{{ __('Voltage') }}</span><b>{{ $tq['env']['voltage'] ? number_format($tq['env']['voltage']['value'], 1) . ' V' : '—' }}</b></div>
                <div><span>{{ __('Fans') }}</span>
                    @if($tq['env']['fans'])
                        <b class="{{ $tq['env']['fans']['ok'] == $tq['env']['fans']['total'] ? 'tq-b-good' : 'tq-b-bad' }}">{{ $tq['env']['fans']['ok'] }}/{{ $tq['env']['fans']['total'] }}</b>
                        @isset($tq['env']['fans']['rpm'])<small>{{ $tq['env']['fans']['rpm'] }} rpm</small>@endisset
                    @else<b>—</b>@endif
                </div>
            </div>
            @if(count($tq['optics']))
                <div class="tq-b-head tq-b-sub2"><h3>{{ __('Optics') }}</h3><span class="tq-b-note">Rx / Tx dBm · °C</span></div>
                <table class="tq-b-optics">
                    @foreach($tq['optics'] as $port => $o)
                        <tr><td>{{ preg_replace('/^GigaEthernet/i', 'Gi', $port) }}</td>
                            <td>{{ $o['rx'] ?? '—' }}</td><td>{{ $o['tx'] ?? '—' }}</td><td>{{ isset($o['temp']) ? $o['temp'] . ' °C' : '—' }}</td></tr>
                    @endforeach
                </table>
            @endif
            <a class="tq-b-more" href="{{ route('device.legacy', [$device->device_id, 'health']) }}">{{ __('All sensors') }} ›</a>
        </div>
    </div>

    @if(count($tq['events']))
        <div class="tq-b-card">
            <div class="tq-b-head"><h3>{{ __('Activity') }}</h3><a class="tq-b-more" href="{{ route('device.legacy', [$device->device_id, 'logs']) }}">{{ __('Open event log') }} ›</a></div>
            <div class="tq-b-tl">
                @foreach($tq['events'] as $e)
                    <div class="{{ $e['class'] }}" title="{{ $e['full'] }}"><span class="msg">{{ $e['message'] }}</span><span class="tm">{{ \Illuminate\Support\Carbon::parse($e['time'])->format('d M H:i') }}</span></div>
                @endforeach
            </div>
        </div>
    @endif
</div>
