{{-- IGMP snooping for 100G V1 switches (playbooks/igmp/switchv1alphabridge/100g). Included from igmpconfig.blade.php. --}}
<style>
    .i1g-page .spinner-border {
        width: 14px;
        height: 14px;
        border: 2px solid #fff;
        border-right-color: transparent;
        border-radius: 50%;
        display: inline-block;
        vertical-align: middle;
        animation: i1g-spin 0.75s linear infinite;
    }

    @keyframes i1g-spin {
        100% { transform: rotate(360deg); }
    }

    .i1g-page {
        margin-top: 20px;
        background: #fff;
        padding: 0 14px 14px;
    }

    .i1g-tabs {
        border-bottom: 1px solid #e4e7ed;
        margin-bottom: 14px;
        padding: 0;
        list-style: none;
        display: flex;
        flex-wrap: wrap;
    }

    .i1g-tabs li a {
        display: block;
        padding: 12px 18px 10px;
        color: #303133;
        font-size: 14px;
        border-bottom: 2px solid transparent;
        margin-bottom: -1px;
        text-decoration: none;
        cursor: pointer;
    }

    .i1g-tabs li:first-child a {
        padding-left: 0;
    }

    .i1g-tabs li.active a,
    .i1g-tabs li a:hover {
        color: #409eff;
    }

    .i1g-tabs li.active a {
        border-bottom-color: #409eff;
    }

    .i1g-pane {
        display: none;
    }

    .i1g-pane.active {
        display: block;
    }

    .i1g-card {
        border: 1px solid #ebeef5;
        border-radius: 4px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
        padding: 14px 14px 16px;
        margin-bottom: 14px;
        background: #fff;
    }

    .i1g-card-title {
        font-weight: 600;
        font-size: 14px;
        border-left: 3px solid #409eff;
        padding-left: 7px;
        margin-bottom: 16px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .i1g-card-title .i1g-status {
        font-weight: normal;
        font-size: 12px;
        color: #909399;
    }

    .i1g-card-title .i1g-refresh {
        margin-left: auto;
    }

    .i1g-form-row {
        display: flex;
        align-items: center;
        margin-bottom: 16px;
        flex-wrap: wrap;
    }

    .i1g-form-row > label {
        width: 230px;
        font-weight: normal;
        color: #606266;
        margin: 0;
    }

    .i1g-form-row .form-control {
        width: 200px;
    }

    .i1g-btn {
        background: #409eff;
        border-color: #409eff;
        color: #fff;
        font-size: 12px;
    }

    .i1g-btn:hover,
    .i1g-btn:focus {
        background: #66b1ff;
        border-color: #66b1ff;
        color: #fff;
    }

    .i1g-btn[disabled] {
        background: #a0cfff;
        border-color: #a0cfff;
    }

    .i1g-submit {
        margin-left: 230px;
    }

    .i1g-page .table-responsive {
        margin-top: 10px;
        border: none;
    }

    .i1g-link {
        color: #409eff;
        cursor: pointer;
        white-space: nowrap;
        margin-right: 10px;
    }

    .i1g-link.i1g-danger {
        color: #f56c6c;
    }

    .i1g-ports {
        max-height: 180px;
        overflow-y: auto;
        border: 1px solid #ddd;
        border-radius: 4px;
        padding: 6px 10px;
        columns: 3;
    }

    .i1g-ports label {
        display: block;
        font-weight: normal;
        margin: 0 0 3px;
    }
</style>

@include('device.tabs.datatablepath.offline-datatable')

<div class="container-fluid i1g-page">

    <ul class="i1g-tabs">
        <li class="active"><a data-pane="config">IGMP Snooping Config</a></li>
        <li><a data-pane="vlans">IGMP Snooping VLAN List</a></li>
        <li><a data-pane="static">Static Multicast Address List</a></li>
        <li><a data-pane="multicast">Multicast List</a></li>
        <li><a data-pane="statistics">Statistics Info</a></li>
    </ul>

    {{-- ============ Config ============ --}}
    <div class="i1g-pane active" id="i1g_pane_config">
        <div class="i1g-card">
            <div class="i1g-card-title">
                IGMP Snooping Config <span class="i1g-status" data-section="config"></span>
                <button type="button" class="btn btn-xs i1g-btn i1g-refresh" title="Refresh" onclick="i1gLoad('config', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <form onsubmit="return false;">
                <div class="i1g-form-row">
                    <label for="i1g_igmp_snooping">IGMP Snooping</label>
                    <select id="i1g_igmp_snooping" class="form-control">
                        <option value="Enable">Enable</option>
                        <option value="Disable">Disable</option>
                    </select>
                </div>
                <div class="i1g-form-row">
                    <label for="i1g_dlf">Destination Looking-up Failure</label>
                    <select id="i1g_dlf" class="form-control">
                        <option value="Transfer Unknown">Transfer Unknown</option>
                        <option value="Discard Unknown">Discard Unknown</option>
                    </select>
                </div>
                <div class="i1g-form-row">
                    <label for="i1g_auto_query">Enable Auto Query</label>
                    <select id="i1g_auto_query" class="form-control">
                        <option value="Enable">Enable</option>
                        <option value="Disable">Disable</option>
                    </select>
                </div>
                <button type="button" id="i1g_config_save" class="btn i1g-btn i1g-submit">
                    <span class="spinner-border" style="display:none;"></span> Submit
                </button>
            </form>
            <div class="text-danger i1g-error" data-section="config" style="display:none; margin-top:10px;"></div>
        </div>
    </div>

    {{-- ============ VLAN list ============ --}}
    <div class="i1g-pane" id="i1g_pane_vlans">
        <div class="i1g-card">
            <div class="i1g-card-title">
                IGMP Snooping VLAN List <span class="i1g-status" data-section="vlans"></span>
                <button type="button" class="btn btn-xs i1g-btn i1g-refresh" title="Refresh" onclick="i1gLoad('vlans', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <button type="button" class="btn i1g-btn" id="i1gAddVlan"><i class="fa fa-plus"></i> New</button>
            <div class="text-danger i1g-error" data-section="vlans" style="display:none; margin-top:10px;"></div>
            <div class="table-responsive">
                <table id="i1gVlanTable" class="table table-hover table-condensed" style="width:100%;">
                    <thead>
                        <tr>
                            <th>VLAN ID</th>
                            <th>IGMP Snooping Vlan Status</th>
                            <th>Immediate-leave</th>
                            <th>Multicast Router Port</th>
                            <th width="130">Operation</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    {{-- ============ Static multicast ============ --}}
    <div class="i1g-pane" id="i1g_pane_static">
        <div class="i1g-card">
            <div class="i1g-card-title">
                Static Multicast Address List <span class="i1g-status" data-section="static"></span>
                <button type="button" class="btn btn-xs i1g-btn i1g-refresh" title="Refresh" onclick="i1gLoad('static', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <button type="button" class="btn i1g-btn" id="i1gAddStatic"><i class="fa fa-plus"></i> New</button>
            <div class="text-danger i1g-error" data-section="static" style="display:none; margin-top:10px;"></div>
            <div class="table-responsive">
                <table id="i1gStaticTable" class="table table-hover table-condensed" style="width:100%;">
                    <thead>
                        <tr>
                            <th>VLAN ID</th>
                            <th>Multicast IP Address</th>
                            <th>Assignment Port</th>
                            <th width="90">Operation</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    {{-- ============ Multicast list ============ --}}
    <div class="i1g-pane" id="i1g_pane_multicast">
        <div class="i1g-card">
            <div class="i1g-card-title">
                Multicast List <span class="i1g-status" data-section="multicast"></span>
                <button type="button" class="btn btn-xs i1g-btn i1g-refresh" title="Refresh" onclick="i1gLoad('multicast', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <div class="text-danger i1g-error" data-section="multicast" style="display:none;"></div>
            <div class="table-responsive">
                <table id="i1gMulticastTable" class="table table-hover table-condensed" style="width:100%;">
                    <thead>
                        <tr>
                            <th>VLAN ID</th>
                            <th>Group</th>
                            <th>Type</th>
                            <th>Port</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    {{-- ============ Statistics ============ --}}
    <div class="i1g-pane" id="i1g_pane_statistics">
        <div class="i1g-card">
            <div class="i1g-card-title">
                IGMP Snooping Statistics Info <span class="i1g-status" data-section="statistics"></span>
                <button type="button" class="btn btn-xs i1g-btn i1g-refresh" title="Refresh" onclick="i1gLoad('statistics', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <div class="text-danger i1g-error" data-section="statistics" style="display:none;"></div>
            <table class="table table-condensed table-bordered" style="max-width:480px;">
                <tbody id="i1g_stats_body">
                    <tr><td class="text-muted">-</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- VLAN modal -->
<div id="i1gVlanModal" class="modal fade" tabindex="-1" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title" id="i1g_vlan_title">New IGMP Snooping VLAN</h4>
            </div>
            <div class="modal-body">
                <form class="form-horizontal" onsubmit="return false;">
                    <div class="form-group">
                        <label class="col-sm-4 control-label">VLAN ID*</label>
                        <div class="col-sm-5"><select id="i1g_vlan_id" class="form-control"></select></div>
                        <div class="col-sm-3" id="i1g_vlan_other_wrap" style="display:none; padding-left:0;">
                            <input type="number" id="i1g_vlan_other" class="form-control" min="1" max="4094" placeholder="1-4094">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Snooping Status*</label>
                        <div class="col-sm-5">
                            <select id="i1g_vlan_status" class="form-control">
                                <option value="Enable">Enable</option>
                                <option value="Disable">Disable</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group i1g-vlan-on">
                        <label class="col-sm-4 control-label">Immediate-leave*</label>
                        <div class="col-sm-5">
                            <select id="i1g_vlan_leave" class="form-control">
                                <option value="Disable">Disable</option>
                                <option value="Enable">Enable</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group i1g-vlan-on">
                        <label class="col-sm-4 control-label">Multicast Router Ports</label>
                        <div class="col-sm-8">
                            <div class="i1g-ports" id="i1g_vlan_ports"></div>
                            <span class="help-block">None ticked = no router port.</span>
                        </div>
                    </div>
                    <div id="i1g_vlan_error" class="text-danger" style="display:none;"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-default" data-dismiss="modal">Close</button>
                <button id="i1g_vlan_save" class="btn i1g-btn"><span class="spinner-border" style="display:none;"></span> Submit</button>
            </div>
        </div>
    </div>
</div>

<!-- Static multicast modal -->
<div id="i1gStaticModal" class="modal fade" tabindex="-1" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">New Static Multicast Address</h4>
            </div>
            <div class="modal-body">
                <form class="form-horizontal" onsubmit="return false;">
                    <div class="form-group">
                        <label class="col-sm-4 control-label">VLAN ID*</label>
                        <div class="col-sm-6"><input type="number" id="i1g_static_vlan" class="form-control" min="1" max="4094"></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Multicast IP*</label>
                        <div class="col-sm-6"><input type="text" id="i1g_static_ip" class="form-control" placeholder="239.255.255.249"></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Assignment Port*</label>
                        <div class="col-sm-6"><select id="i1g_static_port" class="form-control"></select></div>
                    </div>
                    <div id="i1g_static_error" class="text-danger" style="display:none;"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-default" data-dismiss="modal">Close</button>
                <button id="i1g_static_save" class="btn i1g-btn"><span class="spinner-border" style="display:none;"></span> Submit</button>
            </div>
        </div>
    </div>
</div>

<script>
    const I1G_DEVICE_IP = @json($device->hostname);
    const I1G_API = "/api/v0/igmp/100g/";
    const I1G_HEADERS = { "Authorization": "Bearer " + @json($data['api_token']), "Accept": "application/json" };
    const I1G_PORTS = @json(\App\Services\DeviceCapabilities::forHostname($device->hostname)['ports'] ?? []);

    var i1gLoaded = {};
    var i1gEditVlan = null;
    var i1gKnownVlans = [];

    function i1gEsc(value) {
        return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    }

    function i1gErrorMessage(xhr, fallback) {
        const errors = xhr.responseJSON?.errors;
        if (errors) {
            const first = Object.values(errors)[0];
            if (first && first.length) return first[0];
        }
        return xhr.responseJSON?.message || fallback;
    }

    function i1gError(section, message) {
        const box = document.querySelector(`.i1g-error[data-section="${section}"]`);
        box.textContent = message || '';
        box.style.display = message ? 'block' : 'none';
    }

    function i1gShow(id, message) {
        const box = document.getElementById(id);
        box.textContent = message || '';
        box.style.display = message ? 'block' : 'none';
    }

    function i1gStatus(section, html) {
        document.querySelector(`.i1g-status[data-section="${section}"]`).innerHTML = html || '';
    }

    function i1gTime(ts) {
        return ts ? new Date(ts * 1000).toLocaleTimeString() : '';
    }

    /* ---------------- inner tabs ---------------- */

    function i1gOpenPane(pane) {
        $('.i1g-tabs li').removeClass('active');
        $(`.i1g-tabs a[data-pane="${pane}"]`).parent().addClass('active');
        $('.i1g-pane').removeClass('active');
        $('#i1g_pane_' + pane).addClass('active');
        if (!i1gLoaded[pane]) i1gLoad(pane);
    }

    $('.i1g-tabs a').on('click', function () {
        i1gOpenPane(this.dataset.pane);
    });

    /* ---------------- tables ---------------- */

    const i1gOnOff = d => `<span class="${d === 'Enable' ? 'text-success' : 'text-muted'}">${i1gEsc(d)}</span>`;

    var i1gTables = {
        vlans: $('#i1gVlanTable').DataTable({
            data: [],
            columns: [
                { data: "vlan_id", render: d => i1gEsc(d) },
                { data: "status", render: i1gOnOff },
                { data: "immediate_leave", render: i1gOnOff },
                { data: "router_ports", render: d => (d || []).map(i1gEsc).join(', ') || '-' },
                {
                    data: null, orderable: false, searchable: false,
                    render: (r, t, full, meta) => `<a class="i1g-link i1g-vlan-edit" data-row="${meta.row}"><i class="fa fa-pencil-square-o"></i>Edit</a>`
                        + `<a class="i1g-link i1g-danger i1g-vlan-delete" data-row="${meta.row}"><i class="fa fa-trash"></i>Delete</a>`
                }
            ],
            order: [[0, "asc"]],
            lengthMenu: [10, 25, 50, 100],
            language: { emptyTable: "No IGMP snooping VLANs" }
        }),
        static: $('#i1gStaticTable').DataTable({
            data: [],
            columns: [
                { data: "vlan_id", render: d => i1gEsc(d) },
                { data: "multicast_ip", render: d => i1gEsc(d) },
                { data: "port", render: d => i1gEsc(d) },
                {
                    data: null, orderable: false, searchable: false,
                    render: (r, t, full, meta) => `<a class="i1g-link i1g-danger i1g-static-delete" data-row="${meta.row}"><i class="fa fa-trash"></i>Delete</a>`
                }
            ],
            order: [[0, "asc"]],
            lengthMenu: [10, 25, 50, 100],
            language: { emptyTable: "No static multicast addresses" }
        }),
        multicast: $('#i1gMulticastTable').DataTable({
            data: [],
            columns: [
                { data: "vlan_id", render: d => i1gEsc(d) },
                { data: "group", render: d => i1gEsc(d) },
                { data: "type", render: d => i1gEsc(d) },
                { data: "port", render: d => i1gEsc(d) }
            ],
            order: [[0, "asc"]],
            lengthMenu: [10, 25, 50, 100],
            language: { emptyTable: "No multicast groups" }
        })
    };

    function i1gRender(section, data) {
        if (section === 'config') {
            document.getElementById('i1g_igmp_snooping').value = data?.igmp_snooping || 'Disable';
            document.getElementById('i1g_dlf').value = data?.destination_looking_up_failure || 'Transfer Unknown';
            document.getElementById('i1g_auto_query').value = data?.enable_auto_query || 'Disable';
            return;
        }
        if (section === 'statistics') {
            document.getElementById('i1g_stats_body').innerHTML = (data || []).length
                ? data.map(s => `<tr><td>${i1gEsc(s.name)}</td><td style="text-align:right;">${i1gEsc(s.value)}</td></tr>`).join('')
                : '<tr><td class="text-muted">No statistics</td></tr>';
            return;
        }
        i1gTables[section].options.data = data || [];
        i1gTables[section].ajax.reload(null, false);
    }

    // Saved result first (instant), then a live read from the switch.
    function i1gLoad(section, liveOnly) {
        i1gLoaded[section] = true;
        const live = () => {
            i1gStatus(section, '<i class="fa fa-spinner fa-spin"></i> reading from device...');
            return $.ajax({ url: I1G_API + "show/" + section + "/" + I1G_DEVICE_IP, headers: I1G_HEADERS })
                .done(res => { i1gError(section, ''); i1gRender(section, res.data); i1gStatus(section, 'live at ' + i1gTime(res.updated_at)); })
                .fail(xhr => { i1gStatus(section, ''); i1gError(section, i1gErrorMessage(xhr, 'Failed to read from the device')); });
        };
        if (liveOnly) return live();

        return $.ajax({ url: I1G_API + "show/" + section + "/" + I1G_DEVICE_IP + "?cached=1", headers: I1G_HEADERS })
            .then(res => { i1gRender(section, res.data); i1gStatus(section, 'saved ' + i1gTime(res.updated_at)); return live(); }, () => live());
    }

    function i1gPost(payload, btn, onDone, onError) {
        const $btn = $(btn);
        const label = $btn.html();
        $btn.prop('disabled', true);
        if ($btn.find('.spinner-border').length) $btn.find('.spinner-border').show();
        else $btn.html('<i class="fa fa-spinner fa-spin"></i> Working...');
        const done = () => {
            $btn.prop('disabled', false);
            if ($btn.find('.spinner-border').length) $btn.find('.spinner-border').hide(); else $btn.html(label);
        };

        $.ajax({
            url: I1G_API + "set/" + I1G_DEVICE_IP,
            method: "POST",
            headers: I1G_HEADERS,
            contentType: "application/json",
            data: JSON.stringify(payload),
            success: function (res) {
                done();
                if (res.data) {
                    i1gRender(res.section, res.data);
                    i1gStatus(res.section, 'live at ' + new Date().toLocaleTimeString());
                } else if (res.section) {
                    i1gLoad(res.section, true);
                }
                alert(res.message || 'Saved');
                if (onDone) onDone(res);
            },
            error: function (xhr) {
                done();
                const message = i1gErrorMessage(xhr, 'Request failed');
                if (onError) onError(message); else alert(message);
            }
        });
    }

    /* ---------------- config ---------------- */

    $('#i1g_config_save').on('click', function () {
        const payload = {
            action: 'config',
            igmp_snooping: document.getElementById('i1g_igmp_snooping').value,
            destination_looking_up_failure: document.getElementById('i1g_dlf').value,
            enable_auto_query: document.getElementById('i1g_auto_query').value
        };
        if (payload.igmp_snooping === 'Disable' && !confirm('Disable IGMP snooping on this switch?')) return;
        i1gError('config', '');
        i1gPost(payload, this, null, message => i1gError('config', message));
    });

    /* ---------------- VLAN list ---------------- */

    // VLAN IDs for the "New" form: the switch's VLAN list (saved by the VLAN page).
    $.ajax({ url: "/api/v0/vlan/100g/show/" + I1G_DEVICE_IP + "?cached=1", headers: I1G_HEADERS })
        .done(res => { i1gKnownVlans = (res.data?.vlans || []).map(v => Number(v.vlan_id)); });

    function i1gVlanFields() {
        $('.i1g-vlan-on').toggle(document.getElementById('i1g_vlan_status').value === 'Enable');
        document.getElementById('i1g_vlan_other_wrap').style.display = document.getElementById('i1g_vlan_id').value === 'other' ? 'block' : 'none';
    }
    $('#i1g_vlan_status, #i1g_vlan_id').on('change', i1gVlanFields);

    function i1gOpenVlan(row) {
        i1gEditVlan = row;
        const select = document.getElementById('i1g_vlan_id');
        if (row) {
            select.innerHTML = `<option value="${Number(row.vlan_id)}">VLAN ${Number(row.vlan_id)}</option>`;
            select.disabled = true;
        } else {
            const existing = i1gTables.vlans.rows().data().map(r => Number(r.vlan_id));
            const ids = i1gKnownVlans.filter(id => existing.indexOf(id) === -1).sort((a, b) => a - b);
            select.innerHTML = ids.map(id => `<option value="${id}">VLAN ${id}</option>`).join('') + '<option value="other">Other...</option>';
            select.disabled = false;
        }
        document.getElementById('i1g_vlan_title').textContent = row ? 'Edit IGMP Snooping VLAN ' + row.vlan_id : 'New IGMP Snooping VLAN';
        document.getElementById('i1g_vlan_other').value = '';
        document.getElementById('i1g_vlan_status').value = row ? row.status : 'Enable';
        document.getElementById('i1g_vlan_leave').value = row ? row.immediate_leave : 'Disable';
        const ticked = row ? row.router_ports : [];
        document.getElementById('i1g_vlan_ports').innerHTML = I1G_PORTS.map(p =>
            `<label><input type="checkbox" value="${i1gEsc(p)}" ${ticked.indexOf(p) !== -1 ? 'checked' : ''}> ${i1gEsc(p)}</label>`).join('');
        i1gVlanFields();
        i1gShow('i1g_vlan_error', '');
        $('#i1gVlanModal').modal('show');
    }

    $('#i1gAddVlan').on('click', () => i1gOpenVlan(null));
    $('#i1gVlanTable tbody').on('click', '.i1g-vlan-edit', function () {
        i1gOpenVlan(i1gTables.vlans.row($(this).data('row')).data());
    });
    $('#i1gVlanTable tbody').on('click', '.i1g-vlan-delete', function () {
        const row = i1gTables.vlans.row($(this).data('row')).data();
        if (!confirm(`Remove IGMP snooping configuration from VLAN ${row.vlan_id}?`)) return;
        i1gPost({ action: 'vlan_delete', vlan_id: row.vlan_id }, this);
    });

    $('#i1g_vlan_save').on('click', function () {
        const selected = document.getElementById('i1g_vlan_id').value;
        const vlanId = Number(selected === 'other' ? document.getElementById('i1g_vlan_other').value : selected);
        if (!(vlanId >= 1 && vlanId <= 4094)) return i1gShow('i1g_vlan_error', 'VLAN ID must be 1-4094.');

        const payload = {
            action: i1gEditVlan ? 'vlan_edit' : 'vlan_set',
            vlan_id: vlanId,
            status_snooping_vlan: document.getElementById('i1g_vlan_status').value
        };
        if (payload.status_snooping_vlan === 'Enable') {
            payload.immediate_leave = document.getElementById('i1g_vlan_leave').value;
            payload.member_ports = $('#i1g_vlan_ports input:checked').map(function () { return this.value; }).get();
        }
        i1gShow('i1g_vlan_error', '');
        i1gPost(payload, this, () => $('#i1gVlanModal').modal('hide'), message => i1gShow('i1g_vlan_error', message));
    });

    /* ---------------- static multicast ---------------- */

    $('#i1gAddStatic').on('click', function () {
        document.getElementById('i1g_static_port').innerHTML = I1G_PORTS.map(p => `<option value="${i1gEsc(p)}">${i1gEsc(p)}</option>`).join('');
        document.getElementById('i1g_static_vlan').value = '';
        document.getElementById('i1g_static_ip').value = '';
        i1gShow('i1g_static_error', '');
        $('#i1gStaticModal').modal('show');
    });

    $('#i1g_static_save').on('click', function () {
        const payload = {
            action: 'static_set',
            vlan_id: document.getElementById('i1g_static_vlan').value.trim(),
            multicast_ip_address: document.getElementById('i1g_static_ip').value.trim(),
            assignment_port: document.getElementById('i1g_static_port').value
        };
        if (!(Number(payload.vlan_id) >= 1 && Number(payload.vlan_id) <= 4094)) return i1gShow('i1g_static_error', 'VLAN ID must be 1-4094.');
        const first = Number(payload.multicast_ip_address.split('.')[0]);
        if (!/^\d{1,3}(\.\d{1,3}){3}$/.test(payload.multicast_ip_address) || first < 224 || first > 239) {
            return i1gShow('i1g_static_error', 'Enter a multicast IPv4 address (224.0.1.0 - 239.255.255.255).');
        }
        i1gShow('i1g_static_error', '');
        i1gPost(payload, this, () => $('#i1gStaticModal').modal('hide'), message => i1gShow('i1g_static_error', message));
    });

    $('#i1gStaticTable tbody').on('click', '.i1g-static-delete', function () {
        const row = i1gTables.static.row($(this).data('row')).data();
        if (!confirm(`Remove ${row.multicast_ip} on ${row.port} from VLAN ${row.vlan_id}?`)) return;
        i1gPost({ action: 'static_delete', vlan_id: row.vlan_id, multicast_ip_address: row.multicast_ip, assignment_port: row.port }, this);
    });

    i1gOpenPane('config');
</script>
