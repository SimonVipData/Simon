/* 查看圖紙 - Revit RVT 解析 Worker：rvt-rs（WASM）讀取模型並轉為 GLB；讀不了或沒有 3D 構件時回傳文件內的預覽圖 */
import init, {fileMetadata, openRvtBytesWithDiagnosticsModeAndOpenLimits, modelToGlb} from '../lib/rvt/rvt.js';
import {openFile, tryThumbnail} from '../lib/rvt/rvtinfo.min.js';

var V = new URL(import.meta.url).searchParams.get('v') || '1';

async function thumb(bytes) {
    try {
        var t = await tryThumbnail(await openFile(new Blob([bytes])));
        if (t.ok && t.data && t.data.size > 0) return {data: await t.data.arrayBuffer(), type: t.data.type || 'image/png'};
    } catch (e) {}
    return null;
}
function errMsg(e) { return String(e && e.message || e || '未知錯誤').slice(0, 300); }

self.onmessage = async function (ev) {
    var bytes = new Uint8Array(ev.data.buf), info = {version: '', units: 'Millimeters', pages: [], storeys: 0, elements: 0};
    try {
        await init({module_or_path: new URL('../lib/rvt/rvt_bg.wasm?v=' + V, import.meta.url)});
    } catch (e) {
        return self.postMessage({ok: false, msg: '解析程序載入失敗：' + errMsg(e), thumb: await thumb(bytes)});
    }
    try { var md = fileMetadata(bytes); if (md && md.revit_version) info.version = 'Revit ' + md.revit_version; } catch (e) {}
    var glb;
    try {
        var r = openRvtBytesWithDiagnosticsModeAndOpenLimits(bytes, 'scaffold', null, null), m = r && r.model;
        if (!m) throw new Error('文件中沒有模型數據');
        info.storeys = (m.building_storeys || []).length;
        info.elements = (m.entities || []).length;
        glb = modelToGlb(m);
    } catch (e) {
        return self.postMessage({ok: false, msg: errMsg(e), thumb: await thumb(bytes)});
    }
    var th = await thumb(bytes), tr = [glb.buffer];
    if (th) tr.push(th.data);
    self.postMessage({ok: true, glb: glb.buffer, info: info, thumb: th}, tr);
};
