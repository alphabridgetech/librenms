@extends('layouts.librenmsv1')

@section('title', __('3D Network Map'))

@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-md-12">
            <div class="pull-right" style="margin-bottom:6px;">
                <span class="text-muted" style="font-size:12px;margin-right:10px;">
                    {{ __('Scroll to zoom · double-click a switch to zoom in · drag to rotate') }}
                </span>
                <label for="tq3d-highlight" class="text-muted" style="font-size:12px;font-weight:normal;margin-right:4px;">{{ __('Highlight node') }}</label>
                <select id="tq3d-highlight" class="input-sm" style="margin-right:8px;">
                    <option value="">{{ __('None') }}</option>
                </select>
                <a href="{{ url('map') }}" class="btn btn-sm btn-default">
                    <i class="fa fa-arrow-left"></i> {{ __('2D map') }}
                </a>
            </div>
            <div id="tq3d-alert" class="alert alert-warning" role="alert">{{ __('Loading data') }}…</div>
        </div>
    </div>
    <div class="row">
        <div class="col-md-12">
            <div id="tq3d-graph" style="width:100%;position:relative;">
                <div id="tq3d-tip" style="position:absolute;display:none;pointer-events:none;z-index:10;background:rgba(20,23,28,0.92);color:#e6e8ee;font-size:12px;padding:3px 7px;border-radius:4px;white-space:nowrap;"></div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script type="importmap">
{ "imports": { "three": "{{ asset('js/vendor/three.module.min.js') }}" } }
</script>
<script type="module">
import * as THREE from 'three';
import { OrbitControls } from "{{ asset('js/vendor/OrbitControls.js') }}";

const linkTypes = @json($link_types);
const group = @json($group_id);
const portMap = @json($port_map);
const modelMap = @json($model_map);
const host = document.getElementById('tq3d-graph');
const alertBox = document.getElementById('tq3d-alert');
host.style.height = Math.max(window.innerHeight - 170, 400) + 'px';

function fail(msg) { alertBox.className = 'alert alert-danger'; alertBox.textContent = msg; }

// Max anisotropy, set once the renderer exists; keeps text crisp at angles.
let MAXANISO = 8;

// ---- text painted onto a surface (a plane that rotates WITH the switch) ----
// Rendered at high resolution (fs=160) so it stays sharp when zoomed in.
function makeTextPlane(text, maxW, targetH, color) {
    const fs = 160, pad = 28;
    const cv = document.createElement('canvas');
    let ctx = cv.getContext('2d');
    ctx.font = 'bold ' + fs + 'px sans-serif';
    const tw = Math.max(ctx.measureText(text).width, 1);
    cv.width = Math.ceil(tw) + pad * 2;
    cv.height = fs + pad * 2;
    ctx = cv.getContext('2d');
    ctx.font = 'bold ' + fs + 'px sans-serif';
    ctx.textBaseline = 'middle';
    ctx.textAlign = 'center';
    ctx.lineWidth = 16;
    ctx.lineJoin = 'round';
    ctx.strokeStyle = 'rgba(0,0,0,0.85)';
    ctx.strokeText(text, cv.width / 2, cv.height / 2);
    ctx.fillStyle = color || '#ffffff';
    ctx.fillText(text, cv.width / 2, cv.height / 2);
    const tex = new THREE.CanvasTexture(cv);
    tex.anisotropy = MAXANISO;
    const mat = new THREE.MeshBasicMaterial({ map: tex, transparent: true, depthWrite: false });
    const aspect = cv.width / cv.height;
    let w = targetH * aspect, h = targetH;
    if (w > maxW) { w = maxW; h = maxW / aspect; }
    const plane = new THREE.Mesh(new THREE.PlaneGeometry(w, h), mat);
    plane.renderOrder = 2;
    return plane;
}

