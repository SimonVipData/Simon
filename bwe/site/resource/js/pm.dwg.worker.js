/* 查看圖紙：在 Web Worker 中解析 DWG（避開主頁面中覆蓋了內置 BigInt / Map 的舊腳本，也不會卡住界面） */
var ready = null;
function load(lib, cad) {
    if (!ready) {
        ready = Promise.all([import(lib + 'libredwg/dist/libredwg-web.js'), import(cad)]).then(function (m) {
            return m[0].LibreDwg.create(lib + 'libredwg/wasm').then(function (dwg) { return {m: m[0], dwg: dwg}; });
        });
        ready.catch(function () { ready = null; });
    }
    return ready;
}
self.onmessage = function (ev) {
    var q = ev.data;
    load(q.lib, q.cad).then(function (L) {
        var d = L.dwg.dwg_read_data(q.buf, L.m.Dwg_File_Type.DWG);
        if (!d) throw new Error('無法解析此 DWG 文件（可能是版本過新、加密或文件損壞）。可在 AutoCAD 中輸出 PDF 後再查看。');
        var db;
        try { db = L.dwg.convert(d); } finally { try { L.dwg.dwg_free(d); } catch (e) {} }
        self.postMessage({id: q.id, ok: true, res: self.PMCad.build(db)});
    }, function (e) {
        throw new Error('DWG 解析程序載入失敗，請檢查網絡後重試（' + (e && e.message ? e.message : e) + '）');
    }).catch(function (e) {
        self.postMessage({id: q.id, ok: false, msg: e && e.message ? e.message : String(e)});
    });
};
