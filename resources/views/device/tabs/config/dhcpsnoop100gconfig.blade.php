{{-- DHCP snooping for 100G V1 switches (playbooks/dhcp_snooping/switchv1alphabridge/100g). Included from dhcpsnoopingconfig.blade.php. --}}
<style>
    .s1g-page .spinner-border {
        width: 14px;
        height: 14px;
        border: 2px solid #fff;
        border-right-color: transparent;
        border-radius: 50%;
        display: inline-block;
        vertical-align: middle;
        animation: s1g-spin 0.75s linear infinite;
    }

    @keyframes s1g-spin {
        100% { transform: rotate(360deg); }
    }

    .s1g-page {
        margin-top: 20px;
        background: #fff;
        padding: 0 14px 14px;
    }

    .s1g-tabs {
        border-bottom: 1px solid #e4e7ed;
        margin-bottom: 14px;
        padding: 0;
        list-style: none;
        display: flex;
        flex-wrap: wrap;
    }

    .s1g-tabs li a {
        display: block;
        padding: 12px 18px 10px;
        color: #303133;
        font-size: 14px;
        border-bottom: 2px solid transparent;
        margin-bottom: -1px;
        text-decoration: none;
        cursor: pointer;
    }

    .s1g-tabs li:first-child a {
        padding-left: 0;
    }

    .s1g-tabs li.active a,
    .s1g-tabs li a:hover {
        color: #409eff;
    }

    .s1g-tabs li.active a {
        border-bottom-color: #409eff;
    }

    .s1g-pane {
        display: none;
    }

    .s1g-pane.active {
        display: block;
    }

    .s1g-card {
        border: 1px solid #ebeef5;
        border-radius: 4px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
        padding: 14px 14px 16px;
        margin-bottom: 14px;
        background: #fff;
    }

    .s1g-card-title {
        font-weight: 600;
        font-size: 14px;
        border-left: 3px solid #409eff;
        padding-left: 7px;
        margin-bottom: 16px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .s1g-card-title .s1g-status {
        font-weight: normal;
        font-size: 12px;
        color: #909399;
    }

    .s1g-card-title .s1g-refresh {
        margin-left: auto;
    }

    .s1g-form-row {
        display: flex;
        align-items: center;
        margin-bottom: 16px;
        flex-wrap: wrap;
    }

    .s1g-form-row > label {
        width: 290px;
        font-weight: normal;
        color: #606266;
        margin: 0;
    }

    .s1g-form-row .form-control {
        width: 200px;
    }

    .s1g-form-row .s1g-hint {
        margin-left: 10px;
        color: #909399;
        font-size: 12px;
    }

    .s1g-btn {
        background: #409eff;
        border-color: #409eff;
        color: #fff;
        font-size: 12px;
    }

    .s1g-btn:hover,
    .s1g-btn:focus {
        background: #66b1ff;
        border-color: #66b1ff;
        color: #fff;
    }

    .s1g-btn[disabled] {
        background: #a0cfff;
        border-color: #a0cfff;
    }

    .s1g-submit {
        margin-left: 290px;
    }

    .s1g-toolbar {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .s1g-toolbar label {
        font-weight: normal;
        margin: 0;
        color: #606266;
        cursor: pointer;
    }

    .s1g-page .table-responsive {
        margin-top: 10px;
        border: none;
    }

    .s1g-trust {
        color: #67c23a;
    }

    .s1g-distrust {
        color: #909399;
    }
</style>

@include('device.tabs.datatablepath.offline-datatable')

<div class="container-fluid s1g-page">

    <ul class="s1g-tabs">
        <li class="active"><a data-pane="global">DHCP Snooping Global Config</a></li>
        <li><a data-pane="vlan">VLAN Config</a></li>
        <li><a data-pane="ports">Interface Config</a></li>
        <li><a data-pane="bindings">Interface Binding List</a></li>
    </ul>

    {{-- ============ Global ============ --}}
    <div class="s1g-pane active" id="s1g_pane_global">
        <div class="s1g-card">
            <div class="s1g-card-title">
                DHCP Snooping Global Config <span class="s1g-status" data-section="global"></span>
                <button type="button" class="btn btn-xs s1g-btn s1g-refresh" title="Refresh" onclick="s1gLoad('global', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <form onsubmit="return false;">
                <div class="s1g-form-row">
                    <label for="s1g_dhcp_snooping">DHCP Snooping Global Config</label>
                    <select id="s1g_dhcp_snooping" class="form-control">
                        <option value="Enable">Enable</option>
                        <option value="Disable">Disable</option>
                    </select>
                </div>
                <div class="s1g-form-row">
                    <label for="s1g_filter_upper">Filter Packet Port From Upper Interface</label>
                    <select id="s1g_filter_upper" class="form-control">
                        <option value="Enable">Enable</option>
                        <option value="Disable">Disable</option>
                    </select>
                </div>
                <button type="button" id="s1g_global_save" class="btn s1g-btn s1g-submit">
                    <span class="spinner-border" style="display:none;"></span> Submit
                </button>
            </form>
            <div class="text-danger s1g-error" data-section="global" style="display:none; margin-top:10px;"></div>
        </div>
    </div>

    {{-- ============ VLAN ============ --}}
    <div class="s1g-pane" id="s1g_pane_vlan">
        <div class="s1g-card">
            <div class="s1g-card-title">
                DHCP Snooping VLAN Config <span class="s1g-status" data-section="vlan"></span>
                <button type="button" class="btn btn-xs s1g-btn s1g-refresh" title="Refresh" onclick="s1gLoad('vlan', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <form onsubmit="return false;">
                @foreach (['dhcp_snooping_vlan' => 'Enable DHCP Snooping VLAN', 'dynamic_arp_inspection_vlan' => 'Enable Dynamic ARP Inspection VLAN', 'verify_source_vlan' => 'Enable Verify Source VLAN'] as $field => $label)
                    <div class="s1g-form-row">
                        <label for="s1g_{{ $field }}">{{ $label }}</label>
                        <input type="text" id="s1g_{{ $field }}" class="form-control" placeholder="e.g. 12,15 or 12-15">
                        <span class="s1g-hint">empty = none</span>
                    </div>
                @endforeach
                <button type="button" id="s1g_vlan_save" class="btn s1g-btn s1g-submit">
                    <span class="spinner-border" style="display:none;"></span> Submit
                </button>
            </form>
            <div class="text-danger s1g-error" data-section="vlan" style="display:none; margin-top:10px;"></div>
        </div>
    </div>

    {{-- ============ Interface Config ============ --}}
    <div class="s1g-pane" id="s1g_pane_ports">
        <div class="s1g-card">
            <div class="s1g-card-title">
                DHCP Snooping Interface Config <span class="s1g-status" data-section="ports"></span>
                <button type="button" class="btn btn-xs s1g-btn s1g-refresh" title="Refresh" onclick="s1gLoad('ports', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <div class="s1g-toolbar">
                <button type="button" class="btn s1g-btn" id="s1gEditPorts" disabled><i class="fa fa-pencil"></i> Edit selected (<span id="s1g_ports_count">0</span>)</button>
                <label><input type="checkbox" class="s1g-all" data-table="ports"> Select all</label>
            </div>
            <div class="text-danger s1g-error" data-section="ports" style="display:none; margin-top:10px;"></div>
            <div class="table-responsive">
                <table id="s1gPortTable" class="table table-hover table-condensed" style="width:100%;">
                    <thead>
                        <tr>
                            <th width="40"></th>
                            <th>Port</th>
                            <th>DHCP Trust Port</th>
                            <th>ARP Inspection Trust Port</th>
                            <th>IP Source Trust Port</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    {{-- ============ Interface Binding List ============ --}}
    <div class="s1g-pane" id="s1g_pane_bindings">
        <div class="s1g-card">
            <div class="s1g-card-title">
                Interface Binding List <span class="s1g-status" data-section="bindings"></span>
                <button type="button" class="btn btn-xs s1g-btn s1g-refresh" title="Refresh" onclick="s1gLoad('bindings', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <div class="s1g-toolbar">
                <div class="btn-group">
                    <button type="button" class="btn s1g-btn" id="s1gAddBinding"><i class="fa fa-plus"></i> New</button>
                    <button type="button" class="btn s1g-btn" id="s1gDeleteBindings" disabled>
                        <span class="spinner-border" style="display:none;"></span> <i class="fa fa-times"></i> Delete
                    </button>
                </div>
                <label><input type="checkbox" class="s1g-all" data-table="bindings"> Select all</label>
            </div>
            <div class="text-danger s1g-error" data-section="bindings" style="display:none; margin-top:10px;"></div>
            <div class="table-responsive">
                <table id="s1gBindTable" class="table table-hover table-condensed" style="width:100%;">
                    <thead>
                        <tr>
                            <th width="40"></th>
                            <th>MAC Address</th>
                            <th>IP Address</th>
                            <th>Interface Name</th>
                            <th>Vlan ID</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Interface trust modal -->
<div id="s1gPortModal" class="modal fade" tabindex="-1" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">Edit Interface Trust</h4>
            </div>
            <div class="modal-body">
                <p class="text-muted" id="s1g_port_list" style="word-break:break-all;"></p>
                <form class="form-horizontal" onsubmit="return false;">
                    @foreach (['dhcp_trust_port' => 'DHCP Trust Port', 'arp_inspection_trust_port' => 'ARP Inspection Trust Port', 'ip_source_trust_port' => 'IP Source Trust Port'] as $field => $label)
                        <div class="form-group">
                            <label class="col-sm-5 control-label">{{ $label }}</label>
                            <div class="col-sm-5">
                                <select id="s1g_{{ $field }}" class="form-control">
                                    <option value="Trust">Trust</option>
                                    <option value="Distrust">Distrust</option>
                                </select>
                            </div>
                        </div>
                    @endforeach
                    <div id="s1g_port_error" class="text-danger" style="display:none;"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-default" data-dismiss="modal">Close</button>
                <button id="s1g_port_save" class="btn s1g-btn"><span class="spinner-border" style="display:none;"></span> Submit</button>
            </div>
        </div>
    </div>
</div>

<!-- Binding modal -->
<div id="s1gBindModal" class="modal fade" tabindex="-1" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">New Interface Binding</h4>
            </div>
            <div class="modal-body">
                <form class="form-horizontal" onsubmit="return false;">
                    <div class="form-group">
                        <label class="col-sm-4 control-label">MAC Address*</label>
                        <div class="col-sm-7"><input type="text" id="s1g_bind_mac" class="form-control" placeholder="60:dd:8e:1c:3d:d3"></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">IP Address*</label>
                        <div class="col-sm-7"><input type="text" id="s1g_bind_ip" class="form-control" placeholder="192.168.200.34"></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Interface Name*</label>
                        <div class="col-sm-7"><select id="s1g_bind_interface" class="form-control"></select></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Vlan ID*</label>
                        <div class="col-sm-7"><input type="number" id="s1g_bind_vlan" class="form-control" min="1" max="4094" placeholder="1-4094"></div>
                    </div>
                    <div id="s1g_bind_error" class="text-danger" style="display:none;"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-default" data-dismiss="modal">Close</button>
                <button id="s1g_bind_save" class="btn s1g-btn"><span class="spinner-border" style="display:none;"></span> Submit</button>
            </div>
        </div>
    </div>
</div>

<script>
    const S1G_DEVICE_IP = @json($device->hostname);
    const S1G_API = "/api/v0/dhcpsnooping/100g/";
    const S1G_HEADERS = { "Authorization": "Bearer " + @json($data['api_token']), "Accept": "application/json" };
    // Port names for the binding form until the Interface Config tab has been read.
    const S1G_PORTS = @json(\App\Services\DeviceCapabilities::forHostname($device->hostname)['ports'] ?? []);

    var s1gLoaded = {};
    var s1gSelected = { ports: new Set(), bindings: new Set() };

    function s1gEsc(value) {
        return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    }

    function s1gErrorMessage(xhr, fallback) {
        const errors = xhr.responseJSON?.errors;
        if (errors) {
            const first = Object.values(errors)[0];
            if (first && first.length) return first[0];
        }
        return xhr.responseJSON?.message || fallback;
    }

    function s1gError(section, message) {
        const box = document.querySelector(`.s1g-error[data-section="${section}"]`);
        box.textContent = message || '';
        box.style.display = message ? 'block' : 'none';
    }

    function s1gShow(id, message) {
        const box = document.getElementById(id);
        box.textContent = message || '';
        box.style.display = message ? 'block' : 'none';
    }

    function s1gStatus(section, html) {
        document.querySelector(`.s1g-status[data-section="${section}"]`).innerHTML = html || '';
    }

    function s1gBusy(btn, busy) {
        $(btn).prop('disabled', busy).find('.spinner-border').toggle(busy);
    }

    function s1gTime(ts) {
        return ts ? new Date(ts * 1000).toLocaleTimeString() : '';
    }

    /* ---------------- inner tabs ---------------- */

    function s1gOpenPane(pane) {
        $('.s1g-tabs li').removeClass('active');
        $(`.s1g-tabs a[data-pane="${pane}"]`).parent().addClass('active');
        $('.s1g-pane').removeClass('active');
        $('#s1g_pane_' + pane).addClass('active');
        if (!s1gLoaded[pane]) s1gLoad(pane);
    }

    $('.s1g-tabs a').on('click', function () {
        s1gOpenPane(this.dataset.pane);
    });

    /* ---------------- tables ---------------- */

    const s1gCheckbox = (table, meta) =>
        `<input type="checkbox" class="s1g-row" data-table="${table}" data-row="${meta.row}" ${s1gSelected[table].has(meta.row) ? 'checked' : ''}>`;
    const s1gTrust = d => `<span class="${d === 'Trust' ? 's1g-trust' : 's1g-distrust'}">${s1gEsc(d)}</span>`;

    var s1gTables = {
        ports: $('#s1gPortTable').DataTable({
            data: [],
            columns: [
                { data: null, orderable: false, searchable: false, render: (r, t, full, meta) => s1gCheckbox('ports', meta) },
                { data: "port", render: d => s1gEsc(d) },
                { data: "dhcp", render: s1gTrust },
                { data: "arp", render: s1gTrust },
                { data: "ip_source", render: s1gTrust }
            ],
            order: [[1, "asc"]],
            lengthMenu: [10, 25, 50, 100],
            language: { emptyTable: "No interfaces" }
        }),
        bindings: $('#s1gBindTable').DataTable({
            data: [],
            columns: [
                { data: null, orderable: false, searchable: false, render: (r, t, full, meta) => s1gCheckbox('bindings', meta) },
                { data: "mac_address", render: d => s1gEsc(d) },
                { data: "ip_address", render: d => s1gEsc(d) },
                { data: "interface_name", render: d => s1gEsc(d) },
                { data: "vlan_id", render: d => s1gEsc(d) }
            ],
            order: [[3, "asc"]],
            lengthMenu: [10, 25, 50, 100],
            language: { emptyTable: "No DHCP snooping bindings" }
        })
    };

    function s1gSync(table) {
        const total = s1gTables[table].rows().data().length;
        const n = s1gSelected[table].size;
        $(`.s1g-all[data-table="${table}"]`).prop('checked', total > 0 && n === total);
        if (table === 'ports') {
            $('#s1gEditPorts').prop('disabled', n === 0);
            $('#s1g_ports_count').text(n);
        } else {
            $('#s1gDeleteBindings').prop('disabled', n === 0);
        }
    }

    // Bootgrid stops click propagation at the rows; change still bubbles.
    $('#s1gPortTable, #s1gBindTable').on('change', '.s1g-row', function () {
        const table = this.dataset.table;
        const i = Number(this.dataset.row);
        if (this.checked) s1gSelected[table].add(i); else s1gSelected[table].delete(i);
        s1gSync(table);
    });

    $('.s1g-all').on('change', function () {
        const table = this.dataset.table;
        s1gSelected[table].clear();
        if (this.checked) s1gTables[table].rows().data().forEach((r, i) => s1gSelected[table].add(i));
        s1gTables[table].rows().invalidate().draw(false);
        s1gSync(table);
    });

    function s1gRender(section, data) {
        if (section === 'global') {
            document.getElementById('s1g_dhcp_snooping').value = data?.dhcp_snooping || 'Disable';
            document.getElementById('s1g_filter_upper').value = data?.filter_upper_interface || 'Disable';
            return;
        }
        if (section === 'vlan') {
            ['dhcp_snooping_vlan', 'dynamic_arp_inspection_vlan', 'verify_source_vlan']
                .forEach(f => document.getElementById('s1g_' + f).value = data?.[f] || '');
            return;
        }
        s1gSelected[section].clear();
        s1gTables[section].options.data = data || [];
        s1gTables[section].ajax.reload(null, false);
        s1gSync(section);
    }

    // Saved result first (instant), then a live read from the switch.
    function s1gLoad(section, liveOnly) {
        s1gLoaded[section] = true;
        const live = () => {
            s1gStatus(section, '<i class="fa fa-spinner fa-spin"></i> reading from device...');
            return $.ajax({ url: S1G_API + "show/" + section + "/" + S1G_DEVICE_IP, headers: S1G_HEADERS })
                .done(res => { s1gError(section, ''); s1gRender(section, res.data); s1gStatus(section, 'live at ' + s1gTime(res.updated_at)); })
                .fail(xhr => { s1gStatus(section, ''); s1gError(section, s1gErrorMessage(xhr, 'Failed to read from the device')); });
        };
        if (liveOnly) return live();

        return $.ajax({ url: S1G_API + "show/" + section + "/" + S1G_DEVICE_IP + "?cached=1", headers: S1G_HEADERS })
            .then(res => { s1gRender(section, res.data); s1gStatus(section, 'saved ' + s1gTime(res.updated_at)); return live(); }, () => live());
    }

    function s1gPost(payload, btn, onDone, onError) {
        s1gBusy(btn, true);

        $.ajax({
            url: S1G_API + "set/" + S1G_DEVICE_IP,
            method: "POST",
            headers: S1G_HEADERS,
            contentType: "application/json",
            data: JSON.stringify(payload),
            success: function (res) {
                s1gBusy(btn, false);
                if (res.data) {
                    s1gRender(res.section, res.data);
                    s1gStatus(res.section, 'live at ' + new Date().toLocaleTimeString());
                } else if (res.section) {
                    s1gLoad(res.section, true);
                }
                alert(res.message || 'Saved');
                if (onDone) onDone(res);
            },
            error: function (xhr) {
                s1gBusy(btn, false);
                const message = s1gErrorMessage(xhr, 'Request failed');
                if (onError) onError(message); else alert(message);
            }
        });
    }

    /* ---------------- global ---------------- */

    $('#s1g_global_save').on('click', function () {
        const payload = {
            action: 'global',
            dhcp_snooping: document.getElementById('s1g_dhcp_snooping').value,
            filter_upper_interface: document.getElementById('s1g_filter_upper').value
        };
        if (payload.dhcp_snooping === 'Disable' && !confirm('Disable DHCP snooping on this switch?')) return;
        s1gError('global', '');
        s1gPost(payload, this, null, message => s1gError('global', message));
    });

    /* ---------------- VLAN ---------------- */

    $('#s1g_vlan_save').on('click', function () {
        const payload = { action: 'vlan' };
        for (const f of ['dhcp_snooping_vlan', 'dynamic_arp_inspection_vlan', 'verify_source_vlan']) {
            const v = document.getElementById('s1g_' + f).value.replace(/\s+/g, '');
            if (v && !/^\d{1,4}(-\d{1,4})?(,\d{1,4}(-\d{1,4})?)*$/.test(v)) {
                s1gError('vlan', 'VLANs as 12, 12,15 or 12-15 (1-4094).');
                return;
            }
            payload[f] = v;
        }
        const cleared = ['dhcp_snooping_vlan', 'dynamic_arp_inspection_vlan', 'verify_source_vlan'].filter(f => !payload[f]).length;
        if (cleared && !confirm('Empty fields remove all VLANs from that setting. Continue?')) return;
        s1gError('vlan', '');
        s1gPost(payload, this, null, message => s1gError('vlan', message));
    });

    /* ---------------- interface trust ---------------- */

    $('#s1gEditPorts').on('click', function () {
        const rows = s1gTables.ports.rows().data();
        const picked = Array.from(s1gSelected.ports).map(i => rows[i]).filter(Boolean);
        if (!picked.length) return;
        // Start from the first selected port's settings.
        document.getElementById('s1g_dhcp_trust_port').value = picked[0].dhcp;
        document.getElementById('s1g_arp_inspection_trust_port').value = picked[0].arp;
        document.getElementById('s1g_ip_source_trust_port').value = picked[0].ip_source;
        document.getElementById('s1g_port_list').textContent = picked.length + ' port(s): ' + picked.map(p => p.port).join(', ');
        s1gShow('s1g_port_error', '');
        $('#s1gPortModal').modal('show');
    });

    $('#s1g_port_save').on('click', function () {
        const rows = s1gTables.ports.rows().data();
        const payload = {
            action: 'ports',
            ports: Array.from(s1gSelected.ports).map(i => rows[i]?.port).filter(Boolean),
            dhcp_trust_port: document.getElementById('s1g_dhcp_trust_port').value,
            arp_inspection_trust_port: document.getElementById('s1g_arp_inspection_trust_port').value,
            ip_source_trust_port: document.getElementById('s1g_ip_source_trust_port').value
        };
        s1gShow('s1g_port_error', '');
        s1gPost(payload, this, () => $('#s1gPortModal').modal('hide'), message => s1gShow('s1g_port_error', message));
    });

    /* ---------------- bindings ---------------- */

    $('#s1gAddBinding').on('click', function () {
        const fromTable = s1gTables.ports.rows().data().map(p => p.port);
        const ports = fromTable.length ? fromTable : S1G_PORTS;
        document.getElementById('s1g_bind_interface').innerHTML = ports.map(p => `<option value="${s1gEsc(p)}">${s1gEsc(p)}</option>`).join('');
        ['s1g_bind_mac', 's1g_bind_ip', 's1g_bind_vlan'].forEach(id => document.getElementById(id).value = '');
        s1gShow('s1g_bind_error', '');
        $('#s1gBindModal').modal('show');
    });

    $('#s1g_bind_save').on('click', function () {
        const payload = {
            action: 'binding_set',
            mac_address: document.getElementById('s1g_bind_mac').value.trim(),
            ip_address: document.getElementById('s1g_bind_ip').value.trim(),
            interface_name: document.getElementById('s1g_bind_interface').value,
            vlan_id: document.getElementById('s1g_bind_vlan').value.trim()
        };
        if (!/^([0-9A-Fa-f]{2}[:-]){5}[0-9A-Fa-f]{2}$/.test(payload.mac_address)) return s1gShow('s1g_bind_error', 'MAC address like 60:dd:8e:1c:3d:d3');
        if (!/^\d{1,3}(\.\d{1,3}){3}$/.test(payload.ip_address)) return s1gShow('s1g_bind_error', 'Enter a valid IPv4 address.');
        if (!(Number(payload.vlan_id) >= 1 && Number(payload.vlan_id) <= 4094)) return s1gShow('s1g_bind_error', 'Vlan ID must be 1-4094.');
        s1gShow('s1g_bind_error', '');
        s1gPost(payload, this, () => $('#s1gBindModal').modal('hide'), message => s1gShow('s1g_bind_error', message));
    });

    $('#s1gDeleteBindings').on('click', function () {
        const rows = s1gTables.bindings.rows().data();
        const items = Array.from(s1gSelected.bindings).map(i => rows[i]).filter(Boolean);
        if (!items.length || !confirm(`Delete ${items.length} binding(s)?\n\n` + items.map(b => `${b.mac_address}  ${b.ip_address}  VLAN ${b.vlan_id}`).join('\n'))) return;
        s1gPost({ action: 'binding_delete', bindings: items.map(b => ({ mac_address: b.mac_address, ip_address: b.ip_address, vlan_id: b.vlan_id })) }, this);
    });

    s1gOpenPane('global');
</script>
