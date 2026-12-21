{{--
    SSH login fields for LibreNMS' Add Device page (device/add), pushed onto its 'scripts' stack by
    TelequillViewServiceProvider. The page posts its own Alpine data, so an axios interceptor adds
    ssh_user and ssh_pass to that request; App\Http\Controllers\Telequill\Device\AddDeviceController saves them.
--}}
<template id="telequill-add-device-ssh">
    <div class="tw:bg-gray-50 tw:dark:bg-dark-gray-300 tw:border tw:border-gray-200 tw:dark:border-dark-gray-400 tw:rounded-xl tw:p-6 tw:mt-6">
        <div class="tw:text-lg tw:font-semibold tw:mb-1 tw:text-gray-800 tw:dark:text-dark-white-100 tw:flex tw:items-center tw:gap-2">
            <i class="fa-solid fa-terminal tw:text-[#337ab7]"></i>
            {{ __('SSH Login') }} <span class="text-muted tw:text-sm tw:font-normal">({{ __('optional') }})</span>
        </div>
        <p class="text-muted tw:mb-4">{{ __('Used by the Configuration tab to log in to the switch. Leave it empty to use the default SSH login (Settings > Default SNMP); you can change it later in the device settings.') }}</p>
        <div class="tw:border tw:border-gray-200 tw:dark:border-dark-gray-400 tw:p-5 tw:rounded-lg tw:bg-white tw:dark:bg-dark-gray-500">
            <div class="tw:grid tw:grid-cols-1 tw:md:grid-cols-2 tw:gap-4 tw:max-w-2xl">
                <div class="form-group tw:mb-0" data-ssh-field="ssh_user">
                    <label for="telequill_ssh_user" class="control-label">{{ __('SSH User') }}</label>
                    <input type="text" id="telequill_ssh_user" class="form-control" autocomplete="off">
                    <span class="help-block" style="display: none;"></span>
                </div>
                <div class="form-group tw:mb-0" data-ssh-field="ssh_pass">
                    <label for="telequill_ssh_pass" class="control-label">{{ __('SSH Password') }}</label>
                    <input type="password" id="telequill_ssh_pass" class="form-control" autocomplete="new-password">
                    <span class="help-block" style="display: none;"></span>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
    (function () {
        const storeUrl = @js(route('device.add.store'));

        function showErrors(errors) {
            $('[data-ssh-field]').each(function () {
                const message = errors?.[$(this).data('ssh-field')]?.[0] || '';
                $(this).toggleClass('has-error', message !== '').find('.help-block').text(message).toggle(message !== '');
            });
        }

        // after DOMContentLoaded: by then app.js (a deferred module) has set window.axios
        $(function () {
            const submitRow = $('form[action="' + storeUrl + '"] button[type="submit"]').first().parent();
            submitRow.before(document.getElementById('telequill-add-device-ssh').content.cloneNode(true));

            window.axios.interceptors.request.use(function (request) {
                if (request.url === storeUrl && request.method === 'post' && request.data && typeof request.data === 'object') {
                    request.data = {...request.data, ssh_user: $('#telequill_ssh_user').val() || '', ssh_pass: $('#telequill_ssh_pass').val() || ''};
                    showErrors({});
                }

                return request;
            });

            window.axios.interceptors.response.use(null, function (error) {
                if (error.config?.url === storeUrl) {
                    showErrors(error.response?.data?.errors);
                }

                return Promise.reject(error);
            });
        });
    })();
</script>
