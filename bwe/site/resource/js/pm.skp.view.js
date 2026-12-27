/* 查看圖紙 - SketchUp / Revit 3D 窗格（在 iframe 中運行，避開主頁面舊腳本覆蓋的 Map 等內置對象）：旋轉 / 平移 / 縮放、標準視圖、場景、距離 / 角度測量、導出圖片 */
import * as T from '../lib/skp/three.min.js';

var ORIGIN = location.origin, Q = new URLSearchParams(location.search), V = Q.get('v') || '1', RVT = Q.get('k') === 'rvt', APP = RVT ? 'Revit' : 'SketchUp';
function send(m, tr) { parent.postMessage(m, ORIGIN, tr || []); }

var renderer = new T.WebGLRenderer({antialias: true, preserveDrawingBuffer: true});
var cv = renderer.domElement, ov = document.createElement('canvas'), ctx = ov.getContext('2d');
ov.id = 'ov';
document.body.appendChild(cv); document.body.appendChild(ov);
var scene = new T.Scene(), camera = new T.PerspectiveCamera(35, 1, 0.001, 1e5);
scene.add(new T.AmbientLight(0xffffff, 1.4));
var sun = new T.DirectionalLight(0xffffff, 1.6);
camera.add(sun); camera.add(sun.target);
sun.position.set(0.35, 0.6, 0); sun.target.position.set(0, 0, -1);
scene.add(camera);
var controls = new T.OrbitControls(camera, cv);
controls.screenSpacePanning = true; controls.zoomToCursor = true;
controls.addEventListener('change', req);

var root = null, meshes = [], box = null, center = new T.Vector3(), radius = 1, info = null;
var dark = false, tool = 'pan', meas = [], curM = null, hover = null, unit = ['mm', 1000], raf = 0, dpr = 1, W = 1, H = 1;
var UNITS = {Millimeter: ['mm', 1000], Millimeters: ['mm', 1000], Centimeter: ['cm', 100], Centimeters: ['cm', 100], Meter: ['m', 1], Meters: ['m', 1],
    Inches: ['in', 39.37007874], Inch: ['in', 39.37007874], Feet: ['ft', 3.280839895], Foot: ['ft', 3.280839895]};
var VIEWS = {iso: [1, 0.8, 1], top: [0, 1, 1e-4], front: [0, 0, 1], back: [0, 0, -1], left: [-1, 0, 0], right: [1, 0, 0]};

function bg() { renderer.setClearColor(dark ? 0x2b3036 : 0xffffff, 1); document.body.style.background = dark ? '#2b3036' : '#fff'; req(); }
function resize() {
    W = Math.max(1, innerWidth); H = Math.max(1, innerHeight); dpr = window.devicePixelRatio || 1;
    renderer.setPixelRatio(dpr); renderer.setSize(W, H);
    ov.width = Math.round(W * dpr); ov.height = Math.round(H * dpr); ov.style.width = W + 'px'; ov.style.height = H + 'px';
    camera.aspect = W / H; camera.updateProjectionMatrix();
    req();
}
function req() { if (!raf) raf = requestAnimationFrame(draw); }
function draw() {
    raf = 0;
    var d = camera.position.distanceTo(controls.target);
    camera.near = Math.max(radius * 1e-4, d * 2e-3); camera.far = d + radius * 4;
    camera.updateProjectionMatrix();
    renderer.render(scene, camera);
    drawOv();
}

