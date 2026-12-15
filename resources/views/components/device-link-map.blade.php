<div>
    <span class="tw:text-nowrap tw:pr-1">
        <span class="tw:text-xl tw:font-bold">{{ $device->displayName() }}</span>
        {{ $device->hardware }}
    </span>
    <span class="tw:text-nowrap tw:pl-2 tw:pr-1">
        @if($device->os){{ \App\Facades\LibrenmsConfig::getOsSetting($device->os, 'text') }}@endif
        {{ $device->version }}
    </span>
    <span class="tw:text-nowrap tw:pl-2">
        @if($device->feature)({{ $device->features }})@endif
        @if($device->location)[{{ $device->location }}]@endif
    </span>
 

   @if($device->ports && $device->ports->count())
    @php
        // Telequill switch faceplate: physical ports only, laid out in two rows
        // (even port numbers on top, odd on the bottom). Per-port green/grey; if the
        // whole switch is down, every port shows red.
        $tqDevDown = ! $device->status;
        $tqPhysical = ['ethernetCsmacd', 'gigabitEthernet', 'fastEther', 'fastEtherFX', 'infiniband'];
        $tqPorts = $device->ports->filter(function ($p) use ($tqPhysical) {
            return in_array($p->ifType, $tqPhysical, true);
        });
        if ($tqPorts->isEmpty()) {
            $tqPorts = $device->ports; // fallback: show all if no physical ports detected
        }
        $tqPorts = $tqPorts->map(function ($p) {
            preg_match('/(\d+)\s*$/', $p->ifName ?? $p->ifDescr ?? '', $m);
            return (object) [
                'num'   => isset($m[1]) ? (int) $m[1] : (int) $p->ifIndex,
                'up'    => $p->ifOperStatus === 'up',
                'descr' => $p->ifDescr,
            ];
        })->sortBy('num')->values();
        $tqTop = $tqPorts->filter(fn ($p) => $p->num % 2 === 0)->values();
        $tqBot = $tqPorts->filter(fn ($p) => $p->num % 2 === 1)->values();
    @endphp
    <div class="tq-face {{ $tqDevDown ? 'tq-face-down' : '' }}">
        <div class="tq-face-model">{{ $device->hardware ?: $device->displayName() }}@if($tqDevDown) &middot; {{ __('Down') }}@endif</div>
        <div class="tq-face-rows">
            <div class="tq-face-row">
                @foreach($tqTop as $p)
                    <div class="tq-face-port">
                        <div class="tq-face-num">{{ $p->num }}</div>
                        <div class="tq-face-jack {{ $tqDevDown ? 'j-red' : ($p->up ? 'j-up' : 'j-down') }}" title="{{ $p->descr }}"></div>
                    </div>
                @endforeach
            </div>
            <div class="tq-face-row">
                @foreach($tqBot as $p)
                    <div class="tq-face-port">
                        <div class="tq-face-jack {{ $tqDevDown ? 'j-red' : ($p->up ? 'j-up' : 'j-down') }}" title="{{ $p->descr }}"></div>
                        <div class="tq-face-num">{{ $p->num }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endif








    @foreach($graphs as $graph)
        @isset($graph['text'], $graph['graph'])
            <x-graph-row loading="lazy" :device="$device" :type="$graph['graph']" :title="$graph['text']" :graphs="[['from' => '-1d'], ['from' => '-7d']]"></x-graph-row>
        @endisset
    @endforeach
</div>
