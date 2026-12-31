<script>
    $(function () {
        var button = $('<div class="btn-group mr-2"><button type="button" class="btn btn-default" id="telequill-poll-all" title="{{ __('Poll every enabled device now, in the background') }}">'
            + '<i class="fa fa-fw fa-refresh"></i> {{ __('Poll all now') }}</button></div>');

        button.find('button').on('click', function () {
            var btn = $(this);
            btn.prop('disabled', true).find('i').addClass('fa-spin');
            $.ajax({
                url: @js($url),
                method: 'POST',
                headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')},
                dataType: 'json'
            }).done(function (data) {
                toastr[data.status === 'success' ? 'success' : 'warning'](data.message);
                // the list shows the new poll results after the polls finish
                setTimeout(function () { $('#devices').bootgrid('reload'); }, 60000);
            }).fail(function (xhr) {
                toastr.error((xhr.responseJSON && xhr.responseJSON.message) || @js(__('Could not start polling.')));
            }).always(function () {
                setTimeout(function () { btn.prop('disabled', false).find('i').removeClass('fa-spin'); }, 5000);
            });
        });

        // next to the Export button, once bootgrid has drawn its header
        var place = function () {
            var actions = $('#devices-header .actions');
            if (!actions.length) {
                return false;
            }
            actions.prepend(button);
            return true;
        };
        if (!place()) {
            $('#devices').one('initialized.rs.jquery.bootgrid loaded.rs.jquery.bootgrid', place);
        }
    });
</script>
