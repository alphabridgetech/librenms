{{-- LLDP for 100G V1 switches (playbooks/lldp/switchv1alphabridge/100g). Included from lldpconfig.blade.php. --}}
<style>
    .l1g-page .spinner-border {
        width: 14px;
        height: 14px;
        border: 2px solid #fff;
        border-right-color: transparent;
        border-radius: 50%;
        display: inline-block;
        vertical-align: middle;
        animation: l1g-spin 0.75s linear infinite;
    }

    @keyframes l1g-spin {
        100% { transform: rotate(360deg); }
    }

    .l1g-page {
        margin-top: 20px;
        background: #fff;
        padding: 0 14px 14px;
    }

    .l1g-tabs {
        border-bottom: 1px solid #e4e7ed;
        margin-bottom: 14px;
        padding: 0;
        list-style: none;
        display: flex;
        flex-wrap: wrap;
    }

    .l1g-tabs li a {
        display: block;
        padding: 12px 18px 10px;
        color: #303133;
        font-size: 14px;
        border-bottom: 2px solid transparent;
        margin-bottom: -1px;
        text-decoration: none;
        cursor: pointer;
    }

    .l1g-tabs li:first-child a {
        padding-left: 0;
    }

    .l1g-tabs li.active a,
    .l1g-tabs li a:hover {
        color: #409eff;
    }

    .l1g-tabs li.active a {
        border-bottom-color: #409eff;
    }

    .l1g-pane {
        display: none;
    }

    .l1g-pane.active {
        display: block;
    }

    .l1g-card {
        border: 1px solid #ebeef5;
        border-radius: 4px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
        padding: 14px 14px 16px;
        margin-bottom: 14px;
        background: #fff;
    }

    .l1g-card-title {
        font-weight: 600;
        font-size: 14px;
        border-left: 3px solid #409eff;
        padding-left: 7px;
        margin-bottom: 16px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .l1g-card-title .l1g-status {
        font-weight: normal;
        font-size: 12px;
        color: #909399;
    }

    .l1g-card-title .l1g-refresh {
        margin-left: auto;
    }

    .l1g-form-row {
        display: flex;
        align-items: center;
        margin-bottom: 16px;
        flex-wrap: wrap;
    }

    .l1g-form-row > label {
        width: 135px;
        font-weight: normal;
        color: #606266;
        margin: 0;
    }

    .l1g-form-row .form-control {
        width: 180px;
    }

    .l1g-form-row .l1g-hint {
        margin-left: 10px;
        color: #909399;
        font-size: 12px;
    }

    .l1g-btn {
        background: #409eff;
        border-color: #409eff;
        color: #fff;
        font-size: 12px;
    }

    .l1g-btn:hover,
    .l1g-btn:focus {
        background: #66b1ff;
        border-color: #66b1ff;
        color: #fff;
    }

    .l1g-btn[disabled] {
        background: #a0cfff;
        border-color: #a0cfff;
    }

    .l1g-submit {
        margin-left: 135px;
    }

    .l1g-page .table-responsive {
        margin-top: 10px;
        border: none;
    }

    .l1g-allow {
        color: #67c23a;
    }

    .l1g-disallow {
        color: #f56c6c;
    }

    .l1g-link {
        color: #409eff;
        cursor: pointer;
        white-space: nowrap;
    }
</style>

@include('device.tabs.datatablepath.offline-datatable')

<div class="container-fluid l1g-page">

    <ul class="l1g-tabs">
        <li class="active"><a data-pane="base">LLDP Base Config</a></li>
        <li><a data-pane="ports">LLDP Port Config</a></li>
        <li><a data-pane="neighbours">LLDP Neighbour Info</a></li>
        <li><a data-pane="statistics">LLDP Statistics</a></li>
    </ul>

    {{-- ============ LLDP Base Config ============ --}}
    <div class="l1g-pane active" id="l1g_pane_base">
        <div class="l1g-card">
            <div class="l1g-card-title">
                LLDP Base Config <span class="l1g-status" data-section="base"></span>
                <button type="button" class="btn btn-xs l1g-btn l1g-refresh" title="Refresh" onclick="l1gLoad('base', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <form onsubmit="return false;">
                <div class="l1g-form-row">
                    <label for="l1g_enable_lldp">Enable LLDP</label>
                    <select id="l1g_enable_lldp" class="form-control">
                        <option value="Enable">Enable</option>
                        <option value="Disable">Disable</option>
                    </select>
                </div>
                <div class="l1g-form-row">
                    <label for="l1g_holdtime">HoldTime</label>
                    <input type="number" id="l1g_holdtime" class="form-control" min="0" max="65535">
                    <span class="l1g-hint">0-65535 s</span>
                </div>
                <div class="l1g-form-row">
                    <label for="l1g_reinit">Reinit</label>
                    <input type="number" id="l1g_reinit" class="form-control" min="1" max="10">
                    <span class="l1g-hint">1-10 s</span>
                </div>
                <div class="l1g-form-row">
                    <label for="l1g_send_period">Send Period</label>
                    <input type="number" id="l1g_send_period" class="form-control" min="5" max="65534">
                    <span class="l1g-hint">5-65534 s</span>
                </div>
                <button type="button" id="l1g_base_save" class="btn l1g-btn l1g-submit">
                    <span class="spinner-border" style="display:none;"></span> Submit
                </button>
            </form>
            <div class="text-danger l1g-error" data-section="base" style="display:none; margin-top:10px;"></div>
        </div>
    </div>

    {{-- ============ LLDP Port Config ============ --}}
    <div class="l1g-pane" id="l1g_pane_ports">
        <div class="l1g-card">
            <div class="l1g-card-title">
                LLDP Port Config <span class="l1g-status" data-section="ports"></span>
                <button type="button" class="btn btn-xs l1g-btn l1g-refresh" title="Refresh" onclick="l1gLoad('ports', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <div class="text-danger l1g-error" data-section="ports" style="display:none;"></div>
            <div class="table-responsive">
                <table id="l1gPortTable" class="table table-hover table-condensed" style="width:100%;">
                    <thead>
                        <tr>
                            <th>Interface</th>
                            <th>Rx LLDP Package</th>
                            <th>Tx LLDP Package</th>
                            <th>Operation</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    {{-- ============ LLDP Neighbour Info ============ --}}
    <div class="l1g-pane" id="l1g_pane_neighbours">
        <div class="l1g-card">
            <div class="l1g-card-title">
                LLDP Neighbour Info <span class="l1g-status" data-section="neighbours"></span>
                <button type="button" class="btn btn-xs l1g-btn l1g-refresh" title="Refresh" onclick="l1gLoad('neighbours', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <div class="text-danger l1g-error" data-section="neighbours" style="display:none;"></div>
            <div class="table-responsive">
                <table id="l1gNeighbourTable" class="table table-hover table-condensed" style="width:100%;">
                    <thead>
                        <tr>
                            <th>Device Name</th>
                            <th>Local Interface</th>
                            <th>Hold Time</th>
                            <th>Peer Port</th>
                            <th>Capability</th>
                            <th>Neighbour Mng Address</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    {{-- ============ LLDP Statistics ============ --}}
    <div class="l1g-pane" id="l1g_pane_statistics">
        <div class="l1g-card">
            <div class="l1g-card-title">
                LLDP Statistics <span class="l1g-status" data-section="statistics"></span>
                <button type="button" class="btn btn-xs l1g-btn l1g-refresh" title="Refresh" onclick="l1gLoad('statistics', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <div class="text-danger l1g-error" data-section="statistics" style="display:none;"></div>
            <div class="table-responsive">
                <table id="l1gStatsTable" class="table table-hover table-condensed" style="width:100%;">
                    <thead>
                        <tr>
                            <th>Port</th>
                            <th>Frames Out</th>
                            <th>Ages Out</th>
                            <th>Frames Discarded</th>
                            <th>Frames Received In Error</th>
                            <th>Frames Received In</th>
                            <th>Frames TLVs Discarded</th>
                            <th>Frames TLVs Unrecognized</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- LLDP port edit modal -->
<div id="l1gPortModal" class="modal fade" tabindex="-1" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">Edit LLDP Port Config</h4>
            </div>
            <div class="modal-body">
                <form class="form-horizontal" onsubmit="return false;">
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Interface</label>
                        <div class="col-sm-5"><input type="text" id="l1g_port_interface" class="form-control" readonly></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Rx LLDP Package*</label>
                        <div class="col-sm-5">
                            <select id="l1g_port_rx" class="form-control">
                                <option value="Allow">Allow</option>
                                <option value="Disallow">Disallow</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Tx LLDP Package*</label>
                        <div class="col-sm-5">
                            <select id="l1g_port_tx" class="form-control">
                                <option value="Allow">Allow</option>
                                <option value="Disallow">Disallow</option>
                            </select>
                        </div>
                    </div>
                    <div id="l1g_port_error" class="text-danger" style="display:none;"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-default" data-dismiss="modal">Close</button>
                <button id="l1g_port_save" class="btn l1g-btn l1g-submit"><span class="spinner-border" style="display:none;"></span> Submit</button>
            </div>
        </div>
    </div>
</div>

<script>
    const L1G_DEVICE_IP = @json($device->hostname);
    const L1G_API = "/api/v0/lldp/100g/";
    const L1G_HEADERS = { "Authorization": "Bearer " + @json($data['api_token']), "Accept": "application/json" };

    var l1gLoaded = {};

    function l1gEsc(value) {
        return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    }

    function l1gErrorMessage(xhr, fallback) {
        const errors = xhr.responseJSON?.errors;
        if (errors) {
            const first = Object.values(errors)[0];
            if (first && first.length) return first[0];
        }
        return xhr.responseJSON?.message || fallback;
    }

    function l1gError(section, message) {
        const box = document.querySelector(`.l1g-error[data-section="${section}"]`);
        box.textContent = message || '';
        box.style.display = message ? 'block' : 'none';
    }

    function l1gStatus(section, html) {
        document.querySelector(`.l1g-status[data-section="${section}"]`).innerHTML = html || '';
    }

    function l1gTime(ts) {
        return ts ? new Date(ts * 1000).toLocaleTimeString() : '';
    }

    /* ---------------- inner tabs ---------------- */

    function l1gOpenPane(pane) {
        $('.l1g-tabs li').removeClass('active');
        $(`.l1g-tabs a[data-pane="${pane}"]`).parent().addClass('active');
        $('.l1g-pane').removeClass('active');
        $('#l1g_pane_' + pane).addClass('active');
        if (!l1gLoaded[pane]) l1gLoad(pane);
    }

    $('.l1g-tabs a').on('click', function () {
        l1gOpenPane(this.dataset.pane);
    });

    /* ---------------- tables ---------------- */

    const l1gPkg = d => `<span class="${/^allow$/i.test(d) ? 'l1g-allow' : 'l1g-disallow'}">${l1gEsc(d) || '-'}</span>`;
    const l1gNum = d => l1gEsc(d);

    var l1gTables = {
        ports: $('#l1gPortTable').DataTable({
            data: [],
            columns: [
                { data: "interface", render: d => l1gEsc(d) },
                { data: "rx", render: l1gPkg },
                { data: "tx", render: l1gPkg },
                {
                    data: null,
                    orderable: false,
                    render: (r, t, full, meta) => `<a class="l1g-link l1g-port-edit" data-row="${meta.row}"><i class="fa fa-pencil-square-o"></i> Edit</a>`
                }
            ],
            order: [[0, "asc"]],
            lengthMenu: [10, 25, 50, 100],
            language: { emptyTable: "No LLDP ports" }
        }),
        neighbours: $('#l1gNeighbourTable').DataTable({
            data: [],
            columns: [
                { data: "device_name", render: d => l1gEsc(d) || '-' },
                { data: "local_interface", render: d => l1gEsc(d) || '-' },
                { data: "hold_time", render: l1gNum },
                { data: "peer_port", render: d => l1gEsc(d) || '-' },
                { data: "capability", render: d => l1gEsc(d) || '-' },
                { data: "mng_address", render: d => l1gEsc(d) || '-' }
            ],
            order: [[1, "asc"]],
            lengthMenu: [10, 25, 50, 100],
            language: { emptyTable: "No LLDP neighbours" }
        }),
        statistics: $('#l1gStatsTable').DataTable({
            data: [],
            columns: [
                { data: "port", render: d => l1gEsc(d) },
                { data: "frames_out", render: l1gNum },
                { data: "ages_out", render: l1gNum },
                { data: "frames_discarded", render: l1gNum },
                { data: "frames_in_error", render: l1gNum },
                { data: "frames_in", render: l1gNum },
                { data: "tlvs_discarded", render: l1gNum },
                { data: "tlvs_unrecognized", render: l1gNum }
            ],
            order: [[0, "asc"]],
            lengthMenu: [10, 25, 50, 100],
            language: { emptyTable: "No LLDP statistics" }
        })
    };

    function l1gRender(section, data) {
        if (section === 'base') {
            data = data || {};
            document.getElementById('l1g_enable_lldp').value = data.enable_lldp || 'Disable';
            document.getElementById('l1g_holdtime').value = data.holdtime ?? '';
            document.getElementById('l1g_reinit').value = data.reinit ?? '';
            document.getElementById('l1g_send_period').value = data.send_period ?? '';
            return;
        }
        l1gTables[section].options.data = data || [];
        l1gTables[section].ajax.reload(null, false);
    }

    // Saved result first (instant), then a live read from the switch.
    function l1gLoad(section, liveOnly) {
        l1gLoaded[section] = true;
        const live = () => {
            l1gStatus(section, '<i class="fa fa-spinner fa-spin"></i> reading from device...');
            return $.ajax({ url: L1G_API + "show/" + section + "/" + L1G_DEVICE_IP, headers: L1G_HEADERS })
                .done(res => { l1gError(section, ''); l1gRender(section, res.data); l1gStatus(section, 'live at ' + l1gTime(res.updated_at)); })
                .fail(xhr => { l1gStatus(section, ''); l1gError(section, l1gErrorMessage(xhr, 'Failed to read from the device')); });
        };
        if (liveOnly) return live();

        return $.ajax({ url: L1G_API + "show/" + section + "/" + L1G_DEVICE_IP + "?cached=1", headers: L1G_HEADERS })
            .then(res => { l1gRender(section, res.data); l1gStatus(section, 'saved ' + l1gTime(res.updated_at)); return live(); }, () => live());
    }

    /* ---------------- base config ---------------- */

    $('#l1g_base_save').on('click', function () {
        const btn = this;
        const num = id => document.getElementById(id).value.trim();
        const payload = {
            enable_lldp: document.getElementById('l1g_enable_lldp').value,
            holdtime: num('l1g_holdtime'),
            reinit: num('l1g_reinit'),
            send_period: num('l1g_send_period')
        };
        const checks = [['holdtime', 'HoldTime', 0, 65535], ['reinit', 'Reinit', 1, 10], ['send_period', 'Send Period', 5, 65534]];
        for (const [key, label, min, max] of checks) {
            const v = payload[key];
            if (!/^\d+$/.test(v) || Number(v) < min || Number(v) > max) {
                l1gError('base', `${label} must be a whole number from ${min} to ${max}.`);
                return;
            }
        }
        if (payload.enable_lldp === 'Disable' && !confirm('Disable LLDP on this switch?')) return;

        l1gError('base', '');
        $(btn).prop('disabled', true).find('.spinner-border').show();

        $.ajax({
            url: L1G_API + "base/set/" + L1G_DEVICE_IP,
            method: "POST",
            headers: L1G_HEADERS,
            contentType: "application/json",
            data: JSON.stringify(payload),
            success: function (res) {
                $(btn).prop('disabled', false).find('.spinner-border').hide();
                if (res.data) {
                    l1gRender('base', res.data);
                    l1gStatus('base', 'live at ' + new Date().toLocaleTimeString());
                }
                alert(res.message || 'Saved');
            },
            error: function (xhr) {
                $(btn).prop('disabled', false).find('.spinner-border').hide();
                l1gError('base', l1gErrorMessage(xhr, 'Request failed'));
            }
        });
    });

    /* ---------------- port config edit ---------------- */

    function l1gPortError(message) {
        const box = document.getElementById('l1g_port_error');
        box.textContent = message || '';
        box.style.display = message ? 'block' : 'none';
    }

    const l1gAllow = v => /^(allow|enable)/i.test(v || '') ? 'Allow' : 'Disallow';

    // Bootgrid stops row clicks at <tbody>, so delegate from there, not the <table>.
    $('#l1gPortTable tbody').on('click', '.l1g-port-edit', function () {
        const row = l1gTables.ports.row($(this).data('row')).data();
        if (!row) return;
        document.getElementById('l1g_port_interface').value = row.interface;
        document.getElementById('l1g_port_rx').value = l1gAllow(row.rx);
        document.getElementById('l1g_port_tx').value = l1gAllow(row.tx);
        l1gPortError('');
        $('#l1gPortModal').modal('show');
    });

    $('#l1g_port_save').on('click', function () {
        const btn = this;
        const payload = {
            interface: document.getElementById('l1g_port_interface').value,
            rx: document.getElementById('l1g_port_rx').value,
            tx: document.getElementById('l1g_port_tx').value
        };
        l1gPortError('');
        $(btn).prop('disabled', true).find('.spinner-border').show();

        $.ajax({
            url: L1G_API + "ports/set/" + L1G_DEVICE_IP,
            method: "POST",
            headers: L1G_HEADERS,
            contentType: "application/json",
            data: JSON.stringify(payload),
            success: function (res) {
                $(btn).prop('disabled', false).find('.spinner-border').hide();
                $('#l1gPortModal').modal('hide');
                if (res.data) {
                    l1gRender('ports', res.data);
                    l1gStatus('ports', 'live at ' + new Date().toLocaleTimeString());
                }
                alert(res.message || 'Saved');
            },
            error: function (xhr) {
                $(btn).prop('disabled', false).find('.spinner-border').hide();
                l1gPortError(l1gErrorMessage(xhr, 'Request failed'));
            }
        });
    });

    l1gOpenPane('base');
</script>
