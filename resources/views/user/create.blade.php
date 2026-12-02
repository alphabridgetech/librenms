@extends('layouts.librenmsv1')

@section('title', __('Create User'))

@section('content')
<div class="container">
    <div class="row">
        <form action="{{ route('users.store') }}" method="POST" role="form"
              class="form-horizontal col-md-8 col-md-offset-2">
            <legend>{{ __('Create User') }}</legend>
            @csrf

            {{-- licence user limit (App\Services\LicenceLimits) --}}
            @php
                $licState = \App\Services\LicenceLimits::state();
                $licUsed = \App\Models\User::count();
                $licLimit = $licState['status'] === 'valid' ? $licState['max_users'] : null;
                $licBlock = \App\Services\LicenceLimits::userBlockReason();
            @endphp
            @php
                $licLeft = $licLimit === null ? null : max(0, $licLimit - $licUsed);
                $licTone = $licBlock ? 'bad' : ($licLeft !== null && $licLeft <= 1 ? 'warn' : 'ok');
                $licPct = $licLimit ? min(100, (int) round($licUsed * 100 / $licLimit)) : ($licLimit === 0 ? 100 : 0);
                if ($licState['status'] !== 'valid') {
                    $licNote = $licState['message'] . ' ' . __('New users can\'t be added.');
                } elseif ($licBlock) {
                    $licNote = __('No more users can be added. Remove a user or upload a licence that allows more.');
                } elseif ($licLimit === null) {
                    $licNote = __('The licence has no user limit.');
                } else {
                    $licNote = trans_choice('{1} :n more user can be added.|[2,*] :n more users can be added.', $licLeft, ['n' => $licLeft]);
                }
            @endphp
            <div class="lic-user lic-user-{{ $licTone }}">
                <div class="lic-user-icon"><i class="fa {{ $licBlock ? 'fa-ban' : 'fa-users' }}"></i></div>
                <div class="lic-user-body">
                    <div class="lic-user-top">
                        <span class="lic-user-label">{{ __('Licence users') }}</span>
                        <span class="lic-user-count">
                            {{ $licUsed }}<small> / {{ $licState['status'] !== 'valid' ? '?' : ($licLimit ?? '∞') }}</small>
                        </span>
                    </div>
                    @if ($licLimit !== null)
                        <div class="lic-user-bar"><span style="width: {{ $licPct }}%"></span></div>
                    @endif
                    <div class="lic-user-note">
                        {{ $licNote }}
                        @can('admin') <a href="{{ route('license.smenu') }}">{{ __('View licence') }} <i class="fa fa-angle-right"></i></a> @endcan
                    </div>
                </div>
            </div>

            <div class="form-group @if($errors->has('username')) has-error @endif">
                <label for="realname" class="control-label col-sm-3">{{ __('Username') }}</label>
                <div class="col-sm-9">
                    <input type="text" class="form-control" id="username" name="username"
                           value="{{ old('username', $user->username) }}">
                    <span class="help-block">{{ $errors->first('username') }}</span>
                </div>
            </div>

            @include('user.form')

            <div class="form-group">
                <div class="col-sm-9 col-sm-offset-3">
                    <button type="submit" class="btn btn-primary" @if($licBlock) disabled title="{{ $licBlock }}" @endif>{{ __('Save') }}</button>
                    <a type="button" class="btn btn-danger" href="{{ route('users.index') }}">{{ __('Cancel') }}</a>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection

@push('styles')
<style>
    .lic-user {
        --lic-c: #1e6fd9; --lic-bg: #f2f7fe; --lic-line: #cfe0f8;
        display: flex; gap: 14px; align-items: center;
        margin: 4px 0 22px; padding: 14px 16px;
        background: var(--lic-bg); border: 1px solid var(--lic-line);
        border-left: 4px solid var(--lic-c); border-radius: 6px;
    }
    .lic-user-warn { --lic-c: #c77700; --lic-bg: #fff8ec; --lic-line: #f3dfb8; }
    .lic-user-bad  { --lic-c: #c62828; --lic-bg: #fdf3f3; --lic-line: #f1caca; }
    .lic-user-icon {
        flex: 0 0 40px; height: 40px; border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        background: #fff; color: var(--lic-c); font-size: 17px;
        box-shadow: 0 0 0 1px var(--lic-line);
    }
    .lic-user-body { flex: 1; min-width: 0; }
    .lic-user-top { display: flex; justify-content: space-between; align-items: baseline; }
    .lic-user-label { font-size: 11px; font-weight: 600; letter-spacing: .05em; text-transform: uppercase; color: #6b7785; }
    .lic-user-count { font-size: 20px; font-weight: 700; color: var(--lic-c); line-height: 1; }
    .lic-user-count small { font-size: 13px; font-weight: 600; color: #6b7785; }
    .lic-user-bar { height: 6px; margin: 8px 0 7px; background: rgba(0,0,0,.07); border-radius: 3px; overflow: hidden; }
    .lic-user-bar span { display: block; height: 100%; background: var(--lic-c); border-radius: 3px; }
    .lic-user-note { font-size: 12.5px; color: #3e4c59; margin-top: 4px; }
    .lic-user-bar + .lic-user-note { margin-top: 0; }
    .lic-user-note a { margin-left: 6px; font-weight: 600; color: var(--lic-c); white-space: nowrap; }
</style>
@endpush