// ---------- 載入 ----------
function fail(msg) { send({ev: 'error', msg: msg}); }
function open(buf) {
    var w;
    try { w = new Worker(new URL((RVT ? 'pm.rvt.worker.js' : 'pm.skp.worker.js') + '?v=' + V, import.meta.url), {type: 'module'}); } catch (e) { return fail('瀏覽器版本過舊，不支持查看 ' + APP + ' 模型，請升級瀏覽器'); }
    w.onmessage = function (ev) {
        var r = ev.data;
        w.terminate();
        if (r.ok) return loadGlb(r.glb, r.info, r.thumb);
        var why = APP + ' 模型解析失敗：' + (r.msg || '未知錯誤');
        if (!r.thumb) return fail(why);
        showThumb(r.thumb, why);
    };
    w.onerror = function (e) { w.terminate(); fail(APP + ' 解析程序出錯：' + (e.message || '請刷新頁面後重試')); };
    w.postMessage({buf: buf}, [buf]);
}
function showThumb(th, why) {
    var u = URL.createObjectURL(new Blob([th.data], {type: th.type}));
    cv.style.display = 'none';
    document.body.insertAdjacentHTML('beforeend', '<div style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:10px;box-sizing:border-box;">' +
        '<img style="max-width:100%;max-height:80%;object-fit:contain;" src="' + u + '"/><div style="margin-top:8px;color:#b71c1c;text-align:center;line-height:20px;"></div></div>');
    document.querySelector('div div').textContent = why + '。以下是 ' + APP + ' 保存在文件中的預覽圖，不能旋轉或測量；可按「下載」用 ' + APP + ' 打開。';
    send({ev: 'loaded', thumb: true, info: {}});
}
function loadGlb(glb, inf, th) {
    new T.GLTFLoader().parse(glb, '', function (g) {
        root = g.scene; info = inf;
        var tris = 0, eg = {}, edgeMat = new T.LineBasicMaterial({color: 0x1a1a1a});
        root.traverse(function (o) {
            if (!o.isMesh) return;
            meshes.push(o);
            tris += (o.geometry.index ? o.geometry.index.count : o.geometry.attributes.position.count) / 3;
            (Array.isArray(o.material) ? o.material : [o.material]).forEach(function (m) {
                m.side = T.DoubleSide; m.polygonOffset = true; m.polygonOffsetFactor = 1; m.polygonOffsetUnits = 1;
            });
        });
        if (!meshes.length) return th ? showThumb(th, '文件中沒有可顯示的 3D 構件') : fail('模型中沒有可顯示的面');
        if (tris < 800000) meshes.forEach(function (o) {
            var k = o.geometry.uuid, e = eg[k] || (eg[k] = new T.EdgesGeometry(o.geometry, 20)), ls = new T.LineSegments(e, edgeMat);
            ls.raycast = function () {};
            o.add(ls);
        });
        scene.add(root);
        box = new T.Box3().setFromObject(root);
        var sp = box.getBoundingSphere(new T.Sphere());
        center.copy(sp.center); radius = sp.radius || 1;
        unit = UNITS[inf.units] || ['mm', 1000];
        if (inf.camera && inf.camera.eye) applyCam(inf.camera); else view('iso');
        send({ev: 'loaded', info: {version: inf.version, units: unit[0], pages: inf.pages.map(function (p) { return p.name; }), tris: Math.round(tris), edges: tris < 800000, storeys: inf.storeys, elements: inf.elements}});
    }, function (e) { fail('模型顯示失敗：' + (e && e.message || e)); });
}

// ---------- 視圖 ----------
function fitDir(dir) {
    var d = new T.Vector3().fromArray(dir);
    if (d.lengthSq() < 1e-12) d.set(1, 0.8, 1);
    d.normalize();
    var dist = radius / Math.sin(camera.fov * Math.PI / 360) * 1.05 / Math.min(1, camera.aspect);
    camera.up.set(0, 1, 0);
    camera.position.copy(center).addScaledVector(d, dist);
    controls.target.copy(center);
    camera.lookAt(center);
    controls.update(); req();
}
function view(v) { if (VIEWS[v]) fitDir(VIEWS[v]); }
function fit() { fitDir(camera.position.clone().sub(controls.target).toArray()); }
function applyCam(c) {
    var e = new T.Vector3().fromArray(c.eye), t = new T.Vector3().fromArray(c.target), d = e.clone().sub(t), l = d.length();
    if (c.parallel || !(l > 1e-6) || l > radius * 20) return fitDir(d.toArray());
    camera.up.set(0, 1, 0);
    camera.position.copy(e); controls.target.copy(t); camera.lookAt(t);
    controls.update(); req();
}
function zoom(k) {
    var d = camera.position.clone().sub(controls.target);
    camera.position.copy(controls.target).addScaledVector(d, 1 / k);
    controls.update(); req();
}

