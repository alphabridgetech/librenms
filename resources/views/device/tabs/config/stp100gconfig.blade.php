{{-- STP for 100G V1 switches (playbooks/stp/switchv1alphabridge/100g). Included from stpconfig.blade.php. --}}
<style>
    .s1g-page .spinner-border {
        width: 14px; height: 14px;
        border: 2px solid #fff; border-right-color: transparent; border-radius: 50%;
        display: inline-block; vertical-align: middle;
        animation: s1g-spin 0.75s linear infinite;
    }
    @keyframes s1g-spin { 100% { transform: rotate(360deg); } }

    .s1g-page { margin-top: 20px; background: #fff; padding: 0 14px 14px; }

    .s1g-tabs { border-bottom: 1px solid #e4e7ed; margin-bottom: 14px; padding: 0; list-style: none; display: flex; flex-wrap: wrap; }
    .s1g-tabs li a {
        display: block; padding: 12px 18px 10px; color: #303133; font-size: 14px;
        border-bottom: 2px solid transparent; margin-bottom: -1px; text-decoration: none; cursor: pointer;
    }
    .s1g-tabs li:first-child a { padding-left: 0; }
    .s1g-tabs li.active a, .s1g-tabs li a:hover { color: #409eff; }
    .s1g-tabs li.active a { border-bottom-color: #409eff; }

    .s1g-pane { display: none; }
    .s1g-pane.active { display: block; }

    .s1g-card {
        border: 1px solid #ebeef5; border-radius: 4px; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
        padding: 14px 14px 16px; margin-bottom: 14px; background: #fff;
    }
    .s1g-card-title {
        font-weight: 600; font-size: 14px; border-left: 3px solid #409eff; padding-left: 7px;
        margin-bottom: 16px; display: flex; align-items: center; gap: 10px;
    }
    .s1g-card-title .s1g-status { font-weight: normal; font-size: 12px; color: #909399; }
    .s1g-card-title .s1g-refresh { margin-left: auto; }

    .s1g-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(380px, 1fr)); gap: 14px; }

    .s1g-kv { width: 100%; }
    .s1g-kv td { padding: 6px 4px; border-bottom: 1px solid #f2f3f5; }
    .s1g-kv td:first-child { width: 45%; color: #606266; }
    .s1g-kv td:last-child { font-weight: 600; color: #303133; }

    .s1g-form-row { display: flex; align-items: center; margin-bottom: 14px; flex-wrap: wrap; }
    .s1g-form-row > label { width: 160px; font-weight: normal; color: #606266; margin: 0; }
    .s1g-form-row .form-control { width: 180px; }
    .s1g-form-row .s1g-hint { margin-left: 10px; color: #909399; font-size: 12px; }
    .s1g-form-row .s1g-readonly { font-weight: 600; color: #303133; }

    .s1g-btn { background: #409eff; border-color: #409eff; color: #fff; font-size: 12px; }
    .s1g-btn:hover, .s1g-btn:focus { background: #66b1ff; border-color: #66b1ff; color: #fff; }
    .s1g-btn[disabled] { background: #a0cfff; border-color: #a0cfff; }
    .s1g-submit { margin-left: 160px; }

    .s1g-toolbar { display: flex; align-items: center; gap: 14px; margin-bottom: 4px; }
    .s1g-toolbar label { font-weight: normal; margin: 0; cursor: pointer; }
    .s1g-toolbar .s1g-picked { color: #909399; font-size: 12px; }

    .s1g-page .table-responsive { margin-top: 6px; border: none; }
    .s1g-on { color: #67c23a; }
    .s1g-off { color: #f56c6c; }
    .s1g-muted { color: #c0c4cc; }
    .s1g-link { color: #409eff; cursor: pointer; white-space: nowrap; }
    .s1g-pending { color: #409eff; margin-left: 6px; font-size: 12px; white-space: nowrap; }

    /* saving bar: shown from Submit until the switch has saved */
    .s1g-saving {
        display: none; align-items: center; gap: 10px;
        margin-bottom: 12px; padding: 10px 14px; border-radius: 4px;
        font-size: 13px; border: 1px solid #b3d8ff; background: #ecf5ff; color: #2b6cb0;
    }
    .s1g-saving.show { display: flex; }
    .s1g-saving .s1g-saving-time { margin-left: auto; font-variant-numeric: tabular-nums; color: #606266; font-size: 12px; }
    .s1g-saving.ok  { border-color: #c2e7b0; background: #f0f9eb; color: #529b2e; }
    .s1g-saving.err { border-color: #fbc4c4; background: #fef0f0; color: #c45656; }
    .s1g-saving .s1g-saving-bar { height: 3px; width: 100%; }
    /* while saving: no second change from the same tab */
    .s1g-pane.s1g-busy .s1g-link,
    .s1g-pane.s1g-busy .s1g-pick,
    .s1g-pane.s1g-busy .s1g-all,
    .s1g-pane.s1g-busy .s1g-batch,
    .s1g-pane.s1g-busy .s1g-refresh,
    .s1g-pane.s1g-busy .s1g-submit { pointer-events: none; opacity: .45; }
    .s1g-modal-ports { max-height: 70px; overflow: auto; font-family: monospace; font-size: 12px; color: #303133; padding-top: 7px; }
</style>

@include('device.tabs.datatablepath.offline-datatable')

<div class="container-fluid s1g-page">

    <ul class="s1g-tabs">
        <li class="active"><a data-pane="state">STP State</a></li>
        <li><a data-pane="ports">STP Port Config</a></li>
        <li><a data-pane="guard">STP Port Guard Config</a></li>
    </ul>

    {{-- ============ STP State ============ --}}
    <div class="s1g-pane active" id="s1g_pane_state">
        <div class="s1g-card">
            <div class="s1g-card-title">
                STP State <span class="s1g-status" data-section="state"></span>
                <button type="button" class="btn btn-xs s1g-btn s1g-refresh" title="Refresh" onclick="s1gLoad('state', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <div class="s1g-saving" data-section="state"><i class="fa fa-spinner fa-spin s1g-saving-icon"></i> <span class="s1g-saving-text"></span><span class="s1g-saving-time"></span></div>
            <div class="text-danger s1g-error" data-section="state" style="display:none; margin-bottom:10px;"></div>

            <div class="s1g-grid">
                <div class="s1g-card" style="margin:0;">
                    <div class="s1g-card-title">Root STP Config</div>
                    <table class="s1g-kv">
                        <tr><td>Spanning Tree Priority</td><td id="s1g_root_priority">-</td></tr>
                        <tr><td>MAC Address</td><td id="s1g_root_mac_address">-</td></tr>
                        <tr><td>Hello Time</td><td id="s1g_root_hello_time">-</td></tr>
                        <tr><td>Max Age</td><td id="s1g_root_max_age">-</td></tr>
                        <tr><td>Forward Delay</td><td id="s1g_root_forward_delay">-</td></tr>
                    </table>
                </div>

                <div class="s1g-card" style="margin:0;">
                    <div class="s1g-card-title">Local STP Config</div>
                    <form onsubmit="return false;">
                        <div class="s1g-form-row">
                            <label for="s1g_protocol_type">Protocol Type</label>
                            <select id="s1g_protocol_type" class="form-control">
                                <option value="Disable">Disable</option>
                                <option value="STP">STP</option>
                                <option value="RSTP">RSTP</option>
                                <option value="MSTP">MSTP</option>
                                <option value="PVST">PVST</option>
                            </select>
                        </div>
                        <div class="s1g-form-row">
                            <label>MAC Address</label>
                            <span class="s1g-readonly" id="s1g_local_mac_address">-</span>
                        </div>
                        <div class="s1g-rstp">
                            <div class="s1g-form-row">
                                <label for="s1g_priority">Priority</label>
                                <select id="s1g_priority" class="form-control"></select>
                                <span class="s1g-hint">step 4096</span>
                            </div>
                            <div class="s1g-form-row">
                                <label for="s1g_hello_time">Hello Time</label>
                                <input type="number" id="s1g_hello_time" class="form-control" min="1" max="10">
                                <span class="s1g-hint">1-10 s</span>
                            </div>
                            <div class="s1g-form-row">
                                <label for="s1g_max_age">Max Age</label>
                                <input type="number" id="s1g_max_age" class="form-control" min="6" max="40">
                                <span class="s1g-hint">6-40 s</span>
                            </div>
                            <div class="s1g-form-row">
                                <label for="s1g_forward_delay">Forward Delay</label>
                                <input type="number" id="s1g_forward_delay" class="form-control" min="4" max="30">
                                <span class="s1g-hint">4-30 s</span>
                            </div>
                        </div>
                        <div class="s1g-form-row s1g-mstp">
                            <label for="s1g_mst_compatible">MST Compatible</label>
                            <select id="s1g_mst_compatible" class="form-control">
                                <option value="Enable">Enable</option>
                                <option value="Disable">Disable</option>
                            </select>
                        </div>
                        <div class="s1g-form-row">
                            <label for="s1g_bpdu_terminal">BPDU Terminal</label>
                            <select id="s1g_bpdu_terminal" class="form-control">
                                <option value="Enable">Enable</option>
                                <option value="Disable">Disable</option>
                            </select>
                        </div>
                        <div class="s1g-form-row">
                            <label for="s1g_loop_guard">Loop Guard</label>
                            <select id="s1g_loop_guard" class="form-control">
                                <option value="Enable">Enable</option>
                                <option value="Disable">Disable</option>
                            </select>
                        </div>
                        <button type="button" id="s1g_state_save" class="btn s1g-btn s1g-submit">
                            <span class="spinner-border" style="display:none;"></span> Submit
                        </button>
                    </form>
                </div>
            </div>

            <div class="s1g-card-title" style="margin-top:18px;">STP Port State</div>
            <div class="table-responsive">
                <table id="s1gStateTable" class="table table-hover table-condensed" style="width:100%;">
                    <thead>
                        <tr>
                            <th>Port</th>
                            <th>Role</th>
                            <th>State</th>
                            <th>Cost</th>
                            <th>Priority.Port ID</th>
                            <th>Type</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    {{-- ============ STP Port Config ============ --}}
    <div class="s1g-pane" id="s1g_pane_ports">
        <div class="s1g-card">
            <div class="s1g-card-title">
                STP Port Config <span class="s1g-status" data-section="ports"></span>
                <button type="button" class="btn btn-xs s1g-btn s1g-refresh" title="Refresh" onclick="s1gLoad('ports', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <div class="s1g-saving" data-section="ports"><i class="fa fa-spinner fa-spin s1g-saving-icon"></i> <span class="s1g-saving-text"></span><span class="s1g-saving-time"></span></div>
            <div class="text-danger s1g-error" data-section="ports" style="display:none;"></div>
            <div class="s1g-toolbar">
                <label><input type="checkbox" class="s1g-all" data-section="ports"> Select all</label>
                <button type="button" class="btn btn-xs s1g-btn s1g-batch" data-section="ports" disabled><i class="fa fa-pencil-square-o"></i> Batch Edit</button>
                <span class="s1g-picked" data-section="ports"></span>
            </div>
            <div class="table-responsive">
                <table id="s1gPortTable" class="table table-hover table-condensed" style="width:100%;">
                    <thead>
                        <tr>
                            <th></th>
                            <th>Port</th>
                            <th>Protocol Status</th>
                            <th>Priority (0~240)</th>
                            <th>Path Cost (1~200000000)</th>
                            <th>Operation</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    {{-- ============ STP Port Guard Config ============ --}}
    <div class="s1g-pane" id="s1g_pane_guard">
        <div class="s1g-card">
            <div class="s1g-card-title">
                STP Port Guard Config <span class="s1g-status" data-section="guard"></span>
                <button type="button" class="btn btn-xs s1g-btn s1g-refresh" title="Refresh" onclick="s1gLoad('guard', true)"><i class="fa fa-refresh"></i></button>
            </div>
            <div class="s1g-saving" data-section="guard"><i class="fa fa-spinner fa-spin s1g-saving-icon"></i> <span class="s1g-saving-text"></span><span class="s1g-saving-time"></span></div>
            <div class="text-danger s1g-error" data-section="guard" style="display:none;"></div>
            <div class="s1g-toolbar">
                <label><input type="checkbox" class="s1g-all" data-section="guard"> Select all</label>
                <button type="button" class="btn btn-xs s1g-btn s1g-batch" data-section="guard" disabled><i class="fa fa-pencil-square-o"></i> Batch Edit</button>
                <span class="s1g-picked" data-section="guard"></span>
            </div>
            <div class="table-responsive">
                <table id="s1gGuardTable" class="table table-hover table-condensed" style="width:100%;">
                    <thead>
                        <tr>
                            <th></th>
                            <th>Port</th>
                            <th>BPDU Guard</th>
                            <th>Guard</th>
                            <th>Operation</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- STP port config edit modal (one port or batch) -->
<div id="s1gPortModal" class="modal fade" tabindex="-1" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">Edit STP Port Config</h4>
            </div>
            <div class="modal-body">
                <form class="form-horizontal" onsubmit="return false;">
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Port</label>
                        <div class="col-sm-7"><div class="s1g-modal-ports" id="s1g_port_list"></div></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Protocol Status*</label>
                        <div class="col-sm-5">
                            <select id="s1g_port_status" class="form-control">
                                <option value="Enable">Enable</option>
                                <option value="Disable">Disable</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Priority</label>
                        <div class="col-sm-5"><select id="s1g_port_priority" class="form-control"></select></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Path Cost</label>
                        <div class="col-sm-5"><input type="number" id="s1g_port_cost" class="form-control" min="1" max="200000000" placeholder="unchanged"></div>
                        <div class="col-sm-3" style="padding-top:7px; color:#909399; font-size:12px;">1-200000000</div>
                    </div>
                    <p class="help-block col-sm-offset-4" style="padding-left:15px;">Empty Priority / Path Cost = keep the value on the switch.</p>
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

<!-- STP port guard edit modal (one port or batch) -->
<div id="s1gGuardModal" class="modal fade" tabindex="-1" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">Edit STP Port Guard Config</h4>
            </div>
            <div class="modal-body">
                <form class="form-horizontal" onsubmit="return false;">
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Port</label>
                        <div class="col-sm-7"><div class="s1g-modal-ports" id="s1g_guard_list"></div></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">BPDU Guard</label>
                        <div class="col-sm-5">
                            <select id="s1g_guard_bpdu" class="form-control">
                                <option value="">- unchanged -</option>
                                <option value="Default">Default</option>
                                <option value="Enable">Enable</option>
                                <option value="Disable">Disable</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Guard</label>
                        <div class="col-sm-5">
                            <select id="s1g_guard_guard" class="form-control">
                                <option value="">- unchanged -</option>
                                <option value="Disable">Disable</option>
                                <option value="Root">Root</option>
                                <option value="Loop">Loop</option>
                            </select>
                        </div>
                    </div>
                    <div id="s1g_guard_error" class="text-danger" style="display:none;"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-default" data-dismiss="modal">Close</button>
                <button id="s1g_guard_save" class="btn s1g-btn"><span class="spinner-border" style="display:none;"></span> Submit</button>
            </div>
        </div>
    </div>
</div>

<script>
    const S1G_DEVICE_IP = @json($device->hostname);
    const S1G_API = "/api/v0/l2/stp100g/";
    const S1G_HEADERS = { "Authorization": "Bearer " + @json($data['api_token']), "Accept": "application/json" };

    var s1gLoaded = {};
    var s1gData = { state: null, ports: [], guard: [] };
    var s1gPicked = { ports: new Set(), guard: new Set() };   // ticked ports per table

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
    function s1gBoxError(id, message) {
        const box = document.getElementById(id);
        box.textContent = message || '';
        box.style.display = message ? 'block' : 'none';
    }
    function s1gStatus(section, html) {
        document.querySelector(`.s1g-status[data-section="${section}"]`).innerHTML = html || '';
    }
    const s1gTime = ts => ts ? new Date(ts * 1000).toLocaleTimeString() : '';
    const s1gBusy = (btn, on) => $(btn).prop('disabled', on).find('.spinner-border').toggle(on);

    // "tg0/0/10" sorts after "tg0/0/9"; tg before cg like the switch lists them
    const s1gPortKey = p => {
        const m = /^([a-z]+)(\d+)\/(\d+)\/(\d+)$/i.exec(p || '');
        if (!m) return p || '';
        const type = { g: 1, tg: 2, wg: 3, cg: 4 }[m[1].toLowerCase()] || 9;
        return [type, m[2], m[3], m[4]].map(n => String(n).padStart(4, '0')).join('.');
    };

    // table sort for port columns: tg ports first, then cg, numbers in order
    $.fn.dataTable.ext.type.order['s1g-port-asc'] = (a, b) => s1gPortKey(a) < s1gPortKey(b) ? -1 : s1gPortKey(a) > s1gPortKey(b) ? 1 : 0;
    $.fn.dataTable.ext.type.order['s1g-port-desc'] = (a, b) => s1gPortKey(b) < s1gPortKey(a) ? -1 : s1gPortKey(b) > s1gPortKey(a) ? 1 : 0;

    /* ---------------- option lists ---------------- */

    (function () {
        const pr = document.getElementById('s1g_priority');
        for (let v = 0; v <= 61440; v += 4096) pr.add(new Option(v, v));
        const pp = document.getElementById('s1g_port_priority');
        pp.add(new Option('- unchanged -', ''));
        for (let v = 0; v <= 240; v += 16) pp.add(new Option(v, v));
    })();

    /* ---------------- inner tabs ---------------- */

    function s1gOpenPane(pane) {
        $('.s1g-tabs li').removeClass('active');
        $(`.s1g-tabs a[data-pane="${pane}"]`).parent().addClass('active');
        $('.s1g-pane').removeClass('active');
        $('#s1g_pane_' + pane).addClass('active');
        if (!s1gLoaded[pane]) s1gLoad(pane);
    }
    $('.s1g-tabs a').on('click', function () { s1gOpenPane(this.dataset.pane); });

    /* ---------------- tables ---------------- */

    const s1gEnable = d => /^enable/i.test(d || '') ? `<span class="s1g-on">${s1gEsc(d)}</span>`
        : /^disable/i.test(d || '') ? `<span class="s1g-off">${s1gEsc(d)}</span>` : (s1gEsc(d) || '<span class="s1g-muted">-</span>');
    const s1gVal = d => (d === '' || d === null || d === undefined) ? '<span class="s1g-muted">-</span>' : s1gEsc(d);
    const s1gCheck = section => (d, t, full) =>
        `<input type="checkbox" class="s1g-pick" data-section="${section}" data-port="${s1gEsc(full.port)}" ${s1gPicked[section].has(full.port) ? 'checked' : ''}>`;
    const s1gEditLink = cls => (r, t, full, meta) => `<a class="s1g-link ${cls}" data-row="${meta.row}"><i class="fa fa-pencil-square-o"></i> Edit</a>`;

    // sort / search on the plain port name; only the display gets "saving..."
    const s1gPortCell = (d, t, full) => t !== 'display' ? d
        : s1gEsc(d) + (full._pending ? ' <span class="s1g-pending"><i class="fa fa-spinner fa-spin"></i> saving...</span>' : '');

    var s1gTables = {
        state: $('#s1gStateTable').DataTable({
            data: [],
            columns: [
                { data: "port", type: "s1g-port", render: d => s1gEsc(d) },
                { data: "role", render: s1gVal },
                { data: "state", render: d => /forward/i.test(d || '') ? `<span class="s1g-on">${s1gEsc(d)}</span>` : s1gVal(d) },
                { data: "cost", render: s1gVal },
                { data: "priority", render: s1gVal },
                { data: "type", render: s1gVal }
            ],
            order: [[0, "asc"]],
            lengthMenu: [10, 25, 50, 100],
            language: { emptyTable: "No ports in the spanning tree" }
        }),
        ports: $('#s1gPortTable').DataTable({
            data: [],
            columns: [
                { data: null, orderable: false, render: s1gCheck('ports') },
                { data: "port", type: "s1g-port", render: s1gPortCell },
                { data: "protocol_status", render: s1gEnable },
                { data: "priority", render: s1gVal },
                { data: "path_cost", render: s1gVal },
                { data: null, orderable: false, render: s1gEditLink('s1g-port-edit') }
            ],
            order: [[1, "asc"]],
            lengthMenu: [10, 25, 50, 100],
            language: { emptyTable: "No ports" }
        }),
        guard: $('#s1gGuardTable').DataTable({
            data: [],
            columns: [
                { data: null, orderable: false, render: s1gCheck('guard') },
                { data: "port", type: "s1g-port", render: s1gPortCell },
                { data: "bpdu_guard", render: s1gEnable },
                { data: "guard", render: d => /^disable/i.test(d || '') ? `<span class="s1g-muted">${s1gEsc(d)}</span>` : s1gVal(d) },
                { data: null, orderable: false, render: s1gEditLink('s1g-guard-edit') }
            ],
            order: [[1, "asc"]],
            lengthMenu: [10, 25, 50, 100],
            language: { emptyTable: "No ports" }
        })
    };

    function s1gSort(list) {
        return (list || []).slice().sort((a, b) => s1gPortKey(a.port) < s1gPortKey(b.port) ? -1 : 1);
    }

    function s1gPickedText(section) {
        const n = s1gPicked[section].size;
        document.querySelector(`.s1g-picked[data-section="${section}"]`).textContent = n ? `${n} port(s) selected` : '';
        $(`.s1g-batch[data-section="${section}"]`).prop('disabled', n === 0);
        const all = document.querySelector(`.s1g-all[data-section="${section}"]`);
        all.checked = n > 0 && n === s1gData[section].length;
    }

    function s1gRender(section, data) {
        if (section === 'state') {
            data = data || {};
            s1gData.state = data;
            const root = data.root || {}, local = data.local || {};
            ['priority', 'mac_address', 'hello_time', 'max_age', 'forward_delay'].forEach(k =>
                document.getElementById('s1g_root_' + k).textContent = root[k] || '-');
            document.getElementById('s1g_local_mac_address').textContent = local.mac_address || '-';
            document.getElementById('s1g_protocol_type').value = ['Disable', 'STP', 'RSTP', 'MSTP', 'PVST'].includes(local.protocol_type) ? local.protocol_type : 'Disable';
            const prio = Number(local.priority);
            document.getElementById('s1g_priority').value = Number.isFinite(prio) && prio % 4096 === 0 && local.priority !== '' ? String(prio) : '32768';
            document.getElementById('s1g_hello_time').value = local.hello_time || '2';
            document.getElementById('s1g_max_age').value = local.max_age || '20';
            document.getElementById('s1g_forward_delay').value = local.forward_delay || '15';
            document.getElementById('s1g_mst_compatible').value = local.mst_compatible === 'Disable' ? 'Disable' : 'Enable';
            document.getElementById('s1g_bpdu_terminal').value = local.bpdu_terminal === 'Enable' ? 'Enable' : 'Disable';
            document.getElementById('s1g_loop_guard').value = local.loop_guard === 'Enable' ? 'Enable' : 'Disable';
            s1gProtocolRows();
            s1gTables.state.options.data = s1gSort(data.ports);
            s1gTables.state.ajax.reload(null, false);
            return;
        }
        s1gData[section] = s1gSort(data);
        // keep only ticks for ports that still exist
        const ports = new Set(s1gData[section].map(r => r.port));
        s1gPicked[section].forEach(p => { if (!ports.has(p)) s1gPicked[section].delete(p); });
        s1gTables[section].options.data = s1gData[section];
        s1gTables[section].ajax.reload(null, false);
        s1gPickedText(section);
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

    // Saving bar: 'busy' (spinner + running seconds) until the switch answers,
    // then 'ok' (hidden again after a few seconds) or 'err'.
    var s1gSavingTimers = {};
    function s1gSaving(section, mode, text) {
        const bar = document.querySelector(`.s1g-saving[data-section="${section}"]`);
        const icon = bar.querySelector('.s1g-saving-icon');
        const time = bar.querySelector('.s1g-saving-time');
        clearInterval(s1gSavingTimers[section]);
        clearTimeout(s1gSavingTimers[section + '_hide']);
        $('#s1g_pane_' + section).toggleClass('s1g-busy', mode === 'busy');
        bar.className = 's1g-saving' + (mode ? ' show' : '') + (mode === 'ok' ? ' ok' : mode === 'err' ? ' err' : '');
        bar.querySelector('.s1g-saving-text').textContent = text || '';
        icon.className = 'fa s1g-saving-icon ' + (mode === 'busy' ? 'fa-spinner fa-spin' : mode === 'ok' ? 'fa-check-circle' : 'fa-times-circle');
        time.textContent = '';
        if (mode === 'busy') {
            const start = Date.now();
            const tick = () => { time.textContent = Math.round((Date.now() - start) / 1000) + 's (usually 20-40s)'; };
            tick();
            s1gSavingTimers[section] = setInterval(tick, 1000);
        } else if (mode === 'ok') {
            s1gSavingTimers[section + '_hide'] = setTimeout(() => s1gSaving(section, null), 6000);
        }
    }

    function s1gNotify(kind, message) {
        if (window.toastr) toastr[kind](message); else if (kind === 'error') alert(message);
    }

    /*
     * Save, showing the result at once: preview(copy of the current data)
     * returns what the table should show while the switch is busy (the
     * modal closes straight away). The API answers as soon as the switch
     * accepted the change; a live read then confirms it in the background.
     * On an error the previous data comes back.
     */
    function s1gPost(payload, btn, onError, onDone, preview) {
        const section = payload.action;
        const before = JSON.parse(JSON.stringify(s1gData[section] ?? null));
        s1gBusy(btn, true);
        if (preview) {
            s1gRender(section, preview(JSON.parse(JSON.stringify(before))));
            if (onDone) onDone();
        }
        s1gError(section, '');
        s1gStatus(section, '');
        const what = payload.interfaces ? payload.interfaces.length + ' port(s)' : 'STP state';
        s1gSaving(section, 'busy', `Saving ${what} to the switch - please wait, don't close this page...`);

        return $.ajax({
            url: S1G_API + "set/" + S1G_DEVICE_IP,
            method: "POST",
            headers: S1G_HEADERS,
            contentType: "application/json",
            data: JSON.stringify(payload),
            success: function (res) {
                s1gBusy(btn, false);
                if (res.data) s1gRender(res.section, res.data);
                s1gStatus(res.section, 'saved at ' + new Date().toLocaleTimeString());
                s1gSaving(res.section, 'ok', (res.message || 'Saved') + ' - saved on the switch at ' + new Date().toLocaleTimeString());
                if (!preview && onDone) onDone();
                s1gNotify('success', res.message || 'Saved');
                if (res.confirm) s1gLoad(res.section, true);   // confirm with the switch, in the background
            },
            error: function (xhr) {
                s1gBusy(btn, false);
                const message = s1gErrorMessage(xhr, 'Request failed');
                s1gStatus(section, '');
                s1gSaving(section, 'err', 'Not saved: ' + message);
                if (preview) {
                    s1gRender(section, before);
                    s1gNotify('error', message);
                } else {
                    onError(message);
                }
            }
        });
    }

    /* ---------------- STP state (local config) ---------------- */

    function s1gProtocolRows() {
        const p = document.getElementById('s1g_protocol_type').value;
        $('.s1g-rstp').toggle(p === 'RSTP');
        $('.s1g-mstp').toggle(p === 'MSTP');
    }
    $('#s1g_protocol_type').on('change', s1gProtocolRows);

    $('#s1g_state_save').on('click', function () {
        const val = id => document.getElementById(id).value.trim();
        const payload = {
            action: 'state',
            protocol_type: val('s1g_protocol_type'),
            bpdu_terminal: val('s1g_bpdu_terminal'),
            loop_guard: val('s1g_loop_guard')
        };
        if (payload.protocol_type === 'RSTP') {
            Object.assign(payload, {
                priority: val('s1g_priority'), hello_time: val('s1g_hello_time'),
                max_age: val('s1g_max_age'), forward_delay: val('s1g_forward_delay')
            });
            for (const [k, label, min, max] of [['hello_time', 'Hello Time', 1, 10], ['max_age', 'Max Age', 6, 40], ['forward_delay', 'Forward Delay', 4, 30]]) {
                if (!/^\d+$/.test(payload[k]) || +payload[k] < min || +payload[k] > max) {
                    s1gError('state', `${label} must be a whole number from ${min} to ${max}.`);
                    return;
                }
            }
            if (+payload.max_age > 2 * (+payload.forward_delay - 1)) {
                s1gError('state', 'Max Age must be at most 2 x (Forward Delay - 1).');
                return;
            }
            if (+payload.max_age < 2 * (+payload.hello_time + 1)) {
                s1gError('state', 'Max Age must be at least 2 x (Hello Time + 1).');
                return;
            }
        }
        if (payload.protocol_type === 'MSTP') payload.mst_compatible = val('s1g_mst_compatible');

        const current = s1gData.state?.local?.protocol_type;
        if (payload.protocol_type === 'Disable' && current !== 'Disable'
            && !confirm('Disable spanning tree on this switch? Loops in the network will no longer be blocked.')) return;
        if (payload.protocol_type !== current && current && payload.protocol_type !== 'Disable'
            && !confirm(`Change the STP mode from ${current} to ${payload.protocol_type}? The spanning tree will reconverge and traffic may stop briefly.`)) return;

        s1gPost(payload, this, () => {});   // the saving bar shows the error
    });

    /* ---------------- ticking ports / batch ---------------- */

    // Bootgrid stops row clicks at <tbody>; "change" still bubbles, bind on tbody anyway.
    ['ports', 'guard'].forEach(section => {
        const table = section === 'ports' ? '#s1gPortTable' : '#s1gGuardTable';
        $(table + ' tbody').on('change', '.s1g-pick', function () {
            const port = this.dataset.port;
            this.checked ? s1gPicked[section].add(port) : s1gPicked[section].delete(port);
            s1gPickedText(section);
        });
    });
    $('.s1g-all').on('change', function () {
        const section = this.dataset.section;
        s1gPicked[section] = new Set(this.checked ? s1gData[section].map(r => r.port) : []);
        $(`.s1g-pick[data-section="${section}"]`).prop('checked', this.checked);
        s1gPickedText(section);
    });
    $('.s1g-batch').on('click', function () {
        const section = this.dataset.section;
        const ports = s1gData[section].filter(r => s1gPicked[section].has(r.port)).map(r => r.port);
        if (!ports.length) return;
        section === 'ports' ? s1gOpenPortModal(ports, null) : s1gOpenGuardModal(ports, null);
    });

    /* ---------------- port config edit ---------------- */

    var s1gPortTargets = [];

    function s1gOpenPortModal(ports, row) {
        s1gPortTargets = ports;
        document.getElementById('s1g_port_list').textContent = ports.join(', ');
        document.getElementById('s1g_port_status').value = row && /^disable/i.test(row.protocol_status) ? 'Disable' : 'Enable';
        const prio = row && row.priority !== '' && +row.priority % 16 === 0 ? String(+row.priority) : '';
        document.getElementById('s1g_port_priority').value = prio;
        document.getElementById('s1g_port_cost').value = row ? (row.path_cost || '') : '';
        s1gBoxError('s1g_port_error', '');
        $('#s1gPortModal').modal('show');
    }

    $('#s1gPortTable tbody').on('click', '.s1g-port-edit', function () {
        const row = s1gTables.ports.row($(this).data('row')).data();
        if (row) s1gOpenPortModal([row.port], row);
    });

    $('#s1g_port_save').on('click', function () {
        const status = document.getElementById('s1g_port_status').value;
        const priority = document.getElementById('s1g_port_priority').value;
        const cost = document.getElementById('s1g_port_cost').value.trim();
        if (cost !== '' && (!/^\d+$/.test(cost) || +cost < 1 || +cost > 200000000)) {
            s1gBoxError('s1g_port_error', 'Path Cost must be a whole number from 1 to 200000000.');
            return;
        }
        if (status === 'Disable' && !confirm(`Disable spanning tree on ${s1gPortTargets.length} port(s)? These ports will no longer block loops.`)) return;

        s1gBoxError('s1g_port_error', '');
        const targets = new Set(s1gPortTargets);
        s1gPost({ action: 'ports', interfaces: s1gPortTargets, protocol_status: status, priority: priority || null, path_cost: cost || null },
            this, msg => s1gBoxError('s1g_port_error', msg), () => $('#s1gPortModal').modal('hide'),
            rows => rows.map(r => targets.has(r.port)
                ? Object.assign(r, { protocol_status: status, _pending: true }, priority ? { priority } : {}, cost ? { path_cost: cost } : {})
                : r));
    });

    /* ---------------- port guard edit ---------------- */

    var s1gGuardTargets = [];

    function s1gOpenGuardModal(ports, row) {
        s1gGuardTargets = ports;
        document.getElementById('s1g_guard_list').textContent = ports.join(', ');
        const pick = (v, list) => list.find(x => x.toLowerCase() === String(v || '').toLowerCase()) || '';
        document.getElementById('s1g_guard_bpdu').value = row ? pick(row.bpdu_guard, ['Default', 'Enable', 'Disable']) : '';
        document.getElementById('s1g_guard_guard').value = row ? pick(row.guard, ['Disable', 'Root', 'Loop']) : '';
        s1gBoxError('s1g_guard_error', '');
        $('#s1gGuardModal').modal('show');
    }

    $('#s1gGuardTable tbody').on('click', '.s1g-guard-edit', function () {
        const row = s1gTables.guard.row($(this).data('row')).data();
        if (row) s1gOpenGuardModal([row.port], row);
    });

    $('#s1g_guard_save').on('click', function () {
        const bpdu = document.getElementById('s1g_guard_bpdu').value;
        const guard = document.getElementById('s1g_guard_guard').value;
        if (!bpdu && !guard) {
            s1gBoxError('s1g_guard_error', 'Choose a BPDU Guard or Guard value.');
            return;
        }
        s1gBoxError('s1g_guard_error', '');
        const targets = new Set(s1gGuardTargets);
        s1gPost({ action: 'guard', interfaces: s1gGuardTargets, bpdu_guard: bpdu || null, guard: guard || null },
            this, msg => s1gBoxError('s1g_guard_error', msg), () => $('#s1gGuardModal').modal('hide'),
            rows => rows.map(r => targets.has(r.port)
                ? Object.assign(r, { _pending: true }, bpdu ? { bpdu_guard: bpdu } : {}, guard ? { guard } : {})
                : r));
    });

    s1gOpenPane('state');
</script>
