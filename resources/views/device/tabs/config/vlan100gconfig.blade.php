{{-- VLANs for 100G V1 switches (playbooks/vlan/switchv1alphabridge/100g/vlan_config). Included from vlansconfig.blade.php. --}}
<style>
    .v1g-page .spinner-border {
        width: 14px;
        height: 14px;
        border: 2px solid #fff;
        border-right-color: transparent;
        border-radius: 50%;
        display: inline-block;
        vertical-align: middle;
        animation: v1g-spin 0.75s linear infinite;
    }

    @keyframes v1g-spin {
        100% { transform: rotate(360deg); }
    }

    .v1g-page {
        margin-top: 20px;
        background: #fff;
        padding: 14px;
    }

    .v1g-card {
        border: 1px solid #ebeef5;
        border-radius: 4px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
        padding: 14px 14px 16px;
        margin-bottom: 14px;
        background: #fff;
    }

    .v1g-card-title {
        font-weight: 600;
        font-size: 14px;
        border-left: 3px solid #409eff;
        padding-left: 7px;
        margin-bottom: 16px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .v1g-card-title .v1g-status {
        font-weight: normal;
        font-size: 12px;
        color: #909399;
    }

    .v1g-card-title .v1g-refresh {
        margin-left: auto;
    }

    .v1g-btn {
        background: #409eff;
        border-color: #409eff;
        color: #fff;
        font-size: 12px;
    }

    .v1g-btn:hover,
    .v1g-btn:focus {
        background: #66b1ff;
        border-color: #66b1ff;
        color: #fff;
    }

    .v1g-btn[disabled] {
        background: #a0cfff;
        border-color: #a0cfff;
    }

    .v1g-toolbar {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    .v1g-toolbar label {
        font-weight: normal;
        margin: 0;
        color: #606266;
        cursor: pointer;
    }

    .v1g-tabs {
        border-bottom: 1px solid #e4e7ed;
        margin: -14px 0 14px;
        padding: 0;
        list-style: none;
        display: flex;
        flex-wrap: wrap;
    }

    .v1g-tabs li a {
        display: block;
        padding: 12px 18px 10px;
        color: #303133;
        font-size: 14px;
        border-bottom: 2px solid transparent;
        margin-bottom: -1px;
        text-decoration: none;
        cursor: pointer;
    }

    .v1g-tabs li:first-child a {
        padding-left: 0;
    }

    .v1g-tabs li.active a,
    .v1g-tabs li a:hover {
        color: #409eff;
    }

    .v1g-tabs li.active a {
        border-bottom-color: #409eff;
    }

    .v1g-pane {
        display: none;
    }

    .v1g-pane.active {
        display: block;
    }

    .v1g-edit-link {
        color: #409eff;
        cursor: pointer;
        white-space: nowrap;
    }

    .v1g-page .table-responsive {
        margin-top: 10px;
        border: none;
    }
</style>

@include('device.tabs.datatablepath.offline-datatable')

<div class="container-fluid v1g-page">
    <ul class="v1g-tabs">
        <li class="active"><a data-pane="vlans">VLAN Config</a></li>
        <li><a data-pane="ports">Port VLAN Config</a></li>
    </ul>

    <div class="v1g-pane active" id="v1g_pane_vlans">
    <div class="v1g-card">
        <div class="v1g-card-title">
            VLAN Config <span class="v1g-status" id="v1g_status"></span>
            <button type="button" class="btn btn-xs v1g-btn v1g-refresh" title="Refresh" onclick="v1gLoad(true)"><i class="fa fa-refresh"></i></button>
        </div>
        <div class="v1g-toolbar">
            <div class="btn-group">
                <button type="button" class="btn v1g-btn" id="v1gNew"><i class="fa fa-plus"></i> New</button>
                <button type="button" class="btn v1g-btn" id="v1gDelete" disabled>
                    <span class="spinner-border" style="display:none;"></span> <i class="fa fa-times"></i> Delete
                </button>
            </div>
            <label><input type="checkbox" id="v1g_all"> Select all</label>
            <span class="text-muted" id="v1g_mgmt_note" style="display:none;">
                <i class="fa fa-lock"></i> Management VLAN <strong id="v1g_mgmt_vlan"></strong> and VLAN 1 can't be deleted
            </span>
        </div>
        <div class="text-danger" id="v1g_error" style="display:none; margin-top:10px;"></div>
        <div class="table-responsive">
            <table id="v1gTable" class="table table-hover table-condensed" style="width:100%;">
                <thead>
                    <tr>
                        <th width="40"></th>
                        <th>VLAN ID</th>
                        <th>VLAN Name</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>
    </div>

    {{-- ============ Port VLAN Config ============ --}}
    <div class="v1g-pane" id="v1g_pane_ports">
        <div class="v1g-card">
            <div class="v1g-card-title">
                Port VLAN Config <span class="v1g-status" id="v1g_port_status"></span>
                <button type="button" class="btn btn-xs v1g-btn v1g-refresh" title="Refresh" onclick="v1gLoadPorts(true)"><i class="fa fa-refresh"></i></button>
            </div>
            <div class="text-danger" id="v1g_port_error" style="display:none;"></div>
            <div class="table-responsive">
                <table id="v1gPortTable" class="table table-hover table-condensed" style="width:100%;">
                    <thead>
                        <tr>
                            <th>Port</th>
                            <th>PVID</th>
                            <th>Mode</th>
                            <th>Allowed Range</th>
                            <th>Untagged Range</th>
                            <th width="90">Operation</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Port VLAN edit modal -->
<div id="v1gPortModal" class="modal fade" tabindex="-1" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title" id="v1g_port_title">Edit Port VLAN</h4>
            </div>
            <div class="modal-body">
                <form class="form-horizontal" onsubmit="return false;">
                    <div class="form-group">
                        <label class="col-sm-4 control-label">PVID*</label>
                        <div class="col-sm-6"><input type="number" id="v1g_pvid" class="form-control" min="1" max="4094"></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Mode*</label>
                        <div class="col-sm-6">
                            <select id="v1g_mode" class="form-control">
                                <option value="Access">Access</option>
                                <option value="Trunk">Trunk</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Allowed Range*</label>
                        <div class="col-sm-6"><input type="text" id="v1g_allowed" class="form-control" placeholder="1-4094 or 10,20-25"></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Untagged Range*</label>
                        <div class="col-sm-6"><input type="text" id="v1g_untagged" class="form-control" placeholder="45"></div>
                    </div>
                    <div id="v1g_port_modal_error" class="text-danger" style="display:none;"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-default" data-dismiss="modal">Close</button>
                <button id="v1g_port_save" class="btn v1g-btn"><span class="spinner-border" style="display:none;"></span> Submit</button>
            </div>
        </div>
    </div>
</div>

<!-- New VLAN modal -->
<div id="v1gModal" class="modal fade" tabindex="-1" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">New VLAN</h4>
            </div>
            <div class="modal-body">
                <form class="form-horizontal" onsubmit="return false;">
                    <div class="form-group">
                        <label class="col-sm-3 control-label">VLAN ID*</label>
                        <div class="col-sm-8">
                            <input type="text" id="v1g_new_ids" class="form-control" placeholder="12  or  3,5-7,9">
                            <span class="help-block">1-4094. One ID, a comma-separated list or ranges.</span>
                        </div>
                    </div>
                    <div id="v1g_modal_error" class="text-danger" style="display:none;"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-default" data-dismiss="modal">Close</button>
                <button id="v1g_save" class="btn v1g-btn"><span class="spinner-border" style="display:none;"></span> Submit</button>
            </div>
        </div>
    </div>
</div>

<script>
    const V1G_DEVICE_IP = @json($device->hostname);
    const V1G_API = "/api/v0/vlan/100g/";
    const V1G_HEADERS = { "Authorization": "Bearer " + @json($data['api_token']), "Accept": "application/json" };

    var v1gSelected = new Set();
    var v1gMgmt = null;

    function v1gEsc(value) {
        return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    }

    function v1gErrorMessage(xhr, fallback) {
        const errors = xhr.responseJSON?.errors;
        if (errors) {
            const first = Object.values(errors)[0];
            if (first && first.length) return first[0];
        }
        return xhr.responseJSON?.message || fallback;
    }

    function v1gShow(id, message) {
        const box = document.getElementById(id);
        box.textContent = message || '';
        box.style.display = message ? 'block' : 'none';
    }

    function v1gLocked(row) {
        return Number(row.vlan_id) === 1 || (v1gMgmt !== null && Number(row.vlan_id) === Number(v1gMgmt));
    }

    var v1gTable = $('#v1gTable').DataTable({
        data: [],
        columns: [
            {
                data: null, orderable: false, searchable: false,
                render: (r, t, full, meta) => v1gLocked(full)
                    ? '<i class="fa fa-lock text-muted" title="Can\'t be deleted"></i>'
                    : `<input type="checkbox" class="v1g-row" data-row="${meta.row}" ${v1gSelected.has(meta.row) ? 'checked' : ''}>`
            },
            { data: "vlan_id", render: (d, t, row) => v1gEsc(d) + (Number(d) === Number(v1gMgmt) ? ' <span class="label label-primary">Management</span>' : '') },
            { data: "name", render: d => v1gEsc(d) || '-' }
        ],
        order: [[1, "asc"]],
        lengthMenu: [10, 25, 50, 100],
        language: { emptyTable: "No VLANs" }
    });

    function v1gDeletable() {
        return v1gTable.rows().data().map((r, i) => (v1gLocked(r) ? -1 : i)).filter(i => i >= 0);
    }

    function v1gSync() {
        const all = v1gDeletable();
        $('#v1gDelete').prop('disabled', v1gSelected.size === 0);
        $('#v1g_all').prop('checked', all.length > 0 && all.every(i => v1gSelected.has(i)));
    }

    // Bootgrid stops click propagation at the rows; change still bubbles.
    $('#v1gTable').on('change', '.v1g-row', function () {
        const i = Number(this.dataset.row);
        if (this.checked) v1gSelected.add(i); else v1gSelected.delete(i);
        v1gSync();
    });

    $('#v1g_all').on('change', function () {
        v1gSelected.clear();
        if (this.checked) v1gDeletable().forEach(i => v1gSelected.add(i));
        v1gTable.rows().invalidate().draw(false);
        v1gSync();
    });

    function v1gRender(data) {
        data = data || {};
        v1gMgmt = data.management_vlan ?? null;
        document.getElementById('v1g_mgmt_note').style.display = v1gMgmt !== null ? 'inline' : 'none';
        document.getElementById('v1g_mgmt_vlan').textContent = v1gMgmt ?? '';
        v1gSelected.clear();
        v1gTable.options.data = data.vlans || [];
        v1gTable.ajax.reload(null, false);
        v1gSync();
    }

    function v1gTime(ts) {
        return ts ? new Date(ts * 1000).toLocaleTimeString() : '';
    }

    // Saved list first (instant), then a live read from the switch.
    function v1gLoad(liveOnly) {
        const status = html => document.getElementById('v1g_status').innerHTML = html || '';
        const live = () => {
            status('<i class="fa fa-spinner fa-spin"></i> reading from device...');
            return $.ajax({ url: V1G_API + "show/" + V1G_DEVICE_IP, headers: V1G_HEADERS })
                .done(res => { v1gShow('v1g_error', ''); v1gRender(res.data); status('live at ' + v1gTime(res.updated_at)); })
                .fail(xhr => { status(''); v1gShow('v1g_error', v1gErrorMessage(xhr, 'Failed to read VLANs from the device')); });
        };
        if (liveOnly) return live();

        return $.ajax({ url: V1G_API + "show/" + V1G_DEVICE_IP + "?cached=1", headers: V1G_HEADERS })
            .then(res => { v1gRender(res.data); status('saved ' + v1gTime(res.updated_at)); return live(); }, () => live());
    }

    function v1gPost(payload, btn, onDone, onError) {
        $(btn).prop('disabled', true).find('.spinner-border').show();

        $.ajax({
            url: V1G_API + "set/" + V1G_DEVICE_IP,
            method: "POST",
            headers: V1G_HEADERS,
            contentType: "application/json",
            data: JSON.stringify(payload),
            success: function (res) {
                $(btn).prop('disabled', false).find('.spinner-border').hide();
                if (res.data) {
                    v1gRender(res.data);
                    document.getElementById('v1g_status').textContent = 'live at ' + new Date().toLocaleTimeString();
                } else {
                    v1gLoad(true);
                }
                alert(res.message || 'Saved');
                if (onDone) onDone(res);
            },
            error: function (xhr) {
                $(btn).prop('disabled', false).find('.spinner-border').hide();
                v1gSync();
                const message = v1gErrorMessage(xhr, 'Request failed');
                if (onError) onError(message); else alert(message);
            }
        });
    }

    $('#v1gNew').on('click', function () {
        document.getElementById('v1g_new_ids').value = '';
        v1gShow('v1g_modal_error', '');
        $('#v1gModal').modal('show');
    });

    $('#v1g_save').on('click', function () {
        const ids = document.getElementById('v1g_new_ids').value.replace(/\s+/g, '');
        if (!/^\d{1,4}(-\d{1,4})?(,\d{1,4}(-\d{1,4})?)*$/.test(ids)) {
            v1gShow('v1g_modal_error', 'VLAN IDs as 12 or 3,5-7,9 (1-4094).');
            return;
        }
        v1gShow('v1g_modal_error', '');
        v1gPost({ action: 'create', vlan_id: ids }, this, () => $('#v1gModal').modal('hide'), message => v1gShow('v1g_modal_error', message));
    });

    $('#v1gDelete').on('click', function () {
        const rows = v1gTable.rows().data();
        const ids = Array.from(v1gSelected).map(i => rows[i]).filter(r => r && !v1gLocked(r)).map(r => r.vlan_id);
        if (!ids.length) return;
        if (!confirm(`Delete ${ids.length} VLAN(s)?\n\n${ids.join(', ')}\n\nPorts in these VLANs lose them.`)) return;
        v1gPost({ action: 'delete', vlan_id: ids.join(',') }, this);
    });

    /* ---------------- inner tabs ---------------- */

    var v1gPortsLoaded = false;

    $('.v1g-tabs a').on('click', function () {
        const pane = this.dataset.pane;
        $('.v1g-tabs li').removeClass('active');
        $(this).parent().addClass('active');
        $('.v1g-pane').removeClass('active');
        $('#v1g_pane_' + pane).addClass('active');
        if (pane === 'ports' && !v1gPortsLoaded) v1gLoadPorts(false);
    });

    /* ---------------- Port VLAN Config ---------------- */

    var v1gEditPort = null;

    var v1gPortTable = $('#v1gPortTable').DataTable({
        data: [],
        columns: [
            { data: "port", render: (d, t, row) => v1gEsc(d) + (v1gCarriesMgmt(row) ? ' <span class="label label-primary" title="Carries the management VLAN">Mgmt</span>' : '') },
            { data: "pvid", render: d => v1gEsc(d) },
            { data: "mode", render: d => v1gEsc(d) || '-' },
            { data: "allowed_range", render: d => v1gEsc(d) || '-' },
            { data: "untagged_range", render: d => v1gEsc(d) || '-' },
            {
                data: null, orderable: false, searchable: false,
                render: (r, t, full, meta) => /^(tg|cg|wg)\d+\/\d+\/\d+$/i.test(full.port)
                    ? `<a class="v1g-edit-link v1g-port-edit" data-row="${meta.row}"><i class="fa fa-pencil-square-o"></i>Edit</a>`
                    : '<span class="text-muted">-</span>'
            }
        ],
        order: [[0, "asc"]],
        lengthMenu: [10, 25, 50, 100],
        language: { emptyTable: "No ports" }
    });

    function v1gInList(vlan, list) {
        return String(list || '').split(',').some(item => {
            const [a, b] = item.split('-').map(Number);
            return vlan >= a && vlan <= (isNaN(b) ? a : b);
        });
    }

    function v1gCarriesMgmt(p) {
        if (v1gMgmt === null) return false;
        const m = Number(v1gMgmt);
        return Number(p.pvid) === m || v1gInList(m, p.untagged_range) || (/trunk/i.test(p.mode) && v1gInList(m, p.allowed_range));
    }

    function v1gRenderPorts(res) {
        if (res.management_vlan !== undefined) v1gMgmt = res.management_vlan;
        v1gPortTable.options.data = res.data || [];
        v1gPortTable.ajax.reload(null, false);
    }

    function v1gLoadPorts(liveOnly) {
        v1gPortsLoaded = true;
        const status = html => document.getElementById('v1g_port_status').innerHTML = html || '';
        const live = () => {
            status('<i class="fa fa-spinner fa-spin"></i> reading from device...');
            return $.ajax({ url: V1G_API + "ports/show/" + V1G_DEVICE_IP, headers: V1G_HEADERS })
                .done(res => { v1gShow('v1g_port_error', ''); v1gRenderPorts(res); status('live at ' + v1gTime(res.updated_at)); })
                .fail(xhr => { status(''); v1gShow('v1g_port_error', v1gErrorMessage(xhr, 'Failed to read port VLANs from the device')); });
        };
        if (liveOnly) return live();

        return $.ajax({ url: V1G_API + "ports/show/" + V1G_DEVICE_IP + "?cached=1", headers: V1G_HEADERS })
            .then(res => { v1gRenderPorts(res); status('saved ' + v1gTime(res.updated_at)); return live(); }, () => live());
    }

    $('#v1gPortTable tbody').on('click', '.v1g-port-edit', function () {
        v1gEditPort = v1gPortTable.row($(this).data('row')).data();
        document.getElementById('v1g_port_title').textContent = 'Edit Port VLAN ' + v1gEditPort.port;
        document.getElementById('v1g_pvid').value = v1gEditPort.pvid || 1;
        document.getElementById('v1g_mode').value = /trunk/i.test(v1gEditPort.mode) ? 'Trunk' : 'Access';
        document.getElementById('v1g_allowed').value = v1gEditPort.allowed_range || '1-4094';
        document.getElementById('v1g_untagged').value = v1gEditPort.untagged_range || String(v1gEditPort.pvid || 1);
        v1gShow('v1g_port_modal_error', '');
        $('#v1gPortModal').modal('show');
    });

    function v1gSavePort(btn, confirmManagement) {
        const range = /^\d{1,4}(-\d{1,4})?(,\d{1,4}(-\d{1,4})?)*$/;
        const payload = {
            port: v1gEditPort.port,
            vlan_id: document.getElementById('v1g_pvid').value.trim(),
            mode: document.getElementById('v1g_mode').value,
            allowed_range: document.getElementById('v1g_allowed').value.replace(/\s+/g, ''),
            untagged_range: document.getElementById('v1g_untagged').value.replace(/\s+/g, '')
        };
        if (confirmManagement) payload.confirm_management = true;
        if (!(Number(payload.vlan_id) >= 1 && Number(payload.vlan_id) <= 4094)) return v1gShow('v1g_port_modal_error', 'PVID must be 1-4094.');
        if (!range.test(payload.allowed_range) || !range.test(payload.untagged_range)) return v1gShow('v1g_port_modal_error', 'Ranges as 1-4094 or 10,20-25.');
        v1gShow('v1g_port_modal_error', '');

        $(btn).prop('disabled', true).find('.spinner-border').show();
        $.ajax({
            url: V1G_API + "ports/set/" + V1G_DEVICE_IP,
            method: "POST",
            headers: V1G_HEADERS,
            contentType: "application/json",
            data: JSON.stringify(payload),
            success: function (res) {
                $(btn).prop('disabled', false).find('.spinner-border').hide();
                if (res.data) {
                    v1gRenderPorts(res);
                    document.getElementById('v1g_port_status').textContent = 'live at ' + new Date().toLocaleTimeString();
                } else {
                    v1gLoadPorts(true);
                }
                $('#v1gPortModal').modal('hide');
                alert(res.message || 'Saved');
            },
            error: function (xhr) {
                $(btn).prop('disabled', false).find('.spinner-border').hide();
                // The port carries the management VLAN: ask once more, then resend.
                if (xhr.status === 409 && xhr.responseJSON?.code === 'management_vlan') {
                    if (confirm('WARNING: ' + xhr.responseJSON.message + '\n\nApply it anyway?')) v1gSavePort(btn, true);
                    return;
                }
                v1gShow('v1g_port_modal_error', v1gErrorMessage(xhr, 'Request failed'));
            }
        });
    }

    $('#v1g_port_save').on('click', function () {
        v1gSavePort(this, false);
    });

    v1gLoad(false);
</script>
