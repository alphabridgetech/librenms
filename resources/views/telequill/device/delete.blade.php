{{--
    Telequill: Delete Device page with multi-device delete.
    Overrides LibreNMS resources/views/device/delete.blade.php (Telequill views are found first,
    see App\Providers\TelequillViewServiceProvider). Devices are removed through POST delhost/bulk
    (App\Http\Controllers\DeviceBulkDeleteController) in batches, so any number of devices can be
    deleted without a request timeout and the page shows progress per device.
--}}
@extends('layouts.librenmsv1')

@section('title', __('device.delete_device'))

@section('content')
<div class="tw:max-w-4xl tw:mx-auto tw:px-4">
    <x-panel x-data="telequillDeviceDelete">
        <x-slot name="title">
            {{ __('device.delete_device') }}
        </x-slot>
        @if (session('success'))
            <div class="tw:mb-6 tw:rounded-md tw:bg-green-50 tw:dark:bg-green-900/30 tw:border tw:border-green-200 tw:dark:border-green-700 tw:px-4 tw:py-3 tw:text-green-800 tw:dark:text-green-300">
                {{ session('success') }}
            </div>
        @endif

        <div class="tw:rounded-md tw:bg-red-50 tw:dark:bg-red-900/30 tw:border tw:border-red-200 tw:dark:border-red-700 tw:px-4 tw:py-3 tw:text-red-800 tw:dark:text-red-300 tw:mb-6">
            <p class="tw:font-semibold">{{ __('device.warning_monitored') }}</p>
            <p>{{ __('device.warning_data') }}</p>
            <ul class="tw:ml-2">
                @foreach($data_warn as $item)
                    <li>{{ $item }}</li>
                @endforeach
            </ul>
        </div>

        <div>
            <div class="tw:flex tw:flex-wrap tw:items-end tw:justify-between tw:gap-2 tw:mb-1">
                <label for="device" class="tw:block tw:font-medium tw:text-gray-700 tw:dark:text-gray-300">
                    {{ __('Devices') }}
                    <span class="tw:font-normal tw:text-gray-500 tw:dark:text-gray-400" x-show="selected.length" x-text="'(' + selected.length + ' {{ __('selected') }})'"></span>
                </label>
                <div class="tw:flex tw:gap-2">
                    <button type="button"
                            class="tw:rounded-md tw:border tw:border-gray-300 tw:dark:border-gray-600 tw:bg-white tw:dark:bg-gray-700 tw:px-3 tw:py-1 tw:text-sm tw:text-gray-700 tw:dark:text-gray-300 tw:hover:bg-gray-100 tw:dark:hover:bg-gray-600 tw:disabled:opacity-40"
                            :disabled="running || loadingAll"
                            @click="selectAll()">
                        <i class="fa fa-fw" :class="loadingAll ? 'fa-spinner fa-spin' : 'fa-check-square-o'"></i>
                        {{ __('Select all devices') }}
                    </button>
                    <button type="button"
                            class="tw:rounded-md tw:border tw:border-gray-300 tw:dark:border-gray-600 tw:bg-white tw:dark:bg-gray-700 tw:px-3 tw:py-1 tw:text-sm tw:text-gray-700 tw:dark:text-gray-300 tw:hover:bg-gray-100 tw:dark:hover:bg-gray-600 tw:disabled:opacity-40"
                            :disabled="running || ! selected.length"
                            @click="clearSelection()">
                        <i class="fa fa-times fa-fw"></i>
                        {{ __('Clear') }}
                    </button>
                </div>
            </div>

            <select id="device" x-ref="deviceSelect" multiple class="tw:block tw:w-full"></select>
            <p class="tw:text-sm tw:text-gray-500 tw:dark:text-gray-400 tw:mt-1">{{ __('Search and pick one or more devices.') }}</p>

            <div class="tw:text-center tw:mt-4">
                <button
                    type="button"
                    class="tw:inline-flex tw:items-center tw:gap-2 tw:rounded-md tw:bg-red-600 tw:px-4 tw:py-2 tw:font-medium tw:text-white! tw:shadow-sm tw:hover:bg-red-700 tw:disabled:opacity-40 tw:disabled:cursor-not-allowed tw:transition-colors"
                    :disabled="! selected.length || running"
                    @click="modalOpen = true"
                >
                    <i class="fa fa-trash"></i>
                    <span x-text="selected.length > 1 ? '{{ __('Delete :count devices') }}'.replace(':count', selected.length) : '{{ __('device.delete_device') }}'"></span>
                </button>
            </div>

            {{-- Progress and results --}}
            <div x-show="results.length || running" style="display:none" class="tw:mt-6">
                <div class="tw:flex tw:justify-between tw:text-sm tw:text-gray-700 tw:dark:text-gray-300 tw:mb-1">
                    <span x-text="running ? '{{ __('Deleting devices…') }}' : '{{ __('Finished') }}'"></span>
                    <span x-text="done + ' / ' + total"></span>
                </div>
                <div class="tw:h-2 tw:w-full tw:rounded tw:bg-gray-200 tw:dark:bg-gray-700 tw:overflow-hidden">
                    <div class="tw:h-2 tw:bg-red-600 tw:transition-all" :style="'width:' + (total ? Math.round(done * 100 / total) : 0) + '%'"></div>
                </div>
                <p class="tw:mt-2 tw:text-sm" x-show="! running" style="display:none">
                    <span class="tw:text-green-700 tw:dark:text-green-400" x-text="okCount + ' {{ __('deleted') }}'"></span><span x-show="failCount">,
                    <span class="tw:text-red-700 tw:dark:text-red-400" x-text="failCount + ' {{ __('failed') }}'"></span></span>
                </p>
                <ul class="tw:mt-2 tw:max-h-64 tw:overflow-y-auto tw:text-sm tw:divide-y tw:divide-gray-100 tw:dark:divide-gray-700">
                    <template x-for="result in results" :key="result.id">
                        <li class="tw:py-1 tw:flex tw:justify-between tw:gap-4">
                            <span class="tw:break-all" x-text="result.name"></span>
                            <span :class="result.ok ? 'tw:text-green-700 tw:dark:text-green-400' : 'tw:text-red-700 tw:dark:text-red-400'">
                                <i class="fa" :class="result.ok ? 'fa-check' : 'fa-times'"></i>
                                <span x-text="result.message"></span>
                            </span>
                        </li>
                    </template>
                </ul>
            </div>

            {{-- Confirmation --}}
            <div
                x-show="modalOpen"
                x-transition:enter="tw:transition tw:ease-out tw:duration-200"
                x-transition:enter-start="tw:opacity-0"
                x-transition:enter-end="tw:opacity-100"
                x-transition:leave="tw:transition tw:ease-in tw:duration-150"
                x-transition:leave-start="tw:opacity-100"
                x-transition:leave-end="tw:opacity-0"
                class="tw:fixed tw:inset-0 tw:z-50 tw:flex tw:items-center tw:justify-center tw:bg-black/50 tw:p-4"
                @keydown.escape.window="modalOpen = false"
                style="display:none"
            >
                <x-panel
                    class="tw:w-fit tw:min-w-[min(28rem,90vw)] tw:max-w-[90vw] tw:rounded-xl tw:bg-white tw:dark:bg-gray-800 tw:shadow-xl"
                    @click.outside="modalOpen = false">
                    <x-slot:heading class="tw:flex tw:items-center tw:bg-red-50 tw:dark:bg-red-900/30!">
                        <i class="fa fa-warning fa-3x tw:text-red-800 tw:pr-2 tw:dark:text-dark-white-100"></i>
                        <span class="tw:text-2xl tw:font-semibold tw:text-red-800 tw:dark:text-dark-white-100!"
                              x-text="'{{ __('Delete :count device(s)') }}'.replace(':count', selected.length)"></span>
                    </x-slot:heading>
                    <p>{{ __('These devices and all their data will be removed:') }}</p>
                    <ul class="tw:mt-2 tw:max-h-60 tw:overflow-y-auto tw:list-disc tw:ml-6 tw:break-all">
                        <template x-for="device in selected" :key="device.id">
                            <li x-text="device.text"></li>
                        </template>
                    </ul>
                    <x-slot:footer class="tw:flex tw:justify-end tw:gap-3 tw:bg-transparent">
                        <button
                            type="button"
                            class="tw:rounded-md tw:bg-white tw:border tw:border-gray-300 tw:dark:border-gray-600 tw:dark:bg-gray-700 tw:px-4 tw:py-2 tw:font-medium tw:text-gray-700 tw:dark:text-gray-300 tw:hover:bg-gray-100 tw:dark:hover:bg-gray-600 tw:transition-colors"
                            @click="modalOpen = false"
                        >
                            {{ __('Cancel') }}
                        </button>
                        <button
                            type="button"
                            class="tw:rounded-md tw:border tw:border-transparent tw:bg-red-600 tw:px-4 tw:py-2 tw:font-medium tw:text-white! tw:hover:bg-red-700 tw:transition-colors"
                            @click="deleteSelected()"
                        >
                            <i class="fa fa-trash"></i>
                            {{ __('Delete') }}
                        </button>
                    </x-slot:footer>
                </x-panel>
            </div>
        </div>
    </x-panel>
