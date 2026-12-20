/* 查看圖紙 - SketchUp（.skp）解析：OpenSKP 讀取模型 → GLB（保留組件實例、帶貼圖）；讀不了時取文件內的預覽縮略圖 */
import { parseSkp, buildInstancedScene, toInstancedGLB, extractThumbnail } from '../lib/skp/openskp.min.js';

function inch2m(p) { return p ? [p[0] * 0.0254, p[2] * 0.0254, -p[1] * 0.0254] : null; }
function vec(p) { return p ? [p[0], p[2], -p[1]] : null; }

self.onmessage = function (ev) {
    var q = ev.data, buf = new Uint8Array(q.buf), err = null, m = null, glb = null;
    try {
        m = parseSkp(buf);
        glb = toInstancedGLB(buildInstancedScene(buf), {textures: true});
    } catch (e) { err = e; }
    if (!glb) {
        var th = null;
        try { th = extractThumbnail(buf); } catch (e) {}
        self.postMessage({ok: false, msg: err && err.message ? err.message : String(err), thumb: th ? {data: th.data, type: th.mimeType} : null});
        return;
    }
    var pages = [];
    (m.pages || []).forEach(function (p) {
        if (p.eye && p.target) pages.push({name: p.name, eye: inch2m(p.eye), target: inch2m(p.target), up: vec(p.up), parallel: !!p.parallel});
    });
    var cam = m.camera ? {eye: inch2m(m.camera.eye), target: inch2m(m.camera.target), up: vec(m.camera.up), parallel: !!m.camera.parallel} : null;
    self.postMessage({ok: true, glb: glb.buffer, info: {version: String(m.version || '').replace(/[{}]/g, ''), units: m.units || '', pages: pages, camera: cam}}, [glb.buffer]);
};