// ---- 3D switch chassis with REAL ports (active = green, inactive = red) ----
function buildSwitch(id) {
    const g = new THREE.Group();
    const ports = (portMap[id] || []).slice();
    const top = ports.filter(p => p.num % 2 === 0).sort((a, b) => a.num - b.num);
    const bot = ports.filter(p => p.num % 2 === 1).sort((a, b) => a.num - b.num);
    const perRow = Math.max(top.length, bot.length, 1);
    const spacing = 2.2;
    const bodyW = Math.max(20, perRow * spacing + 6);
    const bodyH = 6, bodyD = 10;
    const front = bodyD / 2;      // body front face
    const portZ = front + 0.2;    // jack sits slightly proud of the panel
    const numZ = portZ + 0.26;    // number painted on the jack face

    const body = new THREE.Mesh(
        new THREE.BoxGeometry(bodyW, bodyH, bodyD),
        new THREE.MeshStandardMaterial({ color: 0x2b313c, metalness: 0.4, roughness: 0.6 })
    );
    g.add(body);

    function addRow(list, y) {
        list.forEach((p, i) => {
            const col = p.up ? 0x2bb673 : 0xe24b4a; // active green, inactive red
            const port = new THREE.Mesh(
                new THREE.BoxGeometry(1.6, 1.3, 0.4),
                new THREE.MeshStandardMaterial({ color: col, emissive: col, emissiveIntensity: 0.5 })
            );
            const px = -bodyW / 2 + 3.2 + i * spacing;
            port.position.set(px, y, portZ);
            port.userData.portName = p.name || ('Port ' + p.num);
            g.add(port);
            // port number PAINTED ON the jack
            const num = makeTextPlane(String(p.num), 1.3, 0.9, '#ffffff');
            num.position.set(px, y, numZ);
            num.userData.portName = port.userData.portName; // keep hover working
            g.add(num);
        });
    }
    addRow(top, 1.7);   // upper row
    addRow(bot, 0.3);   // lower row

    // model / hardware name printed on the lower front panel
    const model = modelMap[id];
    if (model) {
        const mp = makeTextPlane(model, bodyW * 0.85, 1.3, '#f4c744');
        mp.position.set(0, -1.9, front + 0.04);
        g.add(mp);
    }

    // gold Telequill accent stripe on top of the chassis
    const bar = new THREE.Mesh(
        new THREE.BoxGeometry(bodyW * 0.9, 0.35, 1.4),
        new THREE.MeshStandardMaterial({ color: 0xf0b429, emissive: 0xf0b429, emissiveIntensity: 0.25 })
    );
    bar.position.set(0, bodyH / 2 + 0.05, -3.2);
    g.add(bar);

    g.userData.deviceId = id;
    return g;
}

// ---- shorten an interface name for a compact end label ----
function shortPort(name) {
    return (name || '')
        .replace(/^TGigaEthernet/i, 'Te')
        .replace(/^TenGigE/i, 'Te')
        .replace(/^GigaEthernet/i, 'Gi')
        .replace(/^GigabitEthernet/i, 'Gi')
        .replace(/^FastEthernet/i, 'Fa')
        .replace(/^Ethernet/i, 'Et');
}

// ---- text label as a sprite ----
// Supersampled (SS): drawn 4x larger than displayed so it stays sharp zoomed in.
function makeLabel(text, down, scale) {
    scale = scale || 0.12;
    const SS = 4;
    const pad = 8 * SS, fs = 34 * SS;
    const cv = document.createElement('canvas');
    const ctx = cv.getContext('2d');
    ctx.font = fs + 'px sans-serif';
    const w = ctx.measureText(text).width;
    cv.width = w + pad * 2; cv.height = fs + pad * 2;
    ctx.font = fs + 'px sans-serif';
    ctx.fillStyle = 'rgba(20,23,28,0.85)';
    ctx.fillRect(0, 0, cv.width, cv.height);
    ctx.fillStyle = down ? '#ff9c9c' : '#e6e8ee';
    ctx.textBaseline = 'middle';
    ctx.fillText(text, pad, cv.height / 2);
    const tex = new THREE.CanvasTexture(cv);
    tex.anisotropy = MAXANISO;
    const spr = new THREE.Sprite(new THREE.SpriteMaterial({ map: tex, depthTest: false }));
    spr.scale.set(cv.width * scale / SS, cv.height * scale / SS, 1);
    return spr;
}

function postJson(url, payload) {
    const token = document.querySelector('meta[name="csrf-token"]');
    return fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': token ? token.content : '',
        },
        body: JSON.stringify(payload),
    }).then(r => r.json());
}

