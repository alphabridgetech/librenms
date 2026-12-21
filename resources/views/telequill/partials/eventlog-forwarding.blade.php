{{--
    Syslog and SNMP trap forwarding buttons for LibreNMS' Event Log page (logs/eventlog).
    TelequillServiceProvider pushes this onto the page's 'scripts' stack, so LibreNMS' view stays untouched.
--}}
<div id="telequill-forwarding-buttons" class="tw:flex tw:flex-wrap tw:gap-2" style="display: none;">
    <button type="button" class="btn btn-default btn-sm" data-toggle="modal" data-target="#forwardSyslogModal">
        <i class="fa fa-share fa-fw"></i> {{ __('Syslog Forwarding') }}
    </button>
    <button type="button" class="btn btn-default btn-sm" data-toggle="modal" data-target="#forwardSnmpTrapModal">
        <i class="fa fa-bullhorn fa-fw"></i> {{ __('SNMP Trap Forwarding') }}
    </button>
</div>

@foreach ($forwarders as $forwarder)
<div class="modal fade" id="{{ $forwarder['id'] }}Modal" tabindex="-1" role="dialog" aria-labelledby="{{ $forwarder['id'] }}ModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="{{ $forwarder['id'] }}ModalLabel">{{ $forwarder['title'] }}</h4>
            </div>
            <form class="telequill-forward-form" data-save-url="{{ $forwarder['save_url'] }}" data-test-url="{{ $forwarder['test_url'] }}">
                @csrf
                <div class="modal-body">
                    <div class="alert telequill-forward-alert" style="display: none;"></div>
                    <p class="text-muted">{{ $forwarder['help'] }}</p>
                    <div class="form-group">
                        <label for="{{ $forwarder['field'] }}_ip">{{ $forwarder['host_label'] }}</label>
                        <input type="text" class="form-control" id="{{ $forwarder['field'] }}_ip" name="{{ $forwarder['field'] }}_ip" value="{{ $forwarder['host'] }}" placeholder="{{ __('e.g. 192.168.1.100, 192.168.1.101') }}" required>
                    </div>
                    <div class="form-group">
                        <label for="{{ $forwarder['field'] }}_port">{{ __('Port') }}</label>
                        <input type="number" class="form-control" id="{{ $forwarder['field'] }}_port" name="{{ $forwarder['field'] }}_port" value="{{ $forwarder['port'] }}" min="1" max="65535" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">{{ __('Close') }}</button>
                    <button type="button" class="btn btn-warning telequill-forward-test">{{ __('Test Connection') }}</button>
                    <button type="submit" class="btn btn-primary telequill-forward-save">{{ __('Save Configuration') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endforeach

<script>
    $(function () {
        $('#telequill-forwarding-buttons')
            .appendTo($('#eventlog').closest('.panel').find('.panel-heading').first())
            .css({'float': 'right', 'display': 'flex'});

        function send(form, url, button, busyText) {
            const alertBox = form.find('.telequill-forward-alert');
            const label = button.text();
            button.prop('disabled', true).text(busyText);
            alertBox.hide().removeClass('alert-success alert-danger');

            return $.ajax({url: url, method: 'POST', data: form.serialize()})
                .done(function (response) {
                    alertBox.addClass(response.success ? 'alert-success' : 'alert-danger').text(response.message).show();
                })
                .fail(function (xhr) {
                    alertBox.addClass('alert-danger').text(xhr.responseJSON?.message || @js(__('Something went wrong, please try again.'))).show();
                })
                .always(function () {
                    button.prop('disabled', false).text(label);
                });
        }

        $('.telequill-forward-form').on('submit', function (event) {
            event.preventDefault();
            const form = $(this);
            send(form, form.data('save-url'), form.find('.telequill-forward-save'), @js(__('Saving...'))).done(function (response) {
                if (response.success) {
                    setTimeout(() => form.closest('.modal').modal('hide'), 3000);
                }
            });
        });

        $('.telequill-forward-test').on('click', function () {
            const form = $(this).closest('form');
            if (form[0].reportValidity()) {
                send(form, form.data('test-url'), $(this), @js(__('Testing...')));
            }
        });
    });
</script>