// ---------- 測量 ----------
var ray = new T.Raycaster(), NEED = {dist: 2, angle: 3};
function scr(p) { var v = p.clone().project(camera); return v.z > 1 ? null : [(v.x + 1) / 2 * W, (1 - v.y) / 2 * H]; }
function pick(x, y) {
    if (!meshes.length) return null;
    ray.setFromCamera(new T.Vector2(x / W * 2 - 1, 1 - y / H * 2), camera);
    var h = ray.intersectObjects(meshes, false)[0];
    if (!h) return null;
    var best = null, bd = 12;
    if (h.face) {
        var pos = h.object.geometry.attributes.position;
        [h.face.a, h.face.b, h.face.c].forEach(function (i) {
            var w = new T.Vector3().fromBufferAttribute(pos, i).applyMatrix4(h.object.matrixWorld), s = scr(w);
            if (!s) return;
            var d = Math.hypot(s[0] - x, s[1] - y);
            if (d < bd) { bd = d; best = w; }
        });
    }
    return best ? {p: best, v: 1} : {p: h.point.clone(), v: 0};
}
function nfmt(v) {
    var a = Math.abs(v);
    if (a >= 1000) return v.toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    return a >= 100 ? v.toFixed(1) : (a >= 1 ? v.toFixed(2) : (a ? v.toPrecision(3) : '0'));
}
function len(m) {
    var s = nfmt(m * unit[1]) + ' ' + unit[0];
    return unit[0] === 'in' || unit[0] === 'ft' ? s + '（' + nfmt(m * 1000) + ' mm）' : s;
}
function text(m, p) {
    p = p || m.p;
    if (m.t === 'dist' && p.length >= 2) return len(p[0].distanceTo(p[1]));
    if (m.t === 'angle' && p.length >= 3) {
        var a = p[0].clone().sub(p[1]), b = p[2].clone().sub(p[1]);
        if (!a.lengthSq() || !b.lengthSq()) return '';
        return (a.angleTo(b) * 180 / Math.PI).toFixed(1) + '°';
    }
    return '';
}
function label(x, y, t) {
    ctx.font = '13px Arial,"Microsoft JhengHei","PingFang TC",sans-serif';
    var w = ctx.measureText(t).width + 12;
    ctx.fillStyle = 'rgba(0,0,0,.75)'; ctx.fillRect(x - w / 2, y - 24, w, 20);
    ctx.fillStyle = '#fff'; ctx.textBaseline = 'middle'; ctx.textAlign = 'center'; ctx.fillText(t, x, y - 14);
}
function drawM(m, pts) {
    var S = pts.map(scr);
    if (S.some(function (s) { return !s; })) return;
    ctx.strokeStyle = ctx.fillStyle = '#e53935'; ctx.lineWidth = 2;
    ctx.beginPath();
    S.forEach(function (s, i) { if (i) ctx.lineTo(s[0], s[1]); else ctx.moveTo(s[0], s[1]); });
    ctx.stroke();
    S.forEach(function (s) { ctx.beginPath(); ctx.arc(s[0], s[1], 3.5, 0, 7); ctx.fill(); });
    var t = text(m, pts);
    if (!t) return;
    if (m.t === 'dist') label((S[0][0] + S[1][0]) / 2, (S[0][1] + S[1][1]) / 2, t);
    else if (S.length >= 3) label(S[1][0], S[1][1] - 6, t);
}
function drawOv() {
    ctx.setTransform(1, 0, 0, 1, 0, 0); ctx.clearRect(0, 0, ov.width, ov.height);
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    meas.forEach(function (m) { drawM(m, m.p); });
    if (curM) drawM(curM, hover ? curM.p.concat([hover.p]) : curM.p);
    if (hover && NEED[tool]) {
        var s = scr(hover.p);
        if (s) {
            ctx.lineWidth = 2; ctx.strokeStyle = hover.v ? '#2e7d32' : '#1565c0';
            ctx.beginPath();
            if (hover.v) ctx.rect(s[0] - 6, s[1] - 6, 12, 12); else ctx.arc(s[0], s[1], 6, 0, 7);
            ctx.stroke();
        }
    }
}
function addPoint(h) {
    if (!curM) curM = {t: tool, p: []};
    curM.p.push(h.p);
    if (curM.p.length >= NEED[curM.t]) { meas.push(curM); send({ev: 'meas', text: (curM.t === 'dist' ? '距離：' : '角度：') + text(curM)}); curM = null; }
    req();
}
function undo() {
    if (curM && curM.p.length) { curM.p.pop(); if (!curM.p.length) curM = null; }
    else if (meas.length) meas.pop();
    else send({ev: 'tip', text: '沒有可撤銷的測量'});
    req();
}
function setTool(t) {
    tool = t; curM = null; hover = null;
    cv.style.cursor = NEED[t] ? 'crosshair' : 'grab';
    req();
}

