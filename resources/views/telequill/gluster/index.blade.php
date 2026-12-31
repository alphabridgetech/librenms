@extends('layouts.librenmsv1')

@section('title', __('Gluster Dashboard'))

@section('content')
@php
    $bytes = fn ($b) => $b === null ? '-' : \LibreNMS\Util\Number::formatBi($b, 1, 3, 'B');
    $summary = $gluster['summary'] ?? [];
    $card = fn (string $label, string $value, bool $good, string $icon) => compact('label', 'value', 'good', 'icon');
@endphp
<style>
    .tq-gl-cards { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 18px; }
    .tq-gl-card { flex: 1 1 160px; border: 1px solid #ddd; border-radius: 6px; padding: 12px 14px; background: #fff; }
    .tq-gl-card .v { font-size: 22px; font-weight: bold; }
    .tq-gl-card.good .v { color: #1e7b34; } .tq-gl-card.bad .v { color: #b42318; }
    .tq-gl-card .l { color: #666; font-size: 12px; text-transform: uppercase; }
    .tq-gl table { table-layout: fixed; width: 100%; } .tq-gl td { overflow-wrap: anywhere; vertical-align: middle !important; }
    .tq-gl .progress { margin: 0; height: 14px; }
</style>
<div class="container-fluid tq-gl">
    <div class="page-header" style="display:flex; justify-content:space-between; align-items:flex-end;">
        <h2 style="margin:0;"><i class="fa fa-hdd-o"></i> {{ __('Gluster Dashboard') }}
            <small>{{ $gluster['host'] ?: __('no node set') }} @if(! empty($gluster['version'])) · {{ $gluster['version'] }} @endif</small></h2>
        <div>
            <span class="text-muted" style="font-size:12px; margin-right:6px;">{{ __('Read at :time', ['time' => $gluster['fetched_at']]) }}</span>
            <a href="{{ route('telequill.gluster', ['refresh' => 1]) }}" class="btn btn-default btn-sm"><i class="fa fa-refresh"></i> {{ __('Refresh') }}</a>
            @can('settings.update')
                <a href="{{ route('settings', ['tab' => 'gluster']) }}" class="btn btn-default btn-sm"><i class="fa fa-cog"></i> {{ __('Settings') }}</a>
            @endcan
        </div>
    </div>

    @if(! $gluster['ok'])
        <div class="alert alert-danger"><i class="fa fa-exclamation-triangle"></i> {{ __('Could not read the Gluster cluster.') }}<br>{{ $gluster['error'] ?? '' }}</div>
    @else
        <div class="tq-gl-cards">
            @foreach([
                $card(__('Nodes connected'), $summary['peers_connected'] . ' / ' . $summary['peers'], $summary['peers_connected'] === $summary['peers'], 'server'),
                $card(__('Volumes started'), $summary['volumes_started'] . ' / ' . $summary['volumes'], $summary['volumes_started'] === $summary['volumes'], 'database'),
                $card(__('Bricks online'), $summary['bricks_online'] . ' / ' . $summary['bricks'], $summary['bricks_online'] === $summary['bricks'], 'hdd-o'),
                $card(__('Heal pending'), (string) $summary['heal_pending'], $summary['heal_pending'] === 0, 'medkit'),
                $card(__('Split-brain'), (string) $summary['split_brain'], $summary['split_brain'] === 0, 'chain-broken'),
                $card(__('Geo-rep faulty'), (string) $summary['geo_faulty'], $summary['geo_faulty'] === 0, 'globe'),
            ] as $c)
                <div class="tq-gl-card {{ $c['good'] ? 'good' : 'bad' }}">
                    <div class="l"><i class="fa fa-{{ $c['icon'] }}"></i> {{ $c['label'] }}</div>
                    <div class="v">{{ $c['value'] }}</div>
                </div>
            @endforeach
        </div>

        <div class="panel panel-default">
            <div class="panel-heading"><strong><i class="fa fa-server"></i> {{ __('Nodes') }}</strong></div>
            <table class="table table-condensed table-striped">
                <thead><tr><th>{{ __('Node') }}</th><th>{{ __('UUID') }}</th><th style="width:30%">{{ __('State') }}</th></tr></thead>
                <tbody>
                @forelse($gluster['peers'] as $peer)
                    <tr>
                        <td><strong>{{ $peer['hostname'] }}</strong> @if($peer['hostname'] === 'localhost' && $gluster['host'])<small class="text-muted">({{ $gluster['host'] }})</small>@endif</td>
                        <td><small><code>{{ $peer['uuid'] }}</code></small></td>
                        <td><span class="label label-{{ $peer['connected'] ? 'success' : 'danger' }}">{{ $peer['connected'] ? __('Connected') : __('Disconnected') }}</span> <small class="text-muted">{{ $peer['state'] }}</small></td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-muted">{{ __('No nodes.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @forelse($gluster['volumes'] as $volume)
            <div class="panel panel-{{ $volume['started'] ? 'default' : 'warning' }}">
                <div class="panel-heading">
                    <strong><i class="fa fa-database"></i> {{ $volume['name'] }}</strong>
                    <span class="label label-{{ $volume['started'] ? 'success' : 'warning' }}">{{ $volume['status'] }}</span>
                    <span class="text-muted">&nbsp;{{ $volume['type'] }} · {{ trans_choice(':count brick|:count bricks', $volume['brick_count']) }}@if($volume['replica'] > 1) · {{ __('replica :n', ['n' => $volume['replica']]) }}@endif · {{ $volume['transport'] }}</span>
                    @if($volume['heal'])
                        <span class="pull-right">
                            {{ __('Heal pending') }}: <span class="label label-{{ $volume['heal']['pending'] ? 'warning' : 'success' }}">{{ $volume['heal']['pending'] }}</span>
                            {{ __('Split-brain') }}: <span class="label label-{{ $volume['heal']['split_brain'] ? 'danger' : 'success' }}">{{ $volume['heal']['split_brain'] }}</span>
                        </span>
                    @endif
                </div>
                <table class="table table-condensed table-striped">
                    <thead><tr><th style="width:34%">{{ __('Brick') }}</th><th style="width:10%">{{ __('Status') }}</th><th style="width:8%">{{ __('Port') }}</th><th>{{ __('Disk used') }}</th><th style="width:12%">{{ __('Free') }}</th><th style="width:12%">{{ __('Heal pending') }}</th></tr></thead>
                    <tbody>
                    @foreach($volume['bricks'] as $brick)
                        @php
                            $used = ($brick['size_total'] ?? 0) > 0 ? round(100 * (1 - $brick['size_free'] / $brick['size_total'])) : null;
                            $healBrick = collect($volume['heal']['bricks'] ?? [])->firstWhere('name', $brick['name']);
                        @endphp
                        <tr>
                            <td><code>{{ $brick['name'] }}</code> @if($brick['arbiter'])<span class="label label-info">{{ __('arbiter') }}</span>@endif</td>
                            <td>
                                @if($brick['online'] === null)<span class="label label-default">{{ __('Unknown') }}</span>
                                @else<span class="label label-{{ $brick['online'] ? 'success' : 'danger' }}">{{ $brick['online'] ? __('Online') : __('Offline') }}</span>@endif
                            </td>
                            <td>{{ $brick['port'] ?? '-' }}</td>
                            <td>
                                @if($used !== null)
                                    <div class="progress"><div class="progress-bar progress-bar-{{ $used >= 90 ? 'danger' : ($used >= 80 ? 'warning' : 'success') }}" style="width: {{ $used }}%"></div></div>
                                    <small>{{ $used }}% {{ __('of') }} {{ $bytes($brick['size_total']) }}</small>
                                @else - @endif
                            </td>
                            <td>{{ $bytes($brick['size_free']) }}</td>
                            <td>
                                @if($healBrick)
                                    {{ $healBrick['pending'] }} @if($healBrick['split_brain'])<span class="label label-danger">{{ __(':n split-brain', ['n' => $healBrick['split_brain']]) }}</span>@endif
                                @else - @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @empty
            <div class="alert alert-info">{{ __('The cluster has no volumes.') }}</div>
        @endforelse

        @if($gluster['geo'])
            <div class="panel panel-default">
                <div class="panel-heading"><strong><i class="fa fa-globe"></i> {{ __('Geo-replication') }}</strong></div>
                <table class="table table-condensed table-striped">
                    <thead><tr><th>{{ __('Volume') }}</th><th>{{ __('Primary node / brick') }}</th><th>{{ __('Secondary') }}</th><th>{{ __('Secondary node') }}</th><th>{{ __('Status') }}</th><th>{{ __('Crawl') }}</th><th>{{ __('Last synced') }}</th></tr></thead>
                    <tbody>
                    @foreach($gluster['geo'] as $pair)
                        <tr>
                            <td>{{ $pair['volume'] }}</td>
                            <td>{{ $pair['primary_node'] }} <small class="text-muted">{{ $pair['primary_brick'] }}</small></td>
                            <td>{{ $pair['secondary'] }}</td>
                            <td>{{ $pair['secondary_node'] }}</td>
                            <td><span class="label label-{{ strcasecmp($pair['status'], 'Active') === 0 ? 'success' : (strcasecmp($pair['status'], 'Passive') === 0 ? 'info' : 'danger') }}">{{ $pair['status'] }}</span></td>
                            <td>{{ $pair['crawl_status'] }}</td>
                            <td>{{ $pair['last_synced'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif
</div>
@endsection