</div>
@endsection

@push('scripts')
    <script>
        init_select2('#device', 'device', {}, null, '{{ __('device.please_select') }}', {multiple: true, width: '100%', closeOnSelect: false});

        document.addEventListener('alpine:init', () => {
            Alpine.data('telequillDeviceDelete', () => ({
                modalOpen: false,
                running: false,
                loadingAll: false,
                selected: [],
                results: [],
                total: 0,
                done: 0,
                batchSize: {{ \App\Http\Controllers\DeviceBulkDeleteController::BATCH }},
                bulkUrl: @json(route('delhost.bulk')),
                selectUrl: @json(route('ajax.select.device')),

                get okCount() {
                    return this.results.filter((result) => result.ok).length;
                },

                get failCount() {
                    return this.results.filter((result) => ! result.ok).length;
                },

                init() {
                    $(this.$refs.deviceSelect).on('change', () => this.readSelection());
                },

                readSelection() {
                    this.selected = $(this.$refs.deviceSelect).select2('data')
                        .map((item) => ({id: parseInt(item.id, 10), text: item.text}));
                },

                clearSelection() {
                    $(this.$refs.deviceSelect).val(null).trigger('change');
                },

                async selectAll() {
                    this.loadingAll = true;
                    const $select = $(this.$refs.deviceSelect);
                    const known = new Set(($select.val() || []).map(String));
                    try {
                        for (let page = 1; page < 1000; page++) {
                            const response = await fetch(this.selectUrl + '?page=' + page, {headers: {'Accept': 'application/json'}});
                            if (! response.ok) {
                                throw new Error(response.statusText);
                            }
                            const body = await response.json();
                            (body.results || []).forEach((item) => {
                                const devices = item.children ? item.children : [item];
                                devices.forEach((device) => {
                                    if (! known.has(String(device.id))) {
                                        known.add(String(device.id));
                                        $select.append(new Option(device.text, device.id, true, true));
                                    }
                                });
                            });
                            if (! body.pagination || ! body.pagination.more) {
                                break;
                            }
                        }
                        $select.trigger('change');
                    } catch (error) {
                        toastr.error('{{ __('Could not load the device list') }}: ' + error.message);
                    } finally {
                        this.loadingAll = false;
                    }
                },

                async deleteSelected() {
                    this.modalOpen = false;
                    this.running = true;
                    this.results = [];
                    const devices = this.selected.slice();
                    const names = Object.fromEntries(devices.map((device) => [device.id, device.text]));
                    this.total = devices.length;
                    this.done = 0;

                    for (let start = 0; start < devices.length; start += this.batchSize) {
                        const batch = devices.slice(start, start + this.batchSize);
                        try {
                            const response = await fetch(this.bulkUrl, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                                },
                                body: JSON.stringify({ids: batch.map((device) => device.id)}),
                            });
                            const body = await response.json().catch(() => ({}));
                            if (! response.ok) {
                                throw new Error(body.message || response.statusText);
                            }
                            body.results.forEach((result) => this.results.push({
                                id: result.id,
                                name: result.hostname || names[result.id] || ('#' + result.id),
                                ok: result.ok,
                                message: result.message,
                            }));
                        } catch (error) {
                            batch.forEach((device) => this.results.push({id: device.id, name: device.text, ok: false, message: error.message}));
                        }
                        this.done = Math.min(start + batch.length, devices.length);
                    }

                    const removed = new Set(this.results.filter((result) => result.ok).map((result) => String(result.id)));
                    const $select = $(this.$refs.deviceSelect);
                    $select.find('option').each(function () {
                        if (removed.has(this.value)) {
                            $(this).remove();
                        }
                    });
                    $select.trigger('change');
                    this.running = false;

                    if (this.failCount) {
                        toastr.warning(this.okCount + ' {{ __('deleted') }}, ' + this.failCount + ' {{ __('failed') }}');
                    } else {
                        toastr.success(this.okCount + ' {{ __('deleted') }}');
                    }
                },
            }))
        })
    </script>
@endpush
