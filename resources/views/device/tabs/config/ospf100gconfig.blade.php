{{-- OSPF for 100G V1 switches (playbooks/ospf/switchv1alphabridge/100g). L3 Configuration tab "OSPF". --}}
<style>
    .o1g-page .spinner-border {
        width: 14px;
        height: 14px;
        border: 2px solid #fff;
        border-right-color: transparent;
        border-radius: 50%;
        display: inline-block;
        vertical-align: middle;
        animation: o1g-spin 0.75s linear infinite;
    }

    @keyframes o1g-spin {
        100% { transform: rotate(360deg); }
    }

    .o1g-page {
        margin-top: 20px;
        background: #fff;
        padding: 0 14px 14px;
    }

    .o1g-tabs {
        border-bottom: 1px solid #e4e7ed;
        margin-bottom: 14px;
        padding: 0;
        list-style: none;
        display: flex;
        flex-wrap: wrap;
    }

    .o1g-tabs li a {
        display: block;
        padding: 12px 18px 10px;
        color: #303133;
        font-size: 14px;
        border-bottom: 2px solid transparent;
        margin-bottom: -1px;
        text-decoration: none;
        cursor: pointer;
    }

    .o1g-tabs li:first-child a {
        padding-left: 0;
    }

    .o1g-tabs li.active a,
    .o1g-tabs li a:hover {
        color: #409eff;
    }

    .o1g-tabs li.active a {
        border-bottom-color: #409eff;
    }

    .o1g-pane {
        display: none;
    }

    .o1g-pane.active {
        display: block;
    }

    .o1g-card {
        border: 1px solid #ebeef5;
        border-radius: 4px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
        padding: 14px 14px 16px;
        margin-bottom: 14px;
        background: #fff;
    }

    .o1g-card-title {
        font-weight: 600;
        font-size: 14px;
        border-left: 3px solid #409eff;
        padding-left: 7px;
        margin-bottom: 16px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .o1g-card-title .o1g-status {
        font-weight: normal;
        font-size: 12px;
        color: #909399;
    }

    .o1g-card-title .o1g-refresh {
        margin-left: auto;
    }

    .o1g-toolbar {
        display: flex;
        gap: 8px;
        margin-bottom: 6px;
    }

    .o1g-btn {
        background: #409eff;
        border-color: #409eff;
        color: #fff;
        font-size: 12px;
    }

    .o1g-btn:hover,
    .o1g-btn:focus {
        background: #66b1ff;
        border-color: #66b1ff;
        color: #fff;
    }

    .o1g-btn[disabled] {
        background: #a0cfff;
        border-color: #a0cfff;
    }

    .o1g-btn-danger {
        background: #f56c6c;
        border-color: #f56c6c;
        color: #fff;
        font-size: 12px;
    }

    .o1g-btn-danger:hover,
    .o1g-btn-danger:focus {
        background: #f78989;
        border-color: #f78989;
        color: #fff;
    }

    .o1g-page .table-responsive {
        margin-top: 10px;
        border: none;
    }

    .o1g-link {
        color: #409eff;
        cursor: pointer;
        white-space: nowrap;
    }

    .o1g-rows {
        width: 100%;
        margin-bottom: 6px;
    }

    .o1g-rows th {
        font-weight: normal;
        color: #606266;
        padding: 0 4px 4px;
        font-size: 12px;
    }

    .o1g-rows td {
        padding: 0 4px 6px;
        vertical-align: middle;
    }

    .o1g-rows .form-control {
        height: 30px;
        padding: 4px 8px;
    }

    .o1g-remove {
        color: #f56c6c;
        cursor: pointer;
    }

    .o1g-redist td {
        padding: 0 6px 6px 0;
        vertical-align: middle;
    }

    .o1g-redist label {
        font-weight: normal;
        margin: 0;
        white-space: nowrap;
    }

    .o1g-redist .form-control {
        height: 30px;
        padding: 4px 8px;
    }
</style>

@include('device.tabs.datatablepath.offline-datatable')

<div class="container-fluid o1g-page">

    <ul class="o1g-tabs">
        <li class="active"><a data-pane="instances">OSPF Instances</a></li>
        <li><a data-pane="interfaces">OSPF Interfaces</a></li>
        <li><a data-pane="neighbors">OSPF Neighbors</a></li>
    </ul>

    {{-- ============ Instances ============ --}}
    <div class="o1g-pane active" id="o1g_pane_instances">
        <div class="o1g-card">
            <div class="o1g-card-title">
                OSPF Instances <span class="o1g-status" data-section="instances"></span>
                <button type="button" class="btn btn-xs o1g-btn o1g-refresh" title="Refresh" onclick="o1gLoad('instances', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <div class="o1g-toolbar">
                <button type="button" id="o1gNewInstance" class="btn btn-sm o1g-btn"><i class="fa fa-plus"></i> New</button>
                <button type="button" id="o1gDeleteInstances" class="btn btn-sm o1g-btn-danger" disabled><i class="fa fa-trash"></i> Delete</button>
                <label style="font-weight:normal;margin:6px 0 0 8px;"><input type="checkbox" id="o1gCheckAll"> Select all</label>
            </div>
            <div class="text-danger o1g-error" data-section="instances" style="display:none;"></div>
            <div class="table-responsive">
                <table id="o1gInstanceTable" class="table table-hover table-condensed" style="width:100%;">
                    <thead>
                        <tr>
                            <th width="40"></th>
                            <th>Instance ID</th>
                            <th>Router ID</th>
                            <th>VPN</th>
                            <th>Interfaces</th>
                            <th>Areas</th>
                            <th>Redistribute</th>
                            <th>Operation</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    {{-- ============ Interfaces ============ --}}
    <div class="o1g-pane" id="o1g_pane_interfaces">
        <div class="o1g-card">
            <div class="o1g-card-title">
                OSPF Interfaces <span class="o1g-status" data-section="interfaces"></span>
                <button type="button" class="btn btn-xs o1g-btn o1g-refresh" title="Refresh" onclick="o1gLoad('interfaces', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <div class="text-danger o1g-error" data-section="interfaces" style="display:none;"></div>
            <div class="table-responsive">
                <table id="o1gInterfaceTable" class="table table-hover table-condensed" style="width:100%;">
                    <thead>
                        <tr>
                            <th>Interface</th>
                            <th>Instance ID</th>
                            <th>Area</th>
                            <th>VPN</th>
                            <th>Priority</th>
                            <th>Network</th>
                            <th>Cost</th>
                            <th>MTU Ignore</th>
                            <th>Hello Interval</th>
                            <th>Dead Interval</th>
                            <th>Re-transmit Interval</th>
                            <th>Transmit Delay</th>
                            <th>Auth Type</th>
                            <th>Operation</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    {{-- ============ Neighbors ============ --}}
    <div class="o1g-pane" id="o1g_pane_neighbors">
        <div class="o1g-card">
            <div class="o1g-card-title">
                OSPF Neighbors <span class="o1g-status" data-section="neighbors"></span>
                <button type="button" class="btn btn-xs o1g-btn o1g-refresh" title="Refresh" onclick="o1gLoad('neighbors', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <div class="text-danger o1g-error" data-section="neighbors" style="display:none;"></div>
            <div class="table-responsive">
                <table id="o1gNeighborTable" class="table table-hover table-condensed" style="width:100%;">
                    <thead>
                        <tr>
                            <th>Neighbor ID</th>
                            <th>Instance ID</th>
                            <th>VPN</th>
                            <th>Priority</th>
                            <th>State</th>
                            <th>Dead Time(s)</th>
                            <th>Address</th>
                            <th>Interface</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</div>

<datalist id="o1gIfaceList"></datalist>

<!-- Instance modal -->
<div id="o1gInstanceModal" class="modal fade" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title" id="o1g_inst_title">New OSPF Instance</h4>
            </div>
            <div class="modal-body">
                <form class="form-horizontal" onsubmit="return false;">
                    <div class="form-group">
                        <label class="col-sm-3 control-label">Instance ID*</label>
                        <div class="col-sm-4"><input type="number" id="o1g_inst_id" class="form-control" min="1" max="65535" placeholder="1-65535"></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-3 control-label">Router ID</label>
                        <div class="col-sm-4"><input type="text" id="o1g_inst_rid" class="form-control" placeholder="e.g. 1.1.1.1"></div>
                        <div class="col-sm-5"><span class="help-block" style="margin:7px 0 0;">Empty = the switch chooses it.</span></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-3 control-label">VPN</label>
                        <div class="col-sm-4"><input type="text" id="o1g_inst_vpn" class="form-control" value="default"></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-3 control-label">Network Configure</label>
                        <div class="col-sm-9">
                            <table class="o1g-rows">
                                <thead>
                                    <tr><th>Interface</th><th>Area ID</th><th>Area Type</th><th>Area auth Type</th><th></th></tr>
                                </thead>
                                <tbody id="o1g_inst_rows"></tbody>
                            </table>
                            <a class="o1g-link" id="o1g_inst_addrow"><i class="fa fa-plus"></i> Add interface</a>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-3 control-label">Redistribute</label>
                        <div class="col-sm-9">
                            <table class="o1g-redist">
                                <thead class="o1g-metric">
                                    <tr><th></th><th style="font-weight:normal;color:#606266;font-size:12px;">Metric Type</th><th style="font-weight:normal;color:#606266;font-size:12px;">Metric Value</th></tr>
                                </thead>
                                <tbody id="o1g_inst_redist"></tbody>
                            </table>
                        </div>
                    </div>
                    <div id="o1g_inst_error" class="text-danger" style="display:none;"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-default" data-dismiss="modal">Close</button>
                <button id="o1g_inst_save" class="btn o1g-btn"><span class="spinner-border" style="display:none;"></span> Submit</button>
            </div>
        </div>
    </div>
</div>

<!-- Interface modal -->
<div id="o1gInterfaceModal" class="modal fade" tabindex="-1" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title" id="o1g_if_title">Edit OSPF Interface</h4>
            </div>
            <div class="modal-body">
                <form class="form-horizontal" onsubmit="return false;">
                    <div class="form-group">
                        <label class="col-sm-5 control-label">Interface / Instance / Area</label>
                        <div class="col-sm-7"><p class="form-control-static" id="o1g_if_fixed"></p></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-5 control-label">Cost</label>
                        <div class="col-sm-4"><input type="number" id="o1g_if_cost" class="form-control" min="1" max="65535" placeholder="Auto"></div>
                        <div class="col-sm-3"><span class="help-block" style="margin:7px 0 0;">1-65535</span></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-5 control-label">Priority*</label>
                        <div class="col-sm-4"><input type="number" id="o1g_if_priority" class="form-control" min="0" max="255"></div>
                        <div class="col-sm-3"><span class="help-block" style="margin:7px 0 0;">0-255</span></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-5 control-label">Network*</label>
                        <div class="col-sm-6">
                            <select id="o1g_if_network" class="form-control">
                                <option>Broadcast</option>
                                <option>Point-to-Point</option>
                                <option>Non-Broadcast</option>
                                <option>Point-to-Multipoint</option>
                                <option>Loopback</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-5 control-label">MTU Ignore*</label>
                        <div class="col-sm-4">
                            <select id="o1g_if_mtu" class="form-control">
                                <option value="No">No</option>
                                <option value="Yes">Yes</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-5 control-label">Re-transmit Interval*</label>
                        <div class="col-sm-4"><input type="number" id="o1g_if_retransmit" class="form-control" min="3" max="65535"></div>
                        <div class="col-sm-3"><span class="help-block" style="margin:7px 0 0;">3-65535 s</span></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-5 control-label">Transmit Delay*</label>
                        <div class="col-sm-4"><input type="number" id="o1g_if_delay" class="form-control" min="1" max="65535"></div>
                        <div class="col-sm-3"><span class="help-block" style="margin:7px 0 0;">1-65535 s</span></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-5 control-label">Hello Interval*</label>
                        <div class="col-sm-4"><input type="number" id="o1g_if_hello" class="form-control" min="1" max="65535"></div>
                        <div class="col-sm-3"><span class="help-block" style="margin:7px 0 0;">1-65535 s</span></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-5 control-label">Dead Interval*</label>
                        <div class="col-sm-4"><input type="number" id="o1g_if_dead" class="form-control" min="1" max="65535"></div>
                        <div class="col-sm-3"><span class="help-block" style="margin:7px 0 0;">&gt; Hello</span></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-5 control-label">Auth Type*</label>
                        <div class="col-sm-4">
                            <select id="o1g_if_auth" class="form-control">
                                <option>No Auth</option>
                                <option>Simple</option>
                                <option>MD5</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group o1g-md5">
                        <label class="col-sm-5 control-label">MD5 Auth ID / Key*</label>
                        <div class="col-sm-7">
                            <table class="o1g-rows">
                                <tbody id="o1g_if_keys"></tbody>
                            </table>
                            <a class="o1g-link" id="o1g_if_addkey"><i class="fa fa-plus"></i> Add key</a>
                            <span class="help-block">The switch does not show saved keys: enter every key again.</span>
                        </div>
                    </div>
                    <div id="o1g_if_error" class="text-danger" style="display:none;"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-default" data-dismiss="modal">Close</button>
                <button id="o1g_if_save" class="btn o1g-btn"><span class="spinner-border" style="display:none;"></span> Submit</button>
            </div>
        </div>
    </div>
</div>

<script>
    const O1G_DEVICE_IP = @json($device->hostname);
    const O1G_API = "/api/v0/l3/ospf100g/";
    const O1G_HEADERS = { "Authorization": "Bearer " + @json($data['api_token']), "Accept": "application/json" };
    const O1G_PROTOCOLS = [['connected', 'Connected'], ['static', 'Static'], ['rip', 'RIP'], ['bgp', 'BGP']];
    const O1G_AREA_TYPES = ['Default', 'Stub', 'Totally Stub', 'NSSA', 'Totally NSSA'];
    const O1G_AUTH_TYPES = ['No Auth', 'Simple', 'MD5'];

    var o1gLoaded = {};
    var o1gInterfaces = [];   // last OSPF interface list (for the instance Edit form)
    var o1gEditInstance = null;
    var o1gEditInterface = null;

    function o1gEsc(value) {
        return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    }

    function o1gErrorMessage(xhr, fallback) {
        const errors = xhr.responseJSON?.errors;
        if (errors) {
            const first = Object.values(errors)[0];
            if (first && first.length) return first[0];
        }
        return xhr.responseJSON?.message || fallback;
    }

    function o1gError(section, message) {
        const box = document.querySelector(`.o1g-error[data-section="${section}"]`);
        box.textContent = message || '';
        box.style.display = message ? 'block' : 'none';
    }

    function o1gShow(id, message) {
        const box = document.getElementById(id);
        box.textContent = message || '';
        box.style.display = message ? 'block' : 'none';
    }

    function o1gStatus(section, html) {
        document.querySelector(`.o1g-status[data-section="${section}"]`).innerHTML = html || '';
    }

    function o1gTime(ts) {
        return ts ? new Date(ts * 1000).toLocaleTimeString() : '';
    }

    const o1gIpv4 = v => /^(25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)(\.(25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)){3}$/.test(v);

    /* ---------------- inner tabs ---------------- */

    function o1gOpenPane(pane) {
        $('.o1g-tabs li').removeClass('active');
        $(`.o1g-tabs a[data-pane="${pane}"]`).parent().addClass('active');
        $('.o1g-pane').removeClass('active');
        $('#o1g_pane_' + pane).addClass('active');
        if (!o1gLoaded[pane]) o1gLoad(pane);
    }

    $('.o1g-tabs a').on('click', function () {
        o1gOpenPane(this.dataset.pane);
    });

    /* ---------------- tables ---------------- */

    const o1gDash = d => o1gEsc(d) || '-';

    var o1gTables = {
        instances: $('#o1gInstanceTable').DataTable({
            data: [],
            columns: [
                { data: "instance_id", orderable: false, render: d => `<input type="checkbox" class="o1g-row" value="${o1gEsc(d)}">` },
                { data: "instance_id", type: "num", render: d => o1gEsc(d) },
                { data: "router_id", render: o1gDash },
                { data: "vpn", render: o1gDash },
                { data: "interfaces", render: d => (d || []).map(o1gEsc).join(', ') || '-' },
                { data: "areas", render: d => (d || []).map(o1gEsc).join(', ') || '-' },
                { data: "redistribute", orderable: false, render: d => O1G_PROTOCOLS.filter(([k]) => d && d[k]).map(([, l]) => l).join(', ') || '-' },
                {
                    data: null,
                    orderable: false,
                    render: (r, t, full, meta) => `<a class="o1g-link o1g-inst-edit" data-row="${meta.row}"><i class="fa fa-pencil-square-o"></i> Edit</a>`
                }
            ],
            order: [[1, "asc"]],
            lengthMenu: [10, 25, 50, 100],
            language: { emptyTable: "No OSPF instances" }
        }),
        interfaces: $('#o1gInterfaceTable').DataTable({
            data: [],
            columns: [
                { data: "interface", render: d => o1gEsc(d) },
                { data: "instance_id", render: o1gDash },
                { data: "area", render: o1gDash },
                { data: "vpn", render: o1gDash },
                { data: "priority", render: o1gDash },
                { data: "network", render: o1gDash },
                { data: "cost", render: d => o1gEsc(d) || '<span class="text-muted">Auto</span>' },
                { data: "mtu_ignore", render: o1gDash },
                { data: "hello_interval", render: o1gDash },
                { data: "dead_interval", render: o1gDash },
                { data: "retransmit_interval", render: o1gDash },
                { data: "transmit_delay", render: o1gDash },
                { data: "auth_type", render: o1gDash },
                {
                    data: null,
                    orderable: false,
                    render: (r, t, full, meta) => `<a class="o1g-link o1g-if-edit" data-row="${meta.row}"><i class="fa fa-pencil-square-o"></i> Edit</a>`
                }
            ],
            order: [[0, "asc"]],
            lengthMenu: [10, 25, 50, 100],
            language: { emptyTable: "No OSPF interfaces" }
        }),
        neighbors: $('#o1gNeighborTable').DataTable({
            data: [],
            columns: [
                { data: "neighbor_id", render: o1gDash },
                { data: "instance_id", render: o1gDash },
                { data: "vpn", render: o1gDash },
                { data: "priority", render: o1gDash },
                { data: "state", render: o1gDash },
                { data: "dead_time", render: o1gDash },
                { data: "address", render: o1gDash },
                { data: "interface", render: o1gDash }
            ],
            order: [[0, "asc"]],
            lengthMenu: [10, 25, 50, 100],
            language: { emptyTable: "No OSPF neighbors" }
        })
    };

    function o1gCandidates(list) {
        if (!list) return;
        document.getElementById('o1gIfaceList').innerHTML = list.map(n => `<option value="${o1gEsc(n)}">`).join('');
    }

    function o1gRender(section, data) {
        if (section === 'interfaces') o1gInterfaces = data || [];
        o1gTables[section].options.data = data || [];
        o1gTables[section].ajax.reload(null, false);
        if (section === 'instances') {
            document.getElementById('o1gCheckAll').checked = false;
            o1gSelectionChanged();
        }
    }

    // Saved result first (instant), then a live read from the switch.
    function o1gLoad(section, liveOnly) {
        o1gLoaded[section] = true;
        const apply = res => { o1gRender(section, res.data); o1gCandidates(res.candidates); };
        const live = () => {
            o1gStatus(section, '<i class="fa fa-spinner fa-spin"></i> reading from device...');
            return $.ajax({ url: O1G_API + "show/" + section + "/" + O1G_DEVICE_IP, headers: O1G_HEADERS })
                .done(res => { o1gError(section, ''); apply(res); o1gStatus(section, 'live at ' + o1gTime(res.updated_at)); })
                .fail(xhr => { o1gStatus(section, ''); o1gError(section, o1gErrorMessage(xhr, 'Failed to read from the device')); });
        };
        if (liveOnly) return live();

        return $.ajax({ url: O1G_API + "show/" + section + "/" + O1G_DEVICE_IP + "?cached=1", headers: O1G_HEADERS })
            .then(res => { apply(res); o1gStatus(section, 'saved ' + o1gTime(res.updated_at)); return live(); }, () => live());
    }

    function o1gPost(payload, btn, onDone, onError) {
        const $btn = $(btn);
        const label = $btn.html();
        const spinner = $btn.find('.spinner-border').length > 0;
        $btn.prop('disabled', true);
        if (spinner) $btn.find('.spinner-border').show(); else $btn.html('<i class="fa fa-spinner fa-spin"></i> Working...');
        const done = () => {
            if (spinner) $btn.find('.spinner-border').hide(); else $btn.html(label);
            $btn.prop('disabled', false);
            o1gSelectionChanged();
        };

        $.ajax({
            url: O1G_API + "set/" + O1G_DEVICE_IP,
            method: "POST",
            headers: O1G_HEADERS,
            contentType: "application/json",
            data: JSON.stringify(payload),
            success: function (res) {
                done();
                const now = 'live at ' + new Date().toLocaleTimeString();
                ['instances', 'interfaces'].forEach(section => {
                    if (res[section]) { o1gRender(section, res[section]); o1gStatus(section, now); o1gLoaded[section] = true; }
                });
                o1gCandidates(res.candidates);
                alert(res.message || 'Saved');
                if (onDone) onDone(res);
            },
            error: function (xhr) {
                done();
                const message = o1gErrorMessage(xhr, 'Request failed');
                if (onError) onError(message); else alert(message);
            }
        });
    }

    /* ---------------- instances: select + delete ---------------- */

    function o1gSelected() {
        return $('#o1gInstanceTable .o1g-row:checked').map(function () { return this.value; }).get();
    }

    function o1gSelectionChanged() {
        document.getElementById('o1gDeleteInstances').disabled = o1gSelected().length === 0;
    }

    $('#o1gInstanceTable').on('change', '.o1g-row', o1gSelectionChanged);
    $('#o1gCheckAll').on('change', function () {
        $('#o1gInstanceTable .o1g-row').prop('checked', this.checked);
        o1gSelectionChanged();
    });

    $('#o1gDeleteInstances').on('click', function () {
        const ids = o1gSelected();
        if (!ids.length) return;
        const rows = o1gTables.instances.rows().data().filter(r => ids.indexOf(r.instance_id) !== -1);
        const bound = rows.flatMap(r => r.interfaces || []);
        let question = `Delete OSPF instance(s) ${ids.join(', ')}?`;
        if (bound.length) question += `\n\nOSPF is also removed from: ${bound.join(', ')}.`;
        if (!confirm(question)) return;
        o1gPost({ action: 'instance_delete', instance_ids: ids }, this);
    });

    /* ---------------- instance New / Edit ---------------- */

    function o1gOptions(list, selected) {
        return list.map(v => `<option${v === selected ? ' selected' : ''}>${o1gEsc(v)}</option>`).join('');
    }

    function o1gAddNetworkRow(row) {
        row = row || { interface: '', area_id: '0', area_type: 'Default', area_auth_type: 'No Auth' };
        $('#o1g_inst_rows').append(`<tr>
            <td><input type="text" class="form-control o1g-n-if" list="o1gIfaceList" placeholder="vlan100" value="${o1gEsc(row.interface)}"></td>
            <td><input type="text" class="form-control o1g-n-area" style="width:90px;" value="${o1gEsc(row.area_id)}"></td>
            <td><select class="form-control o1g-n-type">${o1gOptions(O1G_AREA_TYPES, row.area_type)}</select></td>
            <td><select class="form-control o1g-n-auth">${o1gOptions(O1G_AUTH_TYPES, row.area_auth_type)}</select></td>
            <td><i class="fa fa-times o1g-remove" title="Remove"></i></td>
        </tr>`);
    }

    $('#o1g_inst_addrow').on('click', () => o1gAddNetworkRow(null));
    $('#o1g_inst_rows').on('click', '.o1g-remove', function () { $(this).closest('tr').remove(); });

    function o1gOpenInstance(row) {
        o1gEditInstance = row;
        const edit = !!row;
        document.getElementById('o1g_inst_title').textContent = edit ? 'Edit OSPF Instance ' + row.instance_id : 'New OSPF Instance';
        const idInput = document.getElementById('o1g_inst_id');
        idInput.value = edit ? row.instance_id : '';
        idInput.readOnly = edit;
        document.getElementById('o1g_inst_rid').value = edit ? row.router_id : '';
        const vpn = document.getElementById('o1g_inst_vpn');
        vpn.value = edit ? (row.vpn || 'default') : 'default';
        vpn.readOnly = edit;

        // Network Configure: this instance's interfaces with their area and the area's type/auth.
        $('#o1g_inst_rows').empty();
        if (edit) {
            const settings = {};
            (row.area_settings || []).forEach(a => { settings[a.area_id] = a; });
            const bound = o1gInterfaces.filter(i => i.instance_id === row.instance_id);
            const list = bound.length ? bound.map(i => ({ interface: i.interface, area: i.area }))
                : (row.interfaces || []).map(name => ({ interface: name, area: (row.areas || [])[0] || '0' }));
            list.forEach(i => o1gAddNetworkRow({
                interface: i.interface,
                area_id: i.area,
                area_type: settings[i.area]?.area_type || 'Default',
                area_auth_type: settings[i.area]?.area_auth_type || 'No Auth'
            }));
        } else {
            o1gAddNetworkRow(null);
        }

        // Redistribute: metric type/value only in Edit (the switch applies them with the edit playbook).
        $('.o1g-metric').toggle(edit);
        document.getElementById('o1g_inst_redist').innerHTML = O1G_PROTOCOLS.map(([key, label]) => `<tr>
            <td style="width:230px;"><label><input type="checkbox" class="o1g-r-on" data-p="${key}" ${edit && row.redistribute?.[key] ? 'checked' : ''}> Redistribute ${label} routing</label></td>
            ${edit ? `<td><select class="form-control o1g-r-type" data-p="${key}" style="width:110px;">
                <option value="Default">Default</option><option value="1">Type 1</option><option value="2">Type 2</option></select></td>
              <td><input type="number" class="form-control o1g-r-metric" data-p="${key}" min="0" max="16777214" placeholder="Default" style="width:120px;"></td>` : ''}
        </tr>`).join('');

        o1gShow('o1g_inst_error', '');
        $('#o1gInstanceModal').modal('show');
    }

    $('#o1gNewInstance').on('click', () => o1gOpenInstance(null));
    $('#o1gInstanceTable tbody').on('click', '.o1g-inst-edit', function () {
        o1gOpenInstance(o1gTables.instances.row($(this).data('row')).data());
    });

    $('#o1g_inst_save').on('click', function () {
        const edit = !!o1gEditInstance;
        const id = document.getElementById('o1g_inst_id').value.trim();
        const rid = document.getElementById('o1g_inst_rid').value.trim();
        const vpn = document.getElementById('o1g_inst_vpn').value.trim() || 'default';
        if (!/^\d+$/.test(id) || Number(id) < 1 || Number(id) > 65535) return o1gShow('o1g_inst_error', 'Instance ID must be 1-65535.');
        if (rid && (!o1gIpv4(rid) || rid === '0.0.0.0')) return o1gShow('o1g_inst_error', 'Router ID must be an IPv4 address such as 1.1.1.1.');

        const network = [];
        let rowError = '';
        $('#o1g_inst_rows tr').each(function () {
            const iface = $(this).find('.o1g-n-if').val().trim().toLowerCase();
            const area = $(this).find('.o1g-n-area').val().trim();
            if (!iface && !area) return;
            if (!iface) { rowError = 'Enter an interface for every Network Configure row.'; return false; }
            if (!/^\d+$/.test(area) && !o1gIpv4(area)) { rowError = `Area ID for ${iface} must be a number or an IPv4 address.`; return false; }
            network.push({ interface: iface, area_id: area, area_type: $(this).find('.o1g-n-type').val(), area_auth_type: $(this).find('.o1g-n-auth').val() });
        });
        if (rowError) return o1gShow('o1g_inst_error', rowError);

        const payload = { action: edit ? 'instance_edit' : 'instance_set', instance_id: id, router_id: rid || null, vpn: vpn, network: network, redistribute: {} };
        $('#o1g_inst_redist .o1g-r-on').each(function () { payload.redistribute[this.dataset.p] = this.checked; });
        if (edit) {
            payload.metric_type = {};
            payload.metric = {};
            $('#o1g_inst_redist .o1g-r-type').each(function () { payload.metric_type[this.dataset.p] = this.value; });
            $('#o1g_inst_redist .o1g-r-metric').each(function () { payload.metric[this.dataset.p] = this.value.trim() === '' ? null : this.value.trim(); });
            if (o1gEditInstance.router_id && !rid && !confirm('Router ID is empty: the router-id setting will be removed. Continue?')) return;
            const before = (o1gEditInstance.interfaces || []);
            const removed = before.filter(n => !network.some(r => r.interface === n));
            if (removed.length && !confirm(`OSPF will be removed from: ${removed.join(', ')}. Continue?`)) return;
        }

        o1gShow('o1g_inst_error', '');
        o1gPost(payload, this, () => $('#o1gInstanceModal').modal('hide'), message => o1gShow('o1g_inst_error', message));
    });

    /* ---------------- interface Edit ---------------- */

    function o1gAddKeyRow(id) {
        $('#o1g_if_keys').append(`<tr>
            <td><input type="number" class="form-control o1g-k-id" min="1" max="255" placeholder="ID 1-255" value="${o1gEsc(id || '')}" style="width:100px;"></td>
            <td><input type="password" class="form-control o1g-k-key" maxlength="16" placeholder="Key (max 16)" autocomplete="new-password"></td>
            <td><i class="fa fa-times o1g-remove" title="Remove"></i></td>
        </tr>`);
    }

    $('#o1g_if_addkey').on('click', () => o1gAddKeyRow(''));
    $('#o1g_if_keys').on('click', '.o1g-remove', function () { $(this).closest('tr').remove(); });
    $('#o1g_if_auth').on('change', function () {
        $('.o1g-md5').toggle(this.value === 'MD5');
        if (this.value === 'MD5' && !$('#o1g_if_keys tr').length) o1gAddKeyRow('1');
    });

    $('#o1gInterfaceTable tbody').on('click', '.o1g-if-edit', function () {
        const row = o1gTables.interfaces.row($(this).data('row')).data();
        if (!row) return;
        o1gEditInterface = row;
        document.getElementById('o1g_if_title').textContent = 'Edit OSPF Interface ' + row.interface;
        document.getElementById('o1g_if_fixed').textContent = `${row.interface} / instance ${row.instance_id} / area ${row.area}`;
        document.getElementById('o1g_if_cost').value = row.cost || '';
        document.getElementById('o1g_if_priority').value = row.priority || '1';
        document.getElementById('o1g_if_network').value = row.network || 'Broadcast';
        document.getElementById('o1g_if_mtu').value = row.mtu_ignore === 'Yes' ? 'Yes' : 'No';
        document.getElementById('o1g_if_retransmit').value = row.retransmit_interval || '5';
        document.getElementById('o1g_if_delay').value = row.transmit_delay || '1';
        document.getElementById('o1g_if_hello').value = row.hello_interval || '10';
        document.getElementById('o1g_if_dead').value = row.dead_interval || '40';
        document.getElementById('o1g_if_auth').value = row.auth_type || 'No Auth';
        $('#o1g_if_keys').empty();
        (row.md5_key_ids || []).forEach(id => o1gAddKeyRow(id));
        $('.o1g-md5').toggle(row.auth_type === 'MD5');
        if (row.auth_type === 'MD5' && !(row.md5_key_ids || []).length) o1gAddKeyRow('1');
        o1gShow('o1g_if_error', '');
        $('#o1gInterfaceModal').modal('show');
    });

    $('#o1g_if_save').on('click', function () {
        const row = o1gEditInterface;
        const val = id => document.getElementById(id).value.trim();
        const payload = {
            action: 'interface_edit',
            interface: row.interface,
            instance_id: row.instance_id,
            area_id: row.area,
            cost: val('o1g_if_cost') || null,
            priority: val('o1g_if_priority'),
            network: val('o1g_if_network'),
            mtu_ignore: val('o1g_if_mtu') === 'Yes',
            retransmit_interval: val('o1g_if_retransmit'),
            transmit_delay: val('o1g_if_delay'),
            hello_interval: val('o1g_if_hello'),
            dead_interval: val('o1g_if_dead'),
            auth_type: val('o1g_if_auth'),
            md5_keys: []
        };
        const checks = [['cost', 'Cost', 1, 65535, true], ['priority', 'Priority', 0, 255], ['retransmit_interval', 'Re-transmit Interval', 3, 65535],
            ['transmit_delay', 'Transmit Delay', 1, 65535], ['hello_interval', 'Hello Interval', 1, 65535], ['dead_interval', 'Dead Interval', 1, 65535]];
        for (const [key, label, min, max, optional] of checks) {
            const v = payload[key];
            if (optional && v === null) continue;
            if (!/^\d+$/.test(v) || Number(v) < min || Number(v) > max) return o1gShow('o1g_if_error', `${label} must be ${min}-${max}.`);
        }
        if (Number(payload.dead_interval) <= Number(payload.hello_interval)) return o1gShow('o1g_if_error', 'Dead Interval must be greater than Hello Interval.');

        if (payload.auth_type === 'MD5') {
            let keyError = '';
            $('#o1g_if_keys tr').each(function () {
                const id = $(this).find('.o1g-k-id').val().trim();
                const key = $(this).find('.o1g-k-key').val();
                if (!/^\d+$/.test(id) || Number(id) < 1 || Number(id) > 255) { keyError = 'MD5 Auth ID must be 1-255.'; return false; }
                if (!/^[\x21-\x7E]{1,16}$/.test(key)) { keyError = `Enter the key for MD5 Auth ID ${id} (1-16 characters, no spaces).`; return false; }
                payload.md5_keys.push({ id: id, key: key });
            });
            if (keyError) return o1gShow('o1g_if_error', keyError);
            if (!payload.md5_keys.length) return o1gShow('o1g_if_error', 'MD5 needs at least one Auth ID and Key.');
        }

        o1gShow('o1g_if_error', '');
        o1gPost(payload, this, () => $('#o1gInterfaceModal').modal('hide'), message => o1gShow('o1g_if_error', message));
    });

    // The instance Edit form needs each interface's area: read the interface list too.
    o1gOpenPane('instances');
    o1gLoad('interfaces');
</script>
