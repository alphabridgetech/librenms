<style>
    .spinner-border {
        width: 14px;
        height: 14px;
        border: 2px solid #fff;
        border-right-color: transparent;
        border-radius: 50%;
        display: inline-block;
        vertical-align: middle;
        animation: spin 0.75s linear infinite;
    }

    @keyframes spin {
        100% { transform: rotate(360deg); }
    }

    .d1g-page {
        margin-top: 20px;
        background: #fff;
        padding: 0 14px 14px;
    }

    /* Inner tabs: blue text + underline on the active one */
    .d1g-tabs {
        border-bottom: 1px solid #e4e7ed;
        margin-bottom: 14px;
        padding: 0;
        list-style: none;
        display: flex;
        flex-wrap: wrap;
    }

    .d1g-tabs li a {
        display: block;
        padding: 12px 18px 10px;
        color: #303133;
        font-size: 14px;
        border-bottom: 2px solid transparent;
        margin-bottom: -1px;
        text-decoration: none;
        cursor: pointer;
    }

    .d1g-tabs li:first-child a {
        padding-left: 0;
    }

    .d1g-tabs li.active a,
    .d1g-tabs li a:hover {
        color: #409eff;
    }

    .d1g-tabs li.active a {
        border-bottom-color: #409eff;
    }

    .d1g-pane {
        display: none;
    }

    .d1g-pane.active {
        display: block;
    }

    /* Cards with the blue bar title */
    .d1g-card {
        border: 1px solid #ebeef5;
        border-radius: 4px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
        padding: 14px 14px 16px;
        margin-bottom: 14px;
        background: #fff;
    }

    .d1g-card-title {
        font-weight: 600;
        font-size: 14px;
        border-left: 3px solid #409eff;
        padding-left: 7px;
        margin-bottom: 16px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .d1g-card-title .d1g-status {
        font-weight: normal;
        font-size: 12px;
        color: #909399;
    }

    .d1g-form-row {
        display: flex;
        align-items: center;
        margin-bottom: 16px;
        flex-wrap: wrap;
    }

    .d1g-form-row > label {
        width: 135px;
        font-weight: normal;
        color: #606266;
        margin: 0;
    }

    .d1g-form-row .form-control {
        width: 180px;
    }

    .d1g-btn {
        background: #409eff;
        border-color: #409eff;
        color: #fff;
        font-size: 12px;
    }

    .d1g-btn:hover,
    .d1g-btn:focus {
        background: #66b1ff;
        border-color: #66b1ff;
        color: #fff;
    }

    .d1g-btn[disabled] {
        background: #a0cfff;
        border-color: #a0cfff;
    }

    .d1g-submit {
        margin-left: 135px;
    }

    .d1g-toolbar {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .d1g-toolbar .btn-group .d1g-btn + .d1g-btn {
        border-left-color: rgba(255, 255, 255, 0.5);
    }

    .d1g-toolbar .d1g-refresh {
        margin-left: auto;
    }

    .d1g-toolbar label {
        font-weight: normal;
        margin: 0;
        color: #606266;
        cursor: pointer;
    }

    .d1g-page .table-responsive {
        margin-top: 10px;
        border: none;
    }

    .d1g-page table td {
        vertical-align: middle !important;
    }

    .d1g-edit-link {
        color: #409eff;
        cursor: pointer;
        white-space: nowrap;
    }

    .d1g-seg-row {
        margin-bottom: 6px;
    }
</style>

@include('device.tabs.datatablepath.offline-datatable')

<div class="container-fluid d1g-page">

    <ul class="d1g-tabs">
        <li class="active"><a data-pane="function">DHCP Function Config</a></li>
        <li><a data-pane="bind">IP-MAC Address Bind</a></li>
        <li><a data-pane="stats">DHCP Statistical Information</a></li>
    </ul>

    {{-- ============ Tab 1: DHCP Function Config ============ --}}
    <div class="d1g-pane active" id="d1g_pane_function">

        <div class="d1g-card">
            <div class="d1g-card-title">DHCP Function Config <span class="d1g-status" data-section="function"></span></div>
            <form onsubmit="return false;">
                <div class="d1g-form-row">
                    <label for="d1g_function">DHCP Function</label>
                    <select id="d1g_function" class="form-control">
                        <option value="Disable">Disable</option>
                        <option value="SERVER">SERVER</option>
                        <option value="RELAY">RELAY</option>
                    </select>
                </div>
                <div class="d1g-form-row" id="d1g_server_ip_wrap" style="display:none;">
                    <label for="d1g_server_ip">DHCP Server IP</label>
                    <input type="text" id="d1g_server_ip" class="form-control" placeholder="11.1.1.1">
                </div>
                <button type="button" id="d1g_function_save" class="btn d1g-btn d1g-submit">
                    <span class="spinner-border" style="display:none;"></span> Submit
                </button>
            </form>
            <div class="text-danger d1g-error" data-section="function" style="display:none; margin-top:10px;"></div>
        </div>

        <div class="d1g-card">
            <div class="d1g-card-title">DHCP Pool Config <span class="d1g-status" data-section="pools"></span></div>
            <div class="d1g-toolbar">
                <div class="btn-group">
                    <button type="button" class="btn d1g-btn" id="btnAddPool"><i class="fa fa-plus"></i> New</button>
                    <button type="button" class="btn d1g-btn" id="btnDeletePools" disabled>
                        <span class="spinner-border" style="display:none;"></span> <i class="fa fa-times"></i> Delete
                    </button>
                </div>
                <label><input type="checkbox" class="d1g-all" data-table="pools"> Select all</label>
                <button type="button" class="btn d1g-btn d1g-refresh" title="Refresh" onclick="d1gLoad('pools', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <div class="text-danger d1g-error" data-section="pools" style="display:none; margin-top:10px;"></div>
            <div class="table-responsive">
                <table id="d1gPoolTable" class="table table-hover table-condensed" style="width:100%;">
                    <thead>
                        <tr>
                            <th width="40"></th>
                            <th>Pool Name</th>
                            <th>Network</th>
                            <th>Net mask</th>
                            <th>Address Segment</th>
                            <th>Gateway</th>
                            <th>Lease time</th>
                            <th>DNS</th>
                            <th width="90">Operation</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    {{-- ============ Tab 2: IP-MAC Address Bind ============ --}}
    <div class="d1g-pane" id="d1g_pane_bind">
        <div class="d1g-card">
            <div class="d1g-card-title">IP-MAC Address Bind <span class="d1g-status" data-section="bindings"></span></div>
            <div class="d1g-toolbar">
                <div class="btn-group">
                    <button type="button" class="btn d1g-btn" id="btnAddBind"><i class="fa fa-plus"></i> New</button>
                    <button type="button" class="btn d1g-btn" id="btnDeleteBinds" disabled>
                        <span class="spinner-border" style="display:none;"></span> <i class="fa fa-times"></i> Delete
                    </button>
                </div>
                <label><input type="checkbox" class="d1g-all" data-table="bindings"> Select all</label>
                <button type="button" class="btn d1g-btn d1g-refresh" title="Refresh" onclick="d1gLoad('bindings', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <div class="text-danger d1g-error" data-section="bindings" style="display:none; margin-top:10px;"></div>
            <div class="table-responsive">
                <table id="d1gBindTable" class="table table-hover table-condensed" style="width:100%;">
                    <thead>
                        <tr>
                            <th width="40"></th>
                            <th>Name</th>
                            <th>IP Address</th>
                            <th>MAC Address</th>
                            <th width="90">Operation</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    {{-- ============ Tab 3: DHCP Statistical Information ============ --}}
    <div class="d1g-pane" id="d1g_pane_stats">
        <div class="d1g-card">
            <div class="d1g-card-title">DHCP Statistical Information <span class="d1g-status" data-section="leases"></span></div>
            <div class="d1g-toolbar">
                <button type="button" class="btn d1g-btn d1g-refresh" title="Refresh" onclick="d1gLoad('leases', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <div class="text-danger d1g-error" data-section="leases" style="display:none; margin-top:10px;"></div>
            <div class="table-responsive">
                <table id="d1gLeaseTable" class="table table-hover table-condensed" style="width:100%;">
                    <thead>
                        <tr>
                            <th>IP Address</th>
                            <th>MAC Address</th>
                            <th>User Hostname</th>
                            <th>Leases Starting Time</th>
                            <th>Leases End Time</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Pool Modal -->
<div id="d1gPoolModal" class="modal fade" tabindex="-1" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title" id="d1g_pool_title">New DHCP Pool</h4>
            </div>
            <div class="modal-body">
                <form class="form-horizontal" onsubmit="return false;">
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Pool Name*</label>
                        <div class="col-sm-7"><input type="text" id="d1g_pool_name" class="form-control" maxlength="32" placeholder="letters, digits, _ . -"></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Network*</label>
                        <div class="col-sm-4"><input type="text" id="d1g_network" class="form-control" placeholder="192.168.2.0"></div>
                        <div class="col-sm-4" style="padding-left:0;"><select id="d1g_net_mask" class="form-control"></select></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Address Segment*</label>
                        <div class="col-sm-8">
                            <div id="d1g_segments"></div>
                            <button type="button" class="btn btn-xs btn-default" id="d1g_add_segment"><i class="fa fa-plus"></i> Add segment</button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Gateway</label>
                        <div class="col-sm-4"><input type="text" id="d1g_master_gateway" class="form-control" placeholder="master"></div>
                        <div class="col-sm-4" style="padding-left:0;"><input type="text" id="d1g_backup_gateway" class="form-control" placeholder="backup"></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">DNS</label>
                        <div class="col-sm-4"><input type="text" id="d1g_master_dns_server" class="form-control" placeholder="master"></div>
                        <div class="col-sm-4" style="padding-left:0;"><input type="text" id="d1g_backup_dns_server" class="form-control" placeholder="backup"></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Lease time*</label>
                        <div class="col-sm-4">
                            <select id="d1g_lease_type" class="form-control">
                                <option value="Custom">Custom</option>
                                <option value="Forever">Forever</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group" id="d1g_lease_custom">
                        <div class="col-sm-offset-4 col-sm-8">
                            <div class="form-inline">
                                <input type="number" id="d1g_lease_days" class="form-control" min="0" max="365" style="width:75px;"> Day
                                <input type="number" id="d1g_lease_hours" class="form-control" min="0" max="23" style="width:70px; margin-left:6px;"> Hour
                                <input type="number" id="d1g_lease_minutes" class="form-control" min="0" max="59" style="width:70px; margin-left:6px;"> Minute
                            </div>
                        </div>
                    </div>
                    <div id="d1g_pool_error" class="text-danger" style="display:none;"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-default" data-dismiss="modal">Close</button>
                <button id="d1g_pool_save" class="btn d1g-btn"><span class="spinner-border" style="display:none;"></span> Submit</button>
            </div>
        </div>
    </div>
</div>

<!-- Binding Modal -->
<div id="d1gBindModal" class="modal fade" tabindex="-1" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title" id="d1g_bind_title">New IP-MAC Binding</h4>
            </div>
            <div class="modal-body">
                <form class="form-horizontal" onsubmit="return false;">
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Name (pool)*</label>
                        <div class="col-sm-7"><select id="d1g_bind_pool" class="form-control"></select></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">IP Address*</label>
                        <div class="col-sm-7"><input type="text" id="d1g_bind_ip" class="form-control" placeholder="192.168.2.10"></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">MAC Address*</label>
                        <div class="col-sm-7"><input type="text" id="d1g_bind_mac" class="form-control" placeholder="60:dd:8e:1c:3d:d3"></div>
                    </div>
                    <div id="d1g_bind_error" class="text-danger" style="display:none;"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-default" data-dismiss="modal">Close</button>
                <button id="d1g_bind_save" class="btn d1g-btn"><span class="spinner-border" style="display:none;"></span> Submit</button>
            </div>
        </div>
    </div>
</div>

<script>
    const D1G_DEVICE_IP = @json($device->hostname);
    const D1G_API = "/api/v0/l3/dhcp100g/";
    const D1G_HEADERS = { "Authorization": "Bearer " + @json($data['api_token']), "Accept": "application/json" };

    var d1gPools = [];
    var d1gEditPool = null;
    var d1gEditBind = null;
    var d1gLoaded = {};
    // Selected row indexes per table (pools / bindings)
    var d1gSelected = { pools: new Set(), bindings: new Set() };

    function d1gEsc(value) {
        return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    }

    function d1gErrorMessage(xhr, fallback) {
        const errors = xhr.responseJSON?.errors;
        if (errors) {
            const first = Object.values(errors)[0];
            if (first && first.length) return first[0];
        }
        return xhr.responseJSON?.message || fallback;
    }

    function d1gShow(id, message) {
        const box = document.getElementById(id);
        box.textContent = message || '';
        box.style.display = message ? 'block' : 'none';
    }

    function d1gSectionError(section, message) {
        const box = document.querySelector(`.d1g-error[data-section="${section}"]`);
        box.textContent = message || '';
        box.style.display = message ? 'block' : 'none';
    }

    function d1gStatus(section, html) {
        document.querySelector(`.d1g-status[data-section="${section}"]`).innerHTML = html || '';
    }

    function d1gBusy(btn, busy) {
        $(btn).find('.spinner-border').toggle(busy);
        $(btn).prop('disabled', busy);
    }

    /* ---------------- inner tabs ---------------- */

    function d1gOpenPane(pane) {
        $('.d1g-tabs li').removeClass('active');
        $(`.d1g-tabs a[data-pane="${pane}"]`).parent().addClass('active');
        $('.d1g-pane').removeClass('active');
        $('#d1g_pane_' + pane).addClass('active');

        // Each tab reads the switch the first time it is opened.
        const sections = { function: ['function', 'pools'], bind: ['pools', 'bindings'], stats: ['leases'] }[pane];
        sections.filter(s => !d1gLoaded[s]).reduce((p, s) => p.then(() => d1gLoad(s), () => d1gLoad(s)), $.Deferred().resolve());
    }

    $('.d1g-tabs a').on('click', function () {
        d1gOpenPane(this.dataset.pane);
    });

    /* ---------------- tables ---------------- */

    // Dotted masks /32 ... /1, /24 selected by default.
    (function buildMasks() {
        let options = '';
        for (let prefix = 32; prefix >= 1; prefix--) {
            const bits = (0xFFFFFFFF << (32 - prefix)) >>> 0;
            const mask = [24, 16, 8, 0].map(s => (bits >>> s) & 255).join('.');
            options += `<option value="${mask}" ${prefix === 24 ? 'selected' : ''}>${mask} (/${prefix})</option>`;
        }
        $('#d1g_net_mask').html(options);
    })();

    const d1gCheckbox = (table, meta) =>
        `<input type="checkbox" class="d1g-row" data-table="${table}" data-row="${meta.row}" ${d1gSelected[table].has(meta.row) ? 'checked' : ''}>`;
    const d1gEditLink = (cls, meta) => `<a class="d1g-edit-link ${cls}" data-row="${meta.row}"><i class="fa fa-pencil-square-o"></i>Edit</a>`;
    const d1gLines = values => values.filter(Boolean).map(d1gEsc).join('<br>');

    function d1gLease(row) {
        if (row.forever) return 'Forever';
        // pool created by name only: no lease set on the switch yet
        if (!row.lease) return 'Not configured';
        return `${row.lease_days}Day${row.lease_hours}Hour${row.lease_minutes}Minute`;
    }

    var d1gPoolTable = $('#d1gPoolTable').DataTable({
        data: [],
        columns: [
            { data: null, orderable: false, searchable: false, render: (r, t, full, meta) => d1gCheckbox('pools', meta) },
            { data: "pool_name", render: d => d1gEsc(d) },
            { data: "network", render: d => d1gEsc(d) },
            { data: "net_mask", render: d => d1gEsc(d) },
            { data: "segments", render: d => d1gLines((d || []).map(s => s.start === s.end ? s.start : s.start + '-' + s.end)) },
            { data: null, render: (r, t, row) => d1gLines([row.master_gateway, row.backup_gateway]) },
            { data: "lease", render: (d, t, row) => d1gEsc(d1gLease(row)) },
            { data: null, render: (r, t, row) => d1gLines([row.master_dns_server, row.backup_dns_server]) },
            { data: null, orderable: false, searchable: false, render: (r, t, full, meta) => d1gEditLink('d1g-pool-edit', meta) }
        ],
        order: [[1, "asc"]],
        lengthMenu: [10, 25, 50, 100],
        language: { emptyTable: "No DHCP pools" }
    });

    var d1gBindTable = $('#d1gBindTable').DataTable({
        data: [],
        columns: [
            { data: null, orderable: false, searchable: false, render: (r, t, full, meta) => d1gCheckbox('bindings', meta) },
            { data: "pool_name", render: d => d1gEsc(d) },
            { data: "ip_address", render: d => d1gEsc(d) },
            { data: "mac_address", render: d => d1gEsc(d) },
            { data: null, orderable: false, searchable: false, render: (r, t, full, meta) => d1gEditLink('d1g-bind-edit', meta) }
        ],
        order: [[1, "asc"]],
        lengthMenu: [10, 25, 50, 100],
        language: { emptyTable: "No IP-MAC bindings" }
    });

    var d1gLeaseTable = $('#d1gLeaseTable').DataTable({
        data: [],
        columns: [
            { data: "ip_address", render: d => d1gEsc(d) || '-' },
            { data: "mac_address", render: d => d1gEsc(d) || '-' },
            { data: "hostname", render: d => d1gEsc(d) || '-' },
            { data: "start", render: d => d1gEsc(d) || '-' },
            { data: "end", render: d => d1gEsc(d) || '-' }
        ],
        order: [[0, "asc"]],
        lengthMenu: [10, 25, 50, 100],
        language: { emptyTable: "No DHCP leases" }
    });

    const D1G_TABLES = { pools: d1gPoolTable, bindings: d1gBindTable, leases: d1gLeaseTable };
    const D1G_DELETE_BTN = { pools: '#btnDeletePools', bindings: '#btnDeleteBinds' };

    function d1gSyncSelection(table) {
        const total = D1G_TABLES[table].rows().data().length;
        $(D1G_DELETE_BTN[table]).prop('disabled', d1gSelected[table].size === 0);
        $(`.d1g-all[data-table="${table}"]`).prop('checked', total > 0 && d1gSelected[table].size === total);
    }

    // Bootgrid stops click propagation at the rows; change still bubbles.
    $('#d1gPoolTable, #d1gBindTable').on('change', '.d1g-row', function () {
        const table = this.dataset.table;
        const i = Number(this.dataset.row);
        if (this.checked) d1gSelected[table].add(i); else d1gSelected[table].delete(i);
        d1gSyncSelection(table);
    });

    $('.d1g-all').on('change', function () {
        const table = this.dataset.table;
        d1gSelected[table].clear();
        if (this.checked) D1G_TABLES[table].rows().data().forEach((r, i) => d1gSelected[table].add(i));
        D1G_TABLES[table].rows().invalidate().draw(false);
        d1gSyncSelection(table);
    });

    function d1gRender(section, data) {
        if (section === 'function') {
            document.getElementById('d1g_function').value = data.function || 'Disable';
            document.getElementById('d1g_server_ip').value = data.server_ip || '';
            d1gFunctionFields();
            return;
        }
        if (section === 'pools') d1gPools = data || [];
        if (d1gSelected[section]) d1gSelected[section].clear();
        D1G_TABLES[section].options.data = data || [];
        D1G_TABLES[section].ajax.reload(null, false);
        if (d1gSelected[section]) d1gSyncSelection(section);
    }

    function d1gTime(ts) {
        return ts ? new Date(ts * 1000).toLocaleTimeString() : '';
    }

    // Saved result first (instant), then a live read from the switch.
    function d1gLoad(section, liveOnly) {
        d1gLoaded[section] = true;
        const live = () => {
            d1gStatus(section, '<i class="fa fa-spinner fa-spin"></i> reading from device...');
            return $.ajax({ url: D1G_API + "show/" + section + "/" + D1G_DEVICE_IP, headers: D1G_HEADERS })
                .done(res => { d1gSectionError(section, ''); d1gRender(section, res.data); d1gStatus(section, 'live at ' + d1gTime(res.updated_at)); })
                .fail(xhr => { d1gStatus(section, ''); d1gSectionError(section, d1gErrorMessage(xhr, 'Failed to read from the device')); });
        };
        if (liveOnly) return live();

        return $.ajax({ url: D1G_API + "show/" + section + "/" + D1G_DEVICE_IP + "?cached=1", headers: D1G_HEADERS })
            .then(res => { d1gRender(section, res.data); d1gStatus(section, 'saved ' + d1gTime(res.updated_at)); return live(); }, () => live());
    }

    function d1gPost(payload, btn, onDone, onError) {
        if (btn) d1gBusy(btn, true);

        $.ajax({
            url: D1G_API + "set/" + D1G_DEVICE_IP,
            method: "POST",
            headers: D1G_HEADERS,
            contentType: "application/json",
            data: JSON.stringify(payload),
            success: function (res) {
                if (btn) d1gBusy(btn, false);
                if (res.data) {
                    d1gRender(res.section, res.data);
                    d1gStatus(res.section, 'live at ' + new Date().toLocaleTimeString());
                } else if (res.section) {
                    d1gLoad(res.section, true);
                }
                // Deleting a pool can remove its bindings too.
                if (payload.action === 'pool_delete' && d1gLoaded.bindings) d1gLoad('bindings', true);
                alert(res.message || 'Saved');
                if (onDone) onDone(res);
            },
            error: function (xhr) {
                if (btn) d1gBusy(btn, false);
                const message = d1gErrorMessage(xhr, 'Request failed');
                if (onError) onError(message); else alert(message);
            }
        });
    }

    /* ---------------- DHCP function ---------------- */

    function d1gFunctionFields() {
        document.getElementById('d1g_server_ip_wrap').style.display =
            document.getElementById('d1g_function').value === 'RELAY' ? 'flex' : 'none';
    }
    $('#d1g_function').on('change', d1gFunctionFields);

    $('#d1g_function_save').on('click', function () {
        const fn = document.getElementById('d1g_function').value;
        const payload = { action: 'function', dhcp_function: fn };
        if (fn === 'RELAY') payload.dhcp_server_ip = document.getElementById('d1g_server_ip').value.trim();
        if (!confirm(`Set the DHCP function to ${fn}?`)) return;
        d1gSectionError('function', '');
        d1gPost(payload, this, null, message => d1gSectionError('function', message));
    });

    /* ---------------- pools ---------------- */

    function d1gSegmentRow(start, end) {
        const row = $(`<div class="row d1g-seg-row">
            <div class="col-xs-5"><input type="text" class="form-control d1g-seg-start" placeholder="start"></div>
            <div class="col-xs-5" style="padding-left:0;"><input type="text" class="form-control d1g-seg-end" placeholder="end"></div>
            <div class="col-xs-2" style="padding-left:0;"><button type="button" class="btn btn-default d1g-seg-remove" title="Remove"><i class="fa fa-times"></i></button></div>
        </div>`);
        row.find('.d1g-seg-start').val(start || '');
        row.find('.d1g-seg-end').val(end || '');
        $('#d1g_segments').append(row);
    }
    $('#d1g_add_segment').on('click', () => d1gSegmentRow());
    $('#d1g_segments').on('click', '.d1g-seg-remove', function () {
        if ($('#d1g_segments .d1g-seg-row').length > 1) $(this).closest('.d1g-seg-row').remove();
    });

    function d1gLeaseFields() {
        $('#d1g_lease_custom').toggle(document.getElementById('d1g_lease_type').value === 'Custom');
    }
    $('#d1g_lease_type').on('change', d1gLeaseFields);

    function d1gOpenPool(pool) {
        d1gEditPool = pool;
        document.getElementById('d1g_pool_title').textContent = pool ? 'Edit DHCP Pool ' + pool.pool_name : 'New DHCP Pool';
        const set = (id, v) => document.getElementById(id).value = v ?? '';
        set('d1g_pool_name', pool?.pool_name);
        set('d1g_network', pool?.network);
        set('d1g_net_mask', pool?.net_mask || '255.255.255.0');
        ['master_gateway', 'backup_gateway', 'master_dns_server', 'backup_dns_server'].forEach(k => set('d1g_' + k, pool?.[k]));
        set('d1g_lease_type', pool?.forever ? 'Forever' : 'Custom');
        set('d1g_lease_days', pool?.lease && !pool.forever ? pool.lease_days : 1);
        set('d1g_lease_hours', pool && !pool.forever ? pool.lease_hours : 0);
        set('d1g_lease_minutes', pool && !pool.forever ? pool.lease_minutes : 0);
        $('#d1g_segments').empty();
        (pool?.segments?.length ? pool.segments : [{}]).forEach(s => d1gSegmentRow(s.start, s.end));
        d1gLeaseFields();
        d1gShow('d1g_pool_error', '');
        $('#d1gPoolModal').modal('show');
    }

    $('#btnAddPool').on('click', () => d1gOpenPool(null));
    $('#d1gPoolTable tbody').on('click', '.d1g-pool-edit', function () {
        d1gOpenPool(d1gPoolTable.row($(this).data('row')).data());
    });

    $('#btnDeletePools').on('click', function () {
        const rows = d1gPoolTable.rows().data();
        const names = Array.from(d1gSelected.pools).map(i => rows[i]?.pool_name).filter(Boolean);
        if (!names.length || !confirm(`Delete ${names.length} DHCP pool(s)?\n\n${names.join('\n')}`)) return;
        d1gPost({ action: 'pool_delete', pool_names: names }, this);
    });

    $('#d1g_pool_save').on('click', function () {
        const val = id => document.getElementById(id).value.trim();
        const payload = {
            action: d1gEditPool ? 'pool_edit' : 'pool_set',
            pool_name: val('d1g_pool_name'),
            network: val('d1g_network'),
            net_mask: val('d1g_net_mask'),
            master_gateway: val('d1g_master_gateway'),
            backup_gateway: val('d1g_backup_gateway'),
            master_dns_server: val('d1g_master_dns_server'),
            backup_dns_server: val('d1g_backup_dns_server'),
            lease_type: val('d1g_lease_type'),
            address_segments: $('#d1g_segments .d1g-seg-row').map(function () {
                const start = $(this).find('.d1g-seg-start').val().trim();
                const end = $(this).find('.d1g-seg-end').val().trim() || start;
                return start ? { start, end } : null;
            }).get()
        };
        if (d1gEditPool) payload.old_pool_name = d1gEditPool.pool_name;
        if (payload.lease_type === 'Custom') {
            payload.lease_days = val('d1g_lease_days') || '0';
            payload.lease_hours = val('d1g_lease_hours') || '0';
            payload.lease_minutes = val('d1g_lease_minutes') || '0';
        }

        if (!/^[A-Za-z0-9_.-]{1,32}$/.test(payload.pool_name)) return d1gShow('d1g_pool_error', 'Pool name: 1-32 letters, digits, _ . or -');
        if (!payload.network) return d1gShow('d1g_pool_error', 'Enter the network address.');
        if (!payload.address_segments.length) return d1gShow('d1g_pool_error', 'Add at least one address segment.');
        if (payload.pool_name !== d1gEditPool?.pool_name && d1gPools.some(p => p.pool_name === payload.pool_name)) {
            return d1gShow('d1g_pool_error', `Pool "${payload.pool_name}" already exists - use Edit.`);
        }

        d1gShow('d1g_pool_error', '');
        d1gPost(payload, this, () => $('#d1gPoolModal').modal('hide'), message => d1gShow('d1g_pool_error', message));
    });

    /* ---------------- IP-MAC bindings ---------------- */

    function d1gOpenBind(bind) {
        d1gEditBind = bind;
        document.getElementById('d1g_bind_title').textContent = bind ? 'Edit IP-MAC Binding' : 'New IP-MAC Binding';
        const select = document.getElementById('d1g_bind_pool');
        const names = d1gPools.map(p => p.pool_name);
        if (bind && names.indexOf(bind.pool_name) === -1) names.push(bind.pool_name);
        select.innerHTML = names.map(n => `<option value="${d1gEsc(n)}">${d1gEsc(n)}</option>`).join('');
        select.value = bind ? bind.pool_name : (names[0] || '');
        select.disabled = !!bind; // the pool of a binding can't be changed
        document.getElementById('d1g_bind_ip').value = bind ? bind.ip_address : '';
        document.getElementById('d1g_bind_mac').value = bind ? bind.mac_address : '';
        d1gShow('d1g_bind_error', names.length ? '' : 'Create a DHCP pool first (DHCP Function Config tab).');
        $('#d1gBindModal').modal('show');
    }

    $('#btnAddBind').on('click', () => d1gOpenBind(null));
    $('#d1gBindTable tbody').on('click', '.d1g-bind-edit', function () {
        d1gOpenBind(d1gBindTable.row($(this).data('row')).data());
    });

    $('#btnDeleteBinds').on('click', function () {
        const rows = d1gBindTable.rows().data();
        const items = Array.from(d1gSelected.bindings).map(i => rows[i]).filter(Boolean);
        if (!items.length || !confirm(`Delete ${items.length} IP-MAC binding(s)?\n\n` + items.map(b => `${b.pool_name}: ${b.ip_address} (${b.mac_address})`).join('\n'))) return;
        d1gPost({ action: 'binding_delete', bindings: items.map(b => ({ pool_name: b.pool_name, ip_address: b.ip_address })) }, this);
    });

    $('#d1g_bind_save').on('click', function () {
        const payload = {
            action: d1gEditBind ? 'binding_edit' : 'binding_set',
            pool_name: document.getElementById('d1g_bind_pool').value,
            ip_address: document.getElementById('d1g_bind_ip').value.trim(),
            mac_address: document.getElementById('d1g_bind_mac').value.trim()
        };
        if (d1gEditBind) payload.old_ip_address = d1gEditBind.ip_address;
        if (!payload.pool_name) return d1gShow('d1g_bind_error', 'Create a DHCP pool first (DHCP Function Config tab).');
        if (!/^([0-9A-Fa-f]{2}[:-]){5}[0-9A-Fa-f]{2}$/.test(payload.mac_address)) return d1gShow('d1g_bind_error', 'MAC address like 60:dd:8e:1c:3d:d3');

        d1gShow('d1g_bind_error', '');
        d1gPost(payload, this, () => $('#d1gBindModal').modal('hide'), message => d1gShow('d1g_bind_error', message));
    });

    d1gOpenPane('function');
</script>