(async function () {
    let dev, links;
    try {
        dev = await postJson("{{ route('maps.getdevices') }}",
            { disabled: 0, disabled_alerts: null, url_type: 'links', group: group, highlight_node: 0 });
        links = await postJson("{{ route('maps.getdevicelinks') }}",
            { disabled: 0, disabled_alerts: null, group: group, link_types: linkTypes });
    } catch (e) {
        fail('{{ __('Failed to load topology data') }}: ' + e.message);
        return;
    }

    // Only devices with at least one link (same rule as the 2D map)
    const connected = {};
    Object.values(links).forEach(l => { connected[l.ldev] = 1; connected[l.rdev] = 1; });
    const ids = Object.keys(dev).filter(id => connected[id]);
    if (!ids.length) { alertBox.textContent = '{{ __('No linked devices to display') }}'; return; }
    alertBox.style.display = 'none';

    const W = host.clientWidth, H = host.clientHeight;
    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(50, W / H, 1, 5000);
    const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
    renderer.setSize(W, H);
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    host.appendChild(renderer.domElement);
    MAXANISO = renderer.capabilities.getMaxAnisotropy();

    scene.add(new THREE.AmbientLight(0xffffff, 0.85));
    const dl = new THREE.DirectionalLight(0xffffff, 0.75);
    dl.position.set(1, 1.5, 1);
    scene.add(dl);

    // Ring layout in 3D
    const N = ids.length;
    const R = Math.max(70, N * 14);
    const pos = {};
    ids.forEach((id, i) => {
        const a = (i / N) * Math.PI * 2;
        const y = (i % 2 ? 1 : -1) * Math.min(20, N * 1.5);
        pos[id] = new THREE.Vector3(R * Math.cos(a), y, R * Math.sin(a));
    });

    // Nodes first, so we know each port's real world position for wiring
    const pickables = [];
    const portWorld = {};
    const swById = {};
    ids.forEach(id => {
        const sw = buildSwitch(id);
        sw.position.copy(pos[id]);
        sw.lookAt(0, pos[id].y, 0);
        sw.userData.deviceName = dev[id].sname;
        swById[id] = sw;
        scene.add(sw);
        sw.updateMatrixWorld(true);
        portWorld[id] = {};
        sw.traverse(o => {
            if (!o.isMesh) return;
            pickables.push(o);
            if (o.userData.portName) {
                portWorld[id][o.userData.portName] = o.getWorldPosition(new THREE.Vector3());
            }
        });
        const lbl = makeLabel(dev[id].sname, !dev[id].status);
        lbl.position.copy(pos[id]).add(new THREE.Vector3(0, 9, 0));
        scene.add(lbl);
    });

    // Links: ONLY physical port-to-port cables. Each end is labelled with its
    // own port, and an arrow shows the direction. VLAN/MAC (SVI) adjacencies are
    // skipped here because they have no physical port and only add clutter.
    const lineMat = new THREE.LineBasicMaterial({ color: 0x9aa2b4, transparent: true, opacity: 0.7 });
    const lineMatDown = new THREE.LineBasicMaterial({ color: 0xe24b4a, transparent: true, opacity: 0.7 });
    const up = new THREE.Vector3(0, 1, 0);
    Object.values(links).forEach(l => {
        const parts = (l.ifnames || '').split('<>');
        const lname = (parts[0] || '').trim();
        const rname = (parts[1] || '').trim();
        const a = portWorld[l.ldev] && portWorld[l.ldev][lname];
        const b = portWorld[l.rdev] && portWorld[l.rdev][rname];
        if (!a || !b) { return; } // not a physical port on both ends -> skip

        const down = !!(l.style && l.style.dashes);
        const col = down ? 0xe24b4a : 0x9aa2b4;
        scene.add(new THREE.Line(new THREE.BufferGeometry().setFromPoints([a, b]), down ? lineMatDown : lineMat));

        // direction arrow, ~60% of the way from a to b
        const dir = b.clone().sub(a).normalize();
        const arrow = new THREE.Mesh(
            new THREE.ConeGeometry(1.3, 3.2, 14),
            new THREE.MeshStandardMaterial({ color: col, emissive: col, emissiveIntensity: 0.4 })
        );
        arrow.position.copy(a.clone().lerp(b, 0.6));
        arrow.quaternion.setFromUnitVectors(up, dir);
        arrow.renderOrder = 1;
        scene.add(arrow);

        // port name at each end, sitting just off its own switch
        const la = makeLabel(shortPort(lname), down, 0.05);
        la.position.copy(a.clone().lerp(b, 0.14)).add(new THREE.Vector3(0, 2.2, 0));
        scene.add(la);
        const lb = makeLabel(shortPort(rname), down, 0.05);
        lb.position.copy(b.clone().lerp(a, 0.14)).add(new THREE.Vector3(0, 2.2, 0));
        scene.add(lb);
    });

    camera.position.set(0, R * 0.55, R * 1.7);
    const controls = new OrbitControls(camera, renderer.domElement);
    controls.enableDamping = true;
    controls.autoRotate = false;
    controls.target.set(0, 0, 0);
    controls.enableZoom = true;
    controls.zoomSpeed = 2.2;
    controls.zoomToCursor = true;
    controls.minDistance = 3;      // allow zooming right up to a single port
    controls.maxDistance = R * 6;

    // Click a switch -> device page
    const ray = new THREE.Raycaster();
    const mouse = new THREE.Vector2();
    let downXY = null;
    const tip = document.getElementById('tq3d-tip');
    renderer.domElement.addEventListener('pointermove', e => {
        const rect = renderer.domElement.getBoundingClientRect();
        mouse.x = ((e.clientX - rect.left) / rect.width) * 2 - 1;
        mouse.y = -((e.clientY - rect.top) / rect.height) * 2 + 1;
        ray.setFromCamera(mouse, camera);
        const hits = ray.intersectObjects(pickables, false);
        let label = null;
        for (const h of hits) { if (h.object.userData.portName) { label = h.object.userData.portName; break; } }
        if (!label && hits.length) {
            let o = hits[0].object;
            while (o && o.userData.deviceName === undefined) o = o.parent;
            if (o) label = o.userData.deviceName;
        }
        if (label) {
            tip.textContent = label;
            tip.style.left = (e.clientX - rect.left + 12) + 'px';
            tip.style.top = (e.clientY - rect.top + 12) + 'px';
            tip.style.display = 'block';
            renderer.domElement.style.cursor = 'pointer';
        } else {
            tip.style.display = 'none';
            renderer.domElement.style.cursor = 'grab';
        }
    });
    // Camera fly-to-switch (double-click to zoom right in on a switch)
    let flyCamPos = null, flyTarget = null;
    function focusOnSwitch(id) {
        const p = pos[id];
        const outward = new THREE.Vector3(p.x, 0, p.z).normalize(); // switch front faces outward
        flyTarget = p.clone();
        flyCamPos = p.clone().add(outward.multiplyScalar(20)).add(new THREE.Vector3(0, 4, 0));
    }
    function switchAt(e) {
        const rect = renderer.domElement.getBoundingClientRect();
        mouse.x = ((e.clientX - rect.left) / rect.width) * 2 - 1;
        mouse.y = -((e.clientY - rect.top) / rect.height) * 2 + 1;
        ray.setFromCamera(mouse, camera);
        const hit = ray.intersectObjects(pickables, false)[0];
        if (!hit) { return null; }
        let o = hit.object;
        while (o && o.userData.deviceId === undefined) { o = o.parent; }
        return o ? o.userData.deviceId : null;
    }

    // Highlight a switch: a glowing gold box around it + fly the camera in
    let highlightObj = null;
    function highlightNode(id) {
        if (highlightObj) { scene.remove(highlightObj); highlightObj.geometry.dispose(); highlightObj.material.dispose(); highlightObj = null; }
        if (!id || !swById[id]) { return; }
        const sw = swById[id];
        const box = new THREE.Box3().setFromObject(sw);
        const size = box.getSize(new THREE.Vector3());
        const center = box.getCenter(new THREE.Vector3());
        const geo = new THREE.BoxGeometry(size.x * 1.12, size.y * 1.7, size.z * 1.35);
        const mat = new THREE.MeshBasicMaterial({
            color: 0xffd54a, transparent: true, opacity: 0.2,
            blending: THREE.AdditiveBlending, depthWrite: false,
        });
        highlightObj = new THREE.Mesh(geo, mat);
        highlightObj.position.copy(center);
        highlightObj.renderOrder = 0;
        scene.add(highlightObj);
        focusOnSwitch(id);
    }

    // Populate the Highlight-node dropdown (devices sorted by name)
    const hlSel = document.getElementById('tq3d-highlight');
    if (hlSel) {
        ids.slice().sort((a, b) => (dev[a].sname || '').localeCompare(dev[b].sname || ''))
            .forEach(id => {
                const o = document.createElement('option');
                o.value = id; o.textContent = dev[id].sname;
                hlSel.appendChild(o);
            });
        hlSel.addEventListener('change', () => highlightNode(hlSel.value));
    }
    let clickTimer = null;
    renderer.domElement.addEventListener('pointerdown', e => { downXY = [e.clientX, e.clientY]; });
    renderer.domElement.addEventListener('pointerup', e => {
        if (!downXY || Math.hypot(e.clientX - downXY[0], e.clientY - downXY[1]) > 5) { return; }
        const id = switchAt(e);
        if (id === null) { return; }
        if (clickTimer) {               // second click -> double-click: fly in
            clearTimeout(clickTimer); clickTimer = null;
            flyCamPos = null;           // reset any running fly
            focusOnSwitch(id);
        } else {                        // first click -> wait, then open device page
            clickTimer = setTimeout(() => {
                clickTimer = null;
                window.location.href = 'device/device=' + id + '/';
            }, 280);
        }
    });

    function animate() {
        requestAnimationFrame(animate);
        if (flyCamPos) {
            camera.position.lerp(flyCamPos, 0.12);
            controls.target.lerp(flyTarget, 0.12);
            if (camera.position.distanceTo(flyCamPos) < 0.6) { flyCamPos = null; flyTarget = null; }
        }
        if (highlightObj) {
            highlightObj.material.opacity = 0.16 + 0.12 * (0.5 + 0.5 * Math.sin(Date.now() / 300));
        }
        controls.update();
        renderer.render(scene, camera);
    }
    animate();

    window.addEventListener('resize', () => {
        host.style.height = Math.max(window.innerHeight - 170, 400) + 'px';
        const w = host.clientWidth, h = host.clientHeight;
        camera.aspect = w / h; camera.updateProjectionMatrix(); renderer.setSize(w, h);
    });
})();
</script>
@endsection