var down = null, hq = null;
cv.addEventListener('pointerdown', function (e) { send({ev: 'focus'}); down = {x: e.clientX, y: e.clientY, b: e.button}; });
cv.addEventListener('pointerup', function (e) {
    var d = down; down = null;
    if (!d || d.b !== 0 || !NEED[tool] || Math.abs(e.clientX - d.x) + Math.abs(e.clientY - d.y) > 5) return;
    var h = pick(e.clientX, e.clientY);
    if (h) addPoint(h); else send({ev: 'tip', text: '請點擊在模型的面上'});
});
cv.addEventListener('pointermove', function (e) {
    if (!NEED[tool] || e.buttons) { if (hover) { hover = null; req(); } return; }
    if (e.pointerType !== 'mouse') return;
    var first = !hq;
    hq = [e.clientX, e.clientY];
    if (first) requestAnimationFrame(function () { hover = pick(hq[0], hq[1]); hq = null; req(); });
});
cv.addEventListener('pointerleave', function () { if (hover) { hover = null; req(); } });
cv.addEventListener('dblclick', function () { if (!NEED[tool] && root) fit(); });
addEventListener('keydown', function (e) {
    if (e.keyCode === 27) { curM = null; req(); }
    else if (e.keyCode === 90 && (e.ctrlKey || e.metaKey)) { e.preventDefault(); undo(); }
});

function png() {
    draw();
    var c = document.createElement('canvas'), x = c.getContext('2d');
    c.width = cv.width; c.height = cv.height;
    x.fillStyle = dark ? '#2b3036' : '#fff'; x.fillRect(0, 0, c.width, c.height);
    if (cv.style.display !== 'none') x.drawImage(cv, 0, 0);
    x.drawImage(ov, 0, 0);
    c.toBlob(function (b) { if (b) send({ev: 'png', blob: b}); }, 'image/png');
}

addEventListener('message', function (ev) {
    if (ev.source !== parent || ev.origin !== ORIGIN || !ev.data) return;
    var q = ev.data;
    if (q.cmd === 'open') open(q.buf);
    else if (q.cmd === 'tool') setTool(q.t);
    else if (q.cmd === 'view') view(q.v);
    else if (q.cmd === 'scene') { if (info && info.pages[q.i]) applyCam(info.pages[q.i]); }
    else if (q.cmd === 'fit') { if (root) fit(); }
    else if (q.cmd === 'zoom') { if (root) zoom(q.k); }
    else if (q.cmd === 'bg') { dark = !!q.dark; bg(); }
    else if (q.cmd === 'undo') undo();
    else if (q.cmd === 'clear') { meas = []; curM = null; req(); }
    else if (q.cmd === 'png') png();
});
addEventListener('resize', resize);
resize(); bg();
send({ev: 'ready'});
