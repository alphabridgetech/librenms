{{-- Telequill: bottom tab bar on phones (styled in html/css/telequill-theme.css, hidden on larger screens) --}}
@php
    $tqPath = request()->path();
    $tqOn = fn (array $prefixes) => collect($prefixes)->contains(fn ($p) => $p === '/' ? $tqPath === '/' : str_starts_with($tqPath, $p)) ? 'on' : '';
@endphp
<nav class="tq-mtabs" aria-label="{{ __('Quick navigation') }}">
    <a class="{{ $tqOn(['/', 'overview', 'dashboard']) }}" href="{{ url('/') }}"><i class="fa fa-home" aria-hidden="true"></i>{{ __('Home') }}</a>
    <a class="{{ $tqOn(['devices', 'device/', 'device']) }}" href="{{ url('devices') }}"><i class="fa fa-server" aria-hidden="true"></i>{{ __('Devices') }}</a>
    <a class="{{ $tqOn(['alerts', 'alert-log', 'alert']) }}" href="{{ url('alerts') }}"><i class="fa fa-exclamation-circle" aria-hidden="true"></i>{{ __('Alerts') }}</a>
    <a class="{{ $tqOn(['ports', 'port']) }}" href="{{ url('ports') }}"><i class="fa fa-link" aria-hidden="true"></i>{{ __('Ports') }}</a>
    <a href="#" onclick="event.preventDefault(); window.scrollTo(0, 0); $('#navHeaderCollapse').collapse('toggle');"><i class="fa fa-bars" aria-hidden="true"></i>{{ __('More') }}</a>
</nav>
