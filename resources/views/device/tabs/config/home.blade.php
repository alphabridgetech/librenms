{{-- remove dd() otherwise JS will not run --}}
@php
    // Shown at once from TeleQuill's own SNMP polling, then replaced by live values from the switch.
    $polledAt = $device->last_polled;
    $polledUptime = $device->status && $device->uptime && $polledAt
        ? (int) $device->uptime + max(0, now()->getTimestamp() - $polledAt->getTimestamp())
        : null;
@endphp
{{-- @php dd($data['api_token']); @endphp --}}

<style>
    /* Design C: navy hero (identity, uptime, status, refresh) + "Hardware & identity" list */
    .sysinfo-wrap { margin-top: 4px; padding: 0; }
    .sysinfo-c { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.25fr); gap: 14px; align-items: stretch; }
    .sysinfo-hero { background: linear-gradient(150deg, #1b2552, #2a3a80); color: #fff; border-radius: 14px; padding: 22px; display: flex; flex-direction: column; }
    .sysinfo-hero-label { font-size: 11px; text-transform: uppercase; letter-spacing: .07em; font-weight: 800; color: #c9a227; }
    .sysinfo-hero h2 { font-size: 24px; font-weight: 800; margin: 8px 0 4px; color: #fff; word-break: break-word; line-height: 1.25; }
    .sysinfo-hero-sub { color: #c7cee8; font-size: 13px; }
    .sysinfo-hero-sub b { color: #fff; font-weight: 600; }
    .sysinfo-uptime { margin-top: 18px; background: rgba(255, 255, 255, .08); border-radius: 12px; padding: 14px 16px; }
    .sysinfo-uptime span { color: #c7cee8; font-size: 12px; }
    .sysinfo-uptime b { display: block; font-size: 22px; font-weight: 800; margin-top: 4px; color: #fff; }
    .sysinfo-hero-row { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin-top: auto; padding-top: 16px; }
    .sysinfo-refresh-btn { background: #c9a227; color: #1b2552; border: 0; border-radius: 8px; padding: 8px 14px; font-size: 12.5px; font-weight: 800; }
    .sysinfo-refresh-btn:hover { background: #d8b43a; color: #1b2552; }
    /* status chip (the script sets class "sysinfo-status", "… live" or "… failed") */
    .sysinfo-status { display: inline-block; border-radius: 10px; padding: 5px 11px; font-size: 12px; font-weight: 600; line-height: 1.4; background: rgba(255, 255, 255, .12); color: #dfe3f3; max-width: 100%; }
    .sysinfo-status:empty { display: none; }
    .sysinfo-status.live { background: rgba(61, 220, 132, .18); color: #7ef0b0; }
    .sysinfo-status.failed { background: rgba(255, 193, 77, .18); color: #ffd27a; }
    .sysinfo-list { background: #fff; border: 1px solid #e4e8f0; border-radius: 14px; padding: 6px 20px; }
    .sysinfo-list h3 { font-size: 15px; font-weight: 800; color: #1c2333; margin: 0; padding: 14px 0 6px; }
    .sysinfo-row { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 12px 0; border-bottom: 1px solid #e4e8f0; }
    .sysinfo-row:last-child { border-bottom: 0; }
    .sysinfo-row > span { color: #6b7386; white-space: nowrap; }
    .sysinfo-row .val { text-align: right; min-width: 0; }
    .sysinfo-row .val b { font-weight: 700; color: #1c2333; word-break: break-word; }
    .sysinfo-copy { border: 0; background: none; color: #a3aabb; padding: 0 0 0 6px; cursor: pointer; }
    .sysinfo-copy:hover { color: #1b2552; }
    .sysinfo-card-value.loading, .sysinfo-row .loading { color: #b0b7c3 !important; font-weight: 500; }
    .sysinfo-hero .loading { color: #8f99c2 !important; }
    .sysinfo-warn { display: inline-block; margin-top: 6px; background: #fdf1dc; color: #9a6200; border-radius: 8px; padding: 4px 8px; font-size: 11.5px; font-weight: 700; }
    @media (max-width: 991px) { .sysinfo-c { grid-template-columns: minmax(0, 1fr); } }
</style>
<div class="container-fluid sysinfo-wrap">
    <div class="sysinfo-c">
        <div class="sysinfo-hero">
            <div class="sysinfo-hero-label"><i class="fa fa-info-circle" aria-hidden="true"></i> System information</div>
            <h2 class="sysinfo-card-value" id="device_type">{{ $device->hardware ?: '—' }}</h2>
            <div class="sysinfo-hero-sub">Firmware <b class="sysinfo-card-value" id="firmware">{{ $device->version ?: '—' }}</b></div>
            <div class="sysinfo-uptime">
                <span><i class="fa fa-clock-o" aria-hidden="true"></i> Uptime</span>
                <b class="sysinfo-card-value{{ $polledUptime === null ? ' loading' : '' }}" id="uptime">—</b>
            </div>
            <div class="sysinfo-hero-row">
                <div class="sysinfo-status" id="sysinfo_status"></div>
                <button type="button" class="sysinfo-refresh-btn" onclick="loadSystemInfo()">
                    <i class="fa fa-refresh" aria-hidden="true"></i> Refresh
                </button>
            </div>
        </div>

        <div class="sysinfo-list">
            <h3>Hardware &amp; identity</h3>
            <div class="sysinfo-row"><span><i class="fa fa-barcode fa-fw" aria-hidden="true"></i> Serial number</span>
                <div class="val"><b class="sysinfo-card-value" id="serial">{{ $device->serial ?: '—' }}</b><button type="button" class="sysinfo-copy" data-copy="serial" title="Copy"><i class="fa fa-copy"></i></button></div></div>
            <div class="sysinfo-row"><span><i class="fa fa-sitemap fa-fw" aria-hidden="true"></i> MAC address</span>
                <div class="val"><b class="sysinfo-card-value loading" id="mac">—</b><button type="button" class="sysinfo-copy" data-copy="mac" title="Copy"><i class="fa fa-copy"></i></button></div></div>
            <div class="sysinfo-row"><span><i class="fa fa-cogs fa-fw" aria-hidden="true"></i> BIOS version</span>
                <div class="val"><b class="sysinfo-card-value loading" id="bios_version">—</b></div></div>
            <div class="sysinfo-row"><span><i class="fa fa-globe fa-fw" aria-hidden="true"></i> IP / hostname</span>
                <div class="val"><b class="sysinfo-card-value" id="ip_address">{{ $device->hostname }}</b><button type="button" class="sysinfo-copy" data-copy="ip_address" title="Copy"><i class="fa fa-copy"></i></button></div></div>
            <div class="sysinfo-row"><span><i class="fa fa-calendar fa-fw" aria-hidden="true"></i> Switch clock</span>
                <div class="val"><b class="sysinfo-card-value loading" id="current_time">—</b><br><span class="sysinfo-warn" id="clock_warn" style="display:none;"></span></div></div>
        </div>
    </div>
</div>
<script>
    // Copy buttons (serial, MAC, IP)
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.sysinfo-copy');
        if (!btn) return;
        var text = (document.getElementById(btn.dataset.copy) || {}).textContent || '';
        if (!text.trim() || text.trim() === '—') return;
        navigator.clipboard && navigator.clipboard.writeText(text.trim()).then(function () {
            if (window.toastr) toastr.success('Copied ' + text.trim());
        });
    });
</script>
<script>
(function () {
    const host = @json($device->hostname);
    const apiToken = @json($data['api_token']);
    const polledAt = @json($polledAt ? $polledAt->format('H:i:s') : null);
    let uptimeBase = @json($polledUptime);   // seconds, from TeleQuill's last poll
    let uptimeFrom = Date.now();
    let clockBase = null, clockFrom = 0;      // the switch's own clock, once read live
    let timer = null;

    // Values used to be cached in cookies (stale after failures, and the API token
    // sat in a readable cookie). Remove those cookies for this switch.
    ['device_type', 'bios_version', 'firmware', 'serial', 'mac', 'current_time', 'uptime', 'device_ip', 'api_token']
        .forEach(k => { document.cookie = host + '_' + k + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/'; });

    const el = (id) => document.getElementById(id);
    function setCard(id, value) {
        el(id).textContent = value || '—';
        el(id).classList.toggle('loading', !value);
    }
    function status(text, kind) {
        el('sysinfo_status').textContent = text;
        el('sysinfo_status').className = 'sysinfo-status' + (kind ? ' ' + kind : '');
    }

    // "0:00:38:13" (days:hours:minutes:seconds) -> seconds
    function parseUptime(v) {
        const p = String(v || '').trim().split(':').map(Number);
        if (p.length !== 4 || p.some(isNaN)) return null;
        return ((p[0] * 24 + p[1]) * 60 + p[2]) * 60 + p[3];
    }
    function formatUptime(sec) {
        const d = Math.floor(sec / 86400), h = Math.floor(sec % 86400 / 3600), m = Math.floor(sec % 3600 / 60), s = sec % 60;
        const pad = (n) => String(n).padStart(2, '0');
        return (d ? d + (d === 1 ? ' day ' : ' days ') : '') + pad(h) + ':' + pad(m) + ':' + pad(s);
    }
    // "2025-1-1 1:26:47" -> Date (switch local time)
    function parseClock(v) {
        const m = String(v || '').match(/(\d{4})-(\d{1,2})-(\d{1,2})\s+(\d{1,2}):(\d{1,2}):(\d{1,2})/);
        return m ? new Date(+m[1], m[2] - 1, +m[3], +m[4], +m[5], +m[6]) : null;
    }
    function formatClock(d) {
        const pad = (n) => String(n).padStart(2, '0');
        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds());
    }

    // Uptime and the switch clock keep counting between refreshes.
    function tick() {
        if (uptimeBase !== null) setCard('uptime', formatUptime(uptimeBase + Math.floor((Date.now() - uptimeFrom) / 1000)));
        if (clockBase) setCard('current_time', formatClock(new Date(clockBase.getTime() + (Date.now() - clockFrom))));
    }
    function checkClock() {
        if (!clockBase) { el('clock_warn').style.display = 'none'; return; }
        const offMin = Math.round((clockBase.getTime() - clockFrom) / 60000);
        if (Math.abs(offMin) < 15) { el('clock_warn').style.display = 'none'; return; }
        const days = Math.abs(offMin) / 1440, hours = Math.abs(offMin) / 60;
        const size = days >= 1 ? Math.round(days) + ' day(s)' : hours >= 1 ? Math.round(hours) + ' hour(s)' : Math.abs(offMin) + ' min';
        el('clock_warn').textContent = '⚠ Switch clock is wrong: ' + size + (offMin < 0 ? ' behind' : ' ahead') + '. Set NTP or the time on the switch.';
        el('clock_warn').style.display = '';
    }

    window.loadSystemInfo = function () {
        status(polledAt
            ? `Showing values TeleQuill polled at ${polledAt}. Reading live values from the switch…`
            : 'Reading live values from the switch…');
        fetch(`/api/v0/systeminfo/${encodeURIComponent(host)}`, {
            headers: { 'Authorization': 'Bearer ' + apiToken, 'Accept': 'application/json' },
        })
        .then(res => res.json().catch(() => ({})).then(body => ({ ok: res.ok, body })))
        .then(({ ok, body }) => {
            if (!ok || body.status !== 'success' || !body.data) {
                const why = body.message || 'the switch did not answer';
                status(`Couldn't read live values: ${why}` + (polledAt ? ` Showing what TeleQuill polled at ${polledAt}.` : ''), 'failed');
                return;
            }
            const d = body.data;
            // A field the switch didn't report keeps the value TeleQuill already had.
            const live = (id, value) => { if (value && String(value).trim()) setCard(id, String(value).trim()); };
            live('device_type', d.device_type || d.model);
            live('firmware', d.firmware);
            live('bios_version', d.bios_version);
            live('serial', d.serial);
            live('mac', d.mac);
            const up = parseUptime(d.uptime);
            if (up !== null) { uptimeBase = up; uptimeFrom = Date.now(); } else { uptimeBase = null; setCard('uptime', d.uptime); }
            clockBase = parseClock(d.current_time); clockFrom = Date.now();
            if (!clockBase) setCard('current_time', d.current_time);
            checkClock();
            tick();
            status('Live from the switch at ' + new Date().toLocaleTimeString() + '.', 'live');
        })
        .catch(() => status("Couldn't reach the TeleQuill server." + (polledAt ? ` Showing what TeleQuill polled at ${polledAt}.` : ''), 'failed'));
    };

    tick();
    clearInterval(timer);
    timer = setInterval(tick, 1000);
    loadSystemInfo();
})();
</script>
