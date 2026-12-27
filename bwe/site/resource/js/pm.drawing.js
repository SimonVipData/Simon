/* 工程實務 - 查看圖紙：PDF（pdf.js）放大縮小 / 翻頁 / 旋轉，DWG（libredwg-web 解析 + pm.cad.js 繪製），SketchUp SKP（iframe 內 OpenSKP + three.js 3D 顯示），Revit RVT（iframe 內 rvt-rs WASM + three.js 3D 顯示），單屏 / 左右 / 上下 / 4 / 8 / 9 / 16 分屏，標注（保存共享）、測量（距離 / 面積 / 角度，比例校準） */
var PMDraw = (function ($) {
    'use strict';
    var LIB = 'resource/lib/', pdfP = null, VER = '1';
    function abs(u) { return new URL(u, location.href).href; }
    function dynImport(u) { return (new Function('u', 'return import(u)'))(u); }
    function pdfLib() {
        if (!pdfP) pdfP = dynImport(abs(LIB + 'pdfjs/pdf.min.js')).then(function (m) {
            m.GlobalWorkerOptions.workerSrc = abs(LIB + 'pdfjs/pdf.worker.min.js');
            return m;
        });
        return pdfP;
    }
    var worker = null, jobs = {}, jobId = 0;
    /** DWG 在 Web Worker 中解析：主頁面的舊腳本覆蓋了內置 BigInt / Map，解析程序在主線程中無法運行 */
    function dwgParse(buf) {
        return new Promise(function (ok, no) {
            if (!worker) {
                try { worker = new Worker(abs('resource/js/pm.dwg.worker.js?v=' + VER), {type: 'module'}); } catch (e) { return no(new Error('瀏覽器版本過舊，不支持查看 DWG，請升級瀏覽器')); }
                worker.onmessage = function (ev) {
                    var j = jobs[ev.data.id];
                    if (!j) return;
                    delete jobs[ev.data.id];
                    if (ev.data.ok) j.ok(ev.data.res); else j.no(new Error(ev.data.msg));
                };
                worker.onerror = function (e) {
                    var all = jobs; jobs = {}; worker = null;
                    $.each(all, function (k, j) { j.no(new Error('DWG 解析程序出錯：' + (e.message || '請刷新頁面後重試'))); });
                };
            }
            var id = ++jobId;
            jobs[id] = {ok: ok, no: no};
            worker.postMessage({id: id, buf: buf, lib: abs(LIB), cad: abs('resource/js/pm.cad.js?v=' + VER)}, [buf]);
        });
    }
    function extOf(n) { var m = /\.([a-z0-9]+)$/i.exec(n || ''); return m ? m[1].toLowerCase() : ''; }
    function fsz(b) { return b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }

    var TOOLS = {pan: '拖動平移圖紙，滾輪或雙指縮放，雙擊適合窗口', sel: '點擊選中標注或測量，按「刪除」或 Delete 鍵刪除',
        arrow: '按住拖動畫箭頭', line: '按住拖動畫直線', rect: '按住拖動畫矩形', ellipse: '按住拖動畫圓 / 橢圓', cloud: '按住拖動畫雲線',
        pen: '按住拖動自由畫線', text: '點擊要放置文字的位置',
        dist: '按住從起點拖到終點量距離', area: '逐點點擊多邊形頂點，雙擊或點回起點結束', angle: '依次點擊三點：起點、角的頂點、終點',
        cal: '沿一段已知長度的線（例如尺寸線）拖動，然後輸入它的實際長度'};
    var TOOLS3D = {pan: '3D 模型：左鍵拖動旋轉，右鍵或 Shift + 拖動平移，滾輪縮放；手機單指旋轉、雙指縮放平移；雙擊回到全景',
        dist: '3D 測量距離：依次點擊兩點（靠近角點時自動吸附，綠框），拖動仍可旋轉模型', angle: '3D 測量角度：依次點擊三點：起點、角的頂點、終點'};
    TOOLS3D.sel = TOOLS3D.pan;
    var DRAG = {arrow: 1, line: 1, rect: 1, ellipse: 1, cloud: 1, pen: 1, dist: 1, cal: 1}, CLICK = {area: 1, angle: 1};
    var MEAS = {dist: 1, area: 1, angle: 1, cal: 1};
    var UNITS = {1: 'in', 2: 'ft', 4: 'mm', 5: 'cm', 6: 'm', 14: 'dm'}, TO_MM = {mm: 1, cm: 10, dm: 100, m: 1000, 'in': 25.4, ft: 304.8};
    function dist(a, b) { return Math.sqrt(Math.pow(a[0] - b[0], 2) + Math.pow(a[1] - b[1], 2)); }
    function segDist(q, a, b) {
        var dx = b[0] - a[0], dy = b[1] - a[1], l = dx * dx + dy * dy, t = l ? ((q[0] - a[0]) * dx + (q[1] - a[1]) * dy) / l : 0;
        t = Math.max(0, Math.min(1, t));
        return dist(q, [a[0] + t * dx, a[1] + t * dy]);
    }
    function nfmt(v) {
        var a = Math.abs(v);
        if (a >= 1000) return v.toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        return a >= 100 ? v.toFixed(1) : (a >= 1 ? v.toFixed(2) : (a ? v.toPrecision(3) : '0'));
    }
    function cloud(c, a, b) {
        var x0 = Math.min(a[0], b[0]), y0 = Math.min(a[1], b[1]), x1 = Math.max(a[0], b[0]), y1 = Math.max(a[1], b[1]);
        var r = Math.max(4, Math.min(14, Math.min(x1 - x0, y1 - y0) / 4)), pts = [[x0, y0], [x1, y0], [x1, y1], [x0, y1], [x0, y0]];
        c.moveTo(x0, y0);
        for (var i = 0; i < 4; i++) {
            var p = pts[i], q = pts[i + 1], n = Math.max(1, Math.round(dist(p, q) / (2 * r))), dx = (q[0] - p[0]) / n, dy = (q[1] - p[1]) / n;
            for (var j = 0; j < n; j++) {
                var sx = p[0] + dx * j, sy = p[1] + dy * j;
                c.quadraticCurveTo(sx + dx / 2 + dy * 0.9, sy + dy / 2 - dx * 0.9, sx + dx, sy + dy);
            }
        }
    }
    function label(c, x, y, t) {
        c.save();
        c.shadowBlur = 0;
        c.font = '13px Arial,"Microsoft JhengHei","PingFang TC",sans-serif';
        var w = c.measureText(t).width + 12;
        c.fillStyle = 'rgba(0,0,0,.75)'; c.fillRect(x - w / 2, y - 24, w, 20);
        c.fillStyle = '#fff'; c.textBaseline = 'middle'; c.textAlign = 'center'; c.fillText(t, x, y - 14);
        c.restore();
    }
    function saveBlob(b, name) {
        var u = URL.createObjectURL(b), l = document.createElement('a');
        l.href = u; l.download = name; document.body.appendChild(l); l.click(); l.remove();
        setTimeout(function () { URL.revokeObjectURL(u); }, 5000);
    }

    /** 一個看圖窗格 */
    function Pane($host, owner) {
        var me = this;
        this.owner = owner;
        this.$el = $('<div class="dv-pane"/>').appendTo($host);
        this.$bar = $('<div class="dv-bar"/>').appendTo(this.$el).html(
            '<a class="dv-b" data-a="sys" title="打開系統中已上傳的圖紙">系統文件</a>' +
            '<label class="dv-b" title="從本機選擇文件（只在瀏覽器中打開，不會上傳；標注不會保存）">本地文件<input type="file" accept=".pdf,.dwg,.dxf,.skp,.rvt" style="display:none;"/></label>' +
            '<span class="dv-name">未打開圖紙</span>' +
            '<span class="dv-tools">' +
            '<a class="dv-b" data-a="out" title="縮小">－</a><span class="dv-zoom">-</span><a class="dv-b" data-a="in" title="放大">＋</a>' +
            '<a class="dv-b" data-a="fit" title="適合窗口（雙擊圖紙也可以）">適合窗口</a>' +
            '<span class="dv-pdf"><a class="dv-b" data-a="prev" title="上一頁">◀</a><input class="dv-pg" type="text"/>/<span class="dv-pgn">1</span><a class="dv-b" data-a="next" title="下一頁">▶</a>' +
            '<a class="dv-b" data-a="rot" title="順時針旋轉 90°">旋轉</a></span>' +
            '<span class="dv-cad"><select class="dv-lay" title="模型 / 布局"></select><a class="dv-b" data-a="bg" title="切換黑底 / 白底">黑底</a></span>' +
            '<span class="dv-skp"><select class="dv-sv" title="標準視圖"><option value="">視圖…</option><option value="iso">等軸</option><option value="top">頂視</option><option value="front">前視</option><option value="back">後視</option><option value="left">左視</option><option value="right">右視</option></select>' +
            '<select class="dv-sc" title="SketchUp 場景"></select><a class="dv-b" data-a="bg" title="切換白底 / 黑底">白底</a></span>' +
            '<a class="dv-b" data-a="dl" title="下載原文件">下載</a>' +
            '</span>');
        this.$wrap = $('<div class="dv-view"/>').appendTo(this.$el);
        this.cv = $('<canvas/>').appendTo(this.$wrap)[0];
        this.ov = $('<canvas class="dv-ov"/>').appendTo(this.$wrap)[0];
        this.ov.style.cursor = owner.cursor || 'grab';
        this.$msg = $('<div class="dv-msg"/>').appendTo(this.$wrap).html('請點擊「系統文件」或「本地文件」打開 PDF / DWG 圖紙或 SketchUp（SKP）/ Revit（RVT）模型<br/><span>滾輪或雙指縮放，拖動平移，雙擊適合窗口</span>');
        this.view = {s: 1, tx: 0, ty: 0};
        this.kind = null; this.dark = true; this.rot = 0; this.lay = -1;
        this.marks = []; this.meas = []; this.cur = null; this.selm = null; this.hover = null; this.cal = null;
        this.$el.find('.dv-tools').hide();
        this.$bar.on('click', '.dv-b[data-a]', function () { me.owner.activate(me); me.act($(this).data('a')); });
        this.$bar.find('input[type=file]').on('change', function () {
            var f = this.files && this.files[0];
            if (f) me.open({name: f.name, size: f.size, blob: f});
            this.value = '';
        });
        this.$bar.find('.dv-pg').on('change', function () { me.page(parseInt(this.value, 10) || 1); });
        this.$bar.find('.dv-lay').on('change', function () { me.cadShow(+this.value); });
        this.$bar.find('.dv-sv').on('change', function () { if (this.value) me.post({cmd: 'view', v: this.value}); this.value = ''; });
        this.$bar.find('.dv-sc').on('change', function () { if (this.value !== '') me.post({cmd: 'scene', i: +this.value}); this.value = ''; });
        this.bind();
        this.ro = window.ResizeObserver ? new ResizeObserver(function () { me.resize(); }) : null;
        if (this.ro) this.ro.observe(this.$wrap[0]); else $(window).on('resize', function () { me.resize(); });
        this.resize();
    }
    Pane.prototype.msg = function (html) { this.$msg.html(html || '').toggle(!!html); };
    Pane.prototype.resize = function () {
        var w = this.$wrap.width(), h = this.$wrap.height(), dpr = window.devicePixelRatio || 1;
        if (!w || !h) return;
        var ow = this.cw, oh = this.ch;
        this.cw = w; this.ch = h; this.dpr = dpr;
        var me = this;
        $.each([this.cv, this.ov], function (i, c) {
            c.width = Math.round(w * dpr); c.height = Math.round(h * dpr);
            c.style.width = w + 'px'; c.style.height = h + 'px';
        });
        if (ow && oh) { this.view.tx += (w - ow) / 2; this.view.ty += (h - oh) / 2; }
        if (!this.kind) this.drawOv();
        me.redraw(true);
    };
    Pane.prototype.bind = function () {
        var me = this, cv = this.ov, pts = {}, last = null, down = null;
        function list() { return Object.keys(pts).map(function (k) { return pts[k]; }); }
        function pos(e) { var r = cv.getBoundingClientRect(); return {x: e.clientX - r.left, y: e.clientY - r.top}; }
        $(cv).on('pointerdown', function (ev) {
            var e = ev.originalEvent, q = pos(e);
            me.owner.activate(me);
            if (!me.kind) return;
            cv.setPointerCapture && cv.setPointerCapture(e.pointerId);
            pts[e.pointerId] = q;
            last = null;
            if (list().length > 1) {
                if (me.cur && DRAG[me.cur.t]) { me.cur = null; me.drawOv(); }
                down = null;
                return;
            }
            var t = me.owner.tool;
            down = {x: q.x, y: q.y, t: t, moved: false};
            if (DRAG[t]) {
                var d = me.toDoc(q.x, q.y);
                me.cur = {t: t, p: t === 'pen' ? d.slice() : d.concat(d), c: me.owner.color, w: me.owner.width};
                down.draw = true;
            }
        }).on('pointermove', function (ev) {
            var e = ev.originalEvent, q = pos(e);
            if (!me.kind) return;
            if (me.cur && CLICK[me.cur.t]) { me.hover = me.toDoc(q.x, q.y); if (!pts[e.pointerId]) me.drawOv(); }
            if (!pts[e.pointerId]) return;
            pts[e.pointerId] = q;
            if (down && Math.abs(q.x - down.x) + Math.abs(q.y - down.y) > 4) down.moved = true;
            if (down && down.draw && me.cur) {
                var d = me.toDoc(q.x, q.y), p = me.cur.p;
                if (me.cur.t === 'pen') {
                    var lp = me.toScr(p[p.length - 2], p[p.length - 1]);
                    if (Math.abs(lp[0] - q.x) + Math.abs(lp[1] - q.y) >= 3 && p.length < 40000) p.push(d[0], d[1]);
                } else { p[2] = d[0]; p[3] = d[1]; }
                me.drawOv();
                return;
            }
            var l = list(), cur;
            if (l.length === 1) cur = {x: l[0].x, y: l[0].y, d: 0};
            else cur = {x: (l[0].x + l[1].x) / 2, y: (l[0].y + l[1].y) / 2, d: dist([l[0].x, l[0].y], [l[1].x, l[1].y])};
            if (last && last.n === l.length) {
                me.view.tx += cur.x - last.x; me.view.ty += cur.y - last.y;
                if (cur.d && last.d) me.zoomAt(cur.d / last.d, cur.x, cur.y, true);
                me.redraw();
            }
            last = cur; last.n = l.length;
        }).on('pointerup pointercancel', function (ev) {
            var e = ev.originalEvent, q = pos(e), d0 = down;
            delete pts[e.pointerId];
            last = null;
            if (!d0 || list().length) return;
            down = null;
            if (ev.type === 'pointercancel') { if (d0.draw) { me.cur = null; me.drawOv(); } return; }
            if (d0.draw) return me.finishDrag();
            if (!d0.moved) me.click(d0.t, q.x, q.y);
        }).on('wheel', function (ev) {
            var e = ev.originalEvent;
            if (!me.kind) return;
            e.preventDefault();
            var r = cv.getBoundingClientRect();
            me.zoomAt(Math.pow(1.0015, -Math.max(-300, Math.min(300, e.deltaY * (e.deltaMode === 1 ? 30 : 1)))), e.clientX - r.left, e.clientY - r.top);
        }).on('dblclick', function () { if (me.owner.tool === 'pan' || me.owner.tool === 'sel') me.fit(); });
        cv.style.touchAction = 'none';
    };
    Pane.prototype.zoomAt = function (k, x, y, noDraw) {
        var v = this.view, ns = Math.max(this.minS || 1e-9, Math.min(this.maxS || 1e9, v.s * k));
        k = ns / v.s;
        v.tx = x - (x - v.tx) * k; v.ty = y - (y - v.ty) * k; v.s = ns;
        if (!noDraw) this.redraw();
    };
    Pane.prototype.act = function (a) {
        var me = this;
        if (a === 'sys') return this.owner.pick(function (f) { me.open(f); });
        if (!this.kind) return;
        if (this.kind === 'skp' && a !== 'dl') {
            if (a === 'in' || a === 'out') this.post({cmd: 'zoom', k: a === 'in' ? 1.25 : 0.8});
            else if (a === 'fit') this.post({cmd: 'fit'});
            else if (a === 'bg') { this.dark3 = !this.dark3; this.$bar.find('.dv-skp [data-a=bg]').text(this.dark3 ? '黑底' : '白底'); this.post({cmd: 'bg', dark: this.dark3}); }
            return;
        }
        if (a === 'in') this.zoomAt(1.25, this.cw / 2, this.ch / 2);
        else if (a === 'out') this.zoomAt(0.8, this.cw / 2, this.ch / 2);
        else if (a === 'fit') this.fit();
        else if (a === 'prev') this.page(this.pg - 1);
        else if (a === 'next') this.page(this.pg + 1);
        else if (a === 'rot') { this.rot = (this.rot + 90) % 360; this.page(this.pg); }
        else if (a === 'bg') { this.dark = !this.dark; this.$bar.find('.dv-cad [data-a=bg]').text(this.dark ? '黑底' : '白底'); this.redraw(true); }
        else if (a === 'dl') {
            if (this.file.url) window.open(this.file.url);
            else saveBlob(this.file.blob, this.file.name);
        }
    };
    Pane.prototype.reset = function () {
        if (this.task) { try { this.task.cancel(); } catch (e) {} this.task = null; }
        if (this.pdf) { try { this.pdf.destroy(); } catch (e) {} }
        this.pdf = null; this.cad = null; this.kind = null; this.snap = null; this.rot = 0; this.lay = -1;
        this.marks = []; this.meas = []; this.cur = null; this.selm = null; this.hover = null; this.cal = null;
        if (this.$fr) { $(window).off('message.' + this.fid); this.$fr.remove(); this.$fr = null; $([this.cv, this.ov]).show(); }
        var c = this.cv.getContext('2d'); c.setTransform(1, 0, 0, 1, 0, 0); c.clearRect(0, 0, this.cv.width, this.cv.height);
        this.drawOv();
    };
    Pane.prototype.open = function (f) {
        var me = this, ext = extOf(f.name), seq = (this.seq = (this.seq || 0) + 1);
        this.reset();
        this.file = f;
        this.owner.activate(this);
        this.$bar.find('.dv-name').text(f.name).attr('title', f.name + (f.src ? '\n來源：' + f.src : '') + (f.size ? '\n大小：' + fsz(f.size) : ''));
        this.$el.find('.dv-tools').hide();
        if (ext === 'dxf') return this.msg('暫不支持 DXF 格式，請在 AutoCAD 中另存為 DWG 或輸出 PDF 後再查看。<br/><span>可按「下載」用本機軟件打開。</span>'), this.$el.find('.dv-tools').show().find('.dv-pdf,.dv-cad,.dv-skp,.dv-zoom,[data-a=in],[data-a=out],[data-a=fit]').hide();
        if (ext !== 'pdf' && ext !== 'dwg' && ext !== 'skp' && ext !== 'rvt') return this.msg('只支持 PDF、DWG 圖紙和 SketchUp（SKP）、Revit（RVT）模型');
        this.msg('正在讀取文件…');
        var get = f.blob ? f.blob.arrayBuffer() : fetch(f.url, {credentials: 'same-origin'}).then(function (r) {
            var ct = r.headers.get('Content-Type') || '';
            if (!r.ok || ct.indexOf('text/html') >= 0) throw new Error('文件不存在或您沒有查看權限');
            return r.arrayBuffer();
        });
        get.then(function (buf) {
            if (seq !== me.seq) return;
            return ext === 'pdf' ? me.loadPdf(buf, seq) : (ext === 'skp' || ext === 'rvt' ? me.loadSkp(buf, seq, ext === 'rvt') : me.loadDwg(buf, seq));
        }).then(function () {
            if (seq !== me.seq || !me.kind) return;
            if (me.kind === 'skp') return me.owner.hint(me);
            me.calInit();
            me.owner.hint(me);
            me.loadMarks();
        }).catch(function (e) {
            if (seq !== me.seq) return;
            me.msg('打開失敗：' + PM.esc(e && e.message ? e.message : String(e)));
        });
    };
    // ---------- PDF ----------
    Pane.prototype.loadPdf = function (buf, seq) {
        var me = this;
        this.msg('正在打開 PDF…');
        return pdfLib().then(function (lib) {
            return lib.getDocument({data: new Uint8Array(buf), cMapUrl: abs(LIB + 'pdfjs/cmaps/'), cMapPacked: true, standardFontDataUrl: abs(LIB + 'pdfjs/standard_fonts/'), isEvalSupported: false}).promise;
        }).then(function (pdf) {
            if (seq !== me.seq) return pdf.destroy();
            me.pdf = pdf; me.kind = 'pdf';
            me.$el.find('.dv-tools').show().find('.dv-cad,.dv-skp').hide().end().find('.dv-pdf,.dv-zoom,[data-a]').show();
            me.$bar.find('.dv-pgn').text(pdf.numPages);
            me.msg('');
            me.page(1);
        });
    };
    Pane.prototype.page = function (n) {
        var me = this;
        if (this.kind !== 'pdf') return;
        n = Math.max(1, Math.min(this.pdf.numPages, n | 0));
        this.$bar.find('.dv-pg').val(n);
        var seq = this.seq;
        this.pdf.getPage(n).then(function (p) {
            if (seq !== me.seq) return;
            var keep = me.pg === n && me.pPage;
            me.pg = n; me.pPage = p; me.snap = null;
            var vp = p.getViewport({scale: 1, rotation: (p.rotate + me.rot) % 360});
            var v0 = p.getViewport({scale: 1, rotation: 0});
            me.pw = vp.width; me.ph = vp.height; me.W0 = v0.width; me.H0 = v0.height; me.R = (p.rotate + me.rot) % 360;
            if (!keep) { me.cur = null; me.selm = null; me.hover = null; }
            me.minS = 0.02; me.maxS = 40;
            me.fit();
        });
    };
    // ---------- DWG ----------
    Pane.prototype.loadDwg = function (buf, seq) {
        var me = this;
        this.msg('正在解析 DWG 圖紙（首次需載入約 11 MB 解析程序，請稍候）…');
        return dwgParse(buf).then(function (r) {
            if (seq !== me.seq) return;
            if (!r.model.n && !r.model.texts.length && !r.layouts.length) throw new Error('圖紙中沒有可顯示的二維圖形');
            me.cad = r; me.kind = 'cad';
            var $l = me.$bar.find('.dv-lay').empty();
            $('<option value="-1"/>').text('模型').appendTo($l);
            $.each(r.layouts, function (i, l) { $('<option/>').val(i).text('布局：' + l.name).appendTo($l); });
            $l.toggle(r.layouts.length > 0);
            me.$el.find('.dv-tools').show().find('.dv-pdf,.dv-skp').hide().end().find('.dv-cad,.dv-zoom,[data-a]').show();
            me.$el.find('.dv-pdf [data-a]').hide();
            me.msg('');
            me.cadShow(r.model.n || r.model.texts.length || !r.layouts.length ? -1 : 0);
        });
    };
    Pane.prototype.cadShow = function (i) {
        this.out = i < 0 ? this.cad.model : this.cad.layouts[i].out;
        this.lay = i; this.cur = null; this.selm = null; this.hover = null;
        this.$bar.find('.dv-lay').val(String(i));
        this.fit();
    };
    // ---------- SketchUp（SKP） ----------
    var fidN = 0;
    Pane.prototype.post = function (m, tr) {
        if (this.kind === 'skp' && this.$fr && this.$fr[0].contentWindow) this.$fr[0].contentWindow.postMessage(m, location.origin, tr || []);
    };
    Pane.prototype.loadSkp = function (buf, seq, rvt) {
        var me = this, fid = this.fid = 'dvskp' + (++fidN), app = rvt ? 'Revit' : 'SketchUp';
        this.msg(rvt ? '正在解析 Revit 模型（首次需載入約 4 MB 解析程序，大模型需時較長，請稍候）…' : '正在解析 SketchUp 模型（首次需載入約 1.3 MB 解析程序，請稍候）…');
        return new Promise(function (ok, no) {
            var $fr = me.$fr = $('<iframe class="dv-3d"/>').attr('title', app + ' 3D').attr('src', abs('resource/js/pm.skp.html?v=' + VER + (rvt ? '&k=rvt' : ''))).prependTo(me.$wrap);
            $([me.cv, me.ov]).hide();
            $(window).on('message.' + fid, function (ev) {
                var e = ev.originalEvent, d = e.data;
                if (e.origin !== location.origin || !$fr[0].contentWindow || e.source !== $fr[0].contentWindow || !d || seq !== me.seq) return;
                if (d.ev === 'ready') $fr[0].contentWindow.postMessage({cmd: 'open', buf: buf}, location.origin, [buf]);
                else if (d.ev === 'error') {
                    if (me.kind) PM.alert(d.msg); else no(new Error(d.msg));
                } else if (d.ev === 'loaded') {
                    me.kind = 'skp'; me.dark3 = false; me.skp = d.info || {};
                    var $s = me.$bar.find('.dv-sc').empty(), pg = me.skp.pages || [];
                    $('<option value=""/>').text('場景…').appendTo($s);
                    $.each(pg, function (i, n) { $('<option/>').val(i).text(n || ('場景 ' + (i + 1))).appendTo($s); });
                    $s.toggle(pg.length > 0);
                    me.$bar.find('.dv-skp [data-a=bg]').text('白底');
                    me.$el.find('.dv-tools').show().find('.dv-pdf,.dv-cad,.dv-zoom').hide().end().find('.dv-skp,[data-a]').show();
                    me.$el.find('.dv-pdf [data-a],.dv-cad [data-a]').hide();
                    if (d.thumb) me.$el.find('.dv-skp,[data-a=in],[data-a=out],[data-a=fit]').hide();
                    var t = me.$bar.find('.dv-name').attr('title') || '';
                    if (me.skp.version) me.$bar.find('.dv-name').attr('title', t + '\n' + app + ' 版本：' + me.skp.version.replace(/^Revit /, '') + (rvt ? '\n樓層：' + (me.skp.storeys || 0) + '\n構件：' + (me.skp.elements || 0) : '') + '\n單位：' + me.skp.units + '\n三角面：' + me.skp.tris + (me.skp.edges ? '' : '（模型較大，不顯示邊線）'));
                    me.msg('');
                    me.post({cmd: 'tool', t: me.owner.tool});
                    ok();
                } else if (d.ev === 'focus') me.owner.activate(me);
                else if (d.ev === 'meas') { if (me.owner.active === me) me.owner.$hint(d.text); }
                else if (d.ev === 'tip') PM.tip(d.text);
                else if (d.ev === 'png' && d.blob) saveBlob(d.blob, (me.file.name || 'model').replace(/\.[^.]+$/, '') + '_3D.png');
            });
        });
    };
    Pane.prototype.fit = function () {
        var v = this.view, w = this.cw, h = this.ch;
        if (!this.kind || !w) return;
        if (this.kind === 'pdf') {
            v.s = Math.min((w - 16) / this.pw, (h - 16) / this.ph);
            v.tx = (w - this.pw * v.s) / 2; v.ty = (h - this.ph * v.s) / 2;
        } else {
            var b = this.out.fit, bw = Math.max(b[2] - b[0], 1e-6), bh = Math.max(b[3] - b[1], 1e-6);
            v.s = Math.min((w - 20) / bw, (h - 20) / bh);
            if (!isFinite(v.s) || v.s <= 0) v.s = 1;
            v.tx = w / 2 - (b[0] + b[2]) / 2 * v.s; v.ty = h / 2 + (b[1] + b[3]) / 2 * v.s;
            this.minS = v.s / 200; this.maxS = v.s * 20000;
        }
        this.redraw(true);
    };
    Pane.prototype.redraw = function (now) {
        var me = this;
        if (!this.kind) return;
        this.$bar.find('.dv-zoom').text(this.kind === 'pdf' ? Math.round(this.view.s * 100) + '%' : (this.minS ? Math.round(this.view.s / (this.minS * 200) * 100) + '%' : ''));
        if (this.raf) return;
        this.raf = requestAnimationFrame(function () {
            me.raf = 0;
            if (me.kind === 'cad') me.drawCad();
            else if (me.kind === 'pdf') me.drawPdf();
            me.drawOv();
        });
    };
    Pane.prototype.drawPdf = function () {
        var me = this, c = this.cv.getContext('2d'), v = this.view, dpr = this.dpr, p = this.pPage;
        if (!p) return;
        c.setTransform(1, 0, 0, 1, 0, 0);
        c.fillStyle = '#525659'; c.fillRect(0, 0, this.cv.width, this.cv.height);
        var px = v.tx * dpr, py = v.ty * dpr, pw = this.pw * v.s * dpr, ph = this.ph * v.s * dpr;
        c.fillStyle = '#fff'; c.fillRect(px, py, pw, ph);
        var sn = this.snap;
        if (sn) {
            var k = v.s / sn.s;
            c.save(); c.beginPath(); c.rect(px, py, pw, ph); c.clip();
            c.drawImage(sn.cv, (v.tx - sn.tx * k) * dpr, (v.ty - sn.ty * k) * dpr, sn.cv.width * k, sn.cv.height * k);
            c.restore();
        }
        clearTimeout(this.pdfT);
        this.pdfT = setTimeout(function () { me.renderPdf(); }, sn ? 180 : 0);
    };
    Pane.prototype.renderPdf = function () {
        var me = this, v = $.extend({}, this.view), dpr = this.dpr, p = this.pPage, seq = this.seq;
        if (this.task) { try { this.task.cancel(); } catch (e) {} }
        var off = document.createElement('canvas');
        off.width = this.cv.width; off.height = this.cv.height;
        var vp = p.getViewport({scale: v.s * dpr, rotation: (p.rotate + this.rot) % 360});
        var task = this.task = p.render({canvasContext: off.getContext('2d'), viewport: vp, transform: [1, 0, 0, 1, v.tx * dpr, v.ty * dpr], background: 'rgba(0,0,0,0)'});
        task.promise.then(function () {
            if (seq !== me.seq || me.task !== task) return;
            me.task = null;
            me.snap = {cv: off, s: v.s, tx: v.tx, ty: v.ty};
            if (v.s === me.view.s && v.tx === me.view.tx && v.ty === me.view.ty) {
                var c = me.cv.getContext('2d'), px = v.tx * dpr, py = v.ty * dpr;
                c.setTransform(1, 0, 0, 1, 0, 0);
                c.fillStyle = '#525659'; c.fillRect(0, 0, me.cv.width, me.cv.height);
                c.fillStyle = '#fff'; c.fillRect(px, py, me.pw * v.s * dpr, me.ph * v.s * dpr);
                c.drawImage(off, 0, 0);
            } else me.redraw();
        }, function () {});
    };
    Pane.prototype.drawCad = function () {
        var c = this.cv.getContext('2d'), v = this.view, dpr = this.dpr, out = this.out, fg = this.dark ? '#ffffff' : '#000000';
        c.setTransform(1, 0, 0, 1, 0, 0);
        c.fillStyle = this.dark ? '#212830' : '#ffffff'; c.fillRect(0, 0, this.cv.width, this.cv.height);
        var base = [dpr * v.s, 0, 0, -dpr * v.s, dpr * v.tx, dpr * v.ty];
        var W = this.cw, H = this.ch;
        var bounds = [(-v.tx) / v.s, (v.ty - H) / v.s, (W - v.tx) / v.s, v.ty / v.s];
        drawOut(c, out, base, 1, fg, this.dark, bounds, dpr);
        if (out.views && out.views.length && this.cad.model) {
            for (var i = 0; i < out.views.length; i++) {
                var vw = out.views[i], cl = vw.clip, M = vw.M;
                c.save();
                c.setTransform(base[0], 0, 0, base[3], base[4], base[5]);
                c.beginPath(); c.rect(cl[0], cl[1], cl[2] - cl[0], cl[3] - cl[1]); c.clip();
                var k = Math.sqrt(Math.abs(M[0] * M[3] - M[1] * M[2])) || 1;
                var mb = mul(base, M);
                drawOut(c, this.cad.model, mb, k, fg, this.dark, null, dpr);
                c.restore();
            }
        }
    };
    // ---------- 標注 / 測量 ----------
    /** 當前頁的鍵：PDF 頁碼；DWG 模型 -1 / 布局序號 */
    Pane.prototype.key = function () { return this.kind === 'pdf' ? this.pg : this.lay; };
    /** 屏幕坐標 → 圖紙坐標（PDF：未旋轉頁面的點，1/72 英寸；DWG：世界坐標） */
    Pane.prototype.toDoc = function (x, y) {
        var v = this.view;
        if (this.kind === 'cad') return [(x - v.tx) / v.s, (v.ty - y) / v.s];
        var a = (x - v.tx) / v.s, b = (y - v.ty) / v.s, W = this.W0, H = this.H0;
        if (this.R === 90) return [b, H - a];
        if (this.R === 180) return [W - a, H - b];
        if (this.R === 270) return [W - b, a];
        return [a, b];
    };
    Pane.prototype.toScr = function (x, y) {
        var v = this.view, a = x, b = y, W = this.W0, H = this.H0;
        if (this.kind === 'cad') return [v.tx + x * v.s, v.ty - y * v.s];
        if (this.R === 90) { a = H - y; b = x; } else if (this.R === 180) { a = W - x; b = H - y; } else if (this.R === 270) { a = y; b = W - x; }
        return [v.tx + a * v.s, v.ty + b * v.s];
    };
    Pane.prototype.sp = function (p) {
        var o = [];
        for (var i = 0; i + 1 < p.length; i += 2) o.push(this.toScr(p[i], p[i + 1]));
        return o;
    };
    Pane.prototype.calInit = function () {
        var c = null;
        try { c = this.file.f ? JSON.parse(localStorage.getItem('pm_dv_cal_' + this.file.f) || 'null') : null; } catch (e) {}
        if (c && c.k > 0 && TO_MM[c.u]) this.cal = {k: +c.k, u: c.u};
        else if (this.kind === 'pdf') this.cal = {k: 25.4 / 72, u: 'mm', paper: 1};
        else this.cal = {k: 1, u: UNITS[this.cad.units] || '', raw: 1};
    };
    Pane.prototype.calText = function () {
        var c = this.cal;
        if (!c) return '';
        if (c.paper) return '比例：未設置（按 PDF 圖面尺寸量度，請先按「比例」校準）';
        if (c.raw) return '單位：' + (c.u ? 'DWG 圖紙單位 ' + c.u : 'DWG 圖紙單位（未指定，可按「比例」校準）');
        return '比例：已校準，單位 ' + c.u;
    };
    Pane.prototype.measText = function (m) {
        var c = this.cal || {k: 1, u: ''}, p = m.p, u = c.u || '單位', tail = c.paper ? '（圖面）' : '';
        if (m.t === 'dist' && p.length >= 4) return nfmt(dist([p[0], p[1]], [p[2], p[3]]) * c.k) + ' ' + u + tail;
        if (m.t === 'angle' && p.length >= 6) {
            var ax = p[0] - p[2], ay = p[1] - p[3], bx = p[4] - p[2], by = p[5] - p[3], la = Math.sqrt(ax * ax + ay * ay), lb = Math.sqrt(bx * bx + by * by);
            if (!la || !lb) return '';
            return (Math.acos(Math.max(-1, Math.min(1, (ax * bx + ay * by) / la / lb))) * 180 / Math.PI).toFixed(1) + '°';
        }
        if (m.t === 'area' && p.length >= 6) {
            var A = 0, L = 0, n = p.length / 2;
            for (var i = 0; i < n; i++) {
                var j = (i + 1) % n;
                A += p[i * 2] * p[j * 2 + 1] - p[j * 2] * p[i * 2 + 1];
                L += dist([p[i * 2], p[i * 2 + 1]], [p[j * 2], p[j * 2 + 1]]);
            }
            A = Math.abs(A) / 2 * c.k * c.k; L *= c.k;
            var at = TO_MM[c.u] && !c.paper ? nfmt(A * TO_MM[c.u] * TO_MM[c.u] / 1e6) + ' m²' : nfmt(A) + ' ' + u + '²' + tail;
            return '面積 ' + at + '，周長 ' + nfmt(L) + ' ' + u;
        }
        return '';
    };
    Pane.prototype.drawOv = function () {
        var c = this.ov.getContext('2d'), dpr = this.dpr || 1, me = this;
        c.setTransform(1, 0, 0, 1, 0, 0);
        c.clearRect(0, 0, this.ov.width, this.ov.height);
        if (!this.kind) return;
        c.setTransform(dpr, 0, 0, dpr, 0, 0);
        var k = this.key();
        $.each(this.marks, function (i, m) { if (m.k === k) me.shape(c, m, m === me.selm); });
        $.each(this.meas, function (i, m) { if (m.k === k) me.measure(c, m, m === me.selm); });
        if (this.cur) { if (MEAS[this.cur.t]) this.measure(c, this.cur, false, true); else this.shape(c, this.cur); }
    };
    Pane.prototype.shape = function (c, m, sel) {
        var P = this.sp(m.p), a = P[0], b = P[P.length - 1], i;
        if (!a) return;
        c.save();
        c.strokeStyle = c.fillStyle = m.c || '#e53935';
        c.lineWidth = m.w || 2; c.lineJoin = 'round'; c.lineCap = 'round';
        if (sel) { c.shadowColor = '#00b0ff'; c.shadowBlur = 10; }
        if (m.t === 'text') {
            var px = Math.max(3, m.h * this.view.s), ls = String(m.s).split('\n');
            c.font = 'bold ' + px.toFixed(1) + 'px "Microsoft JhengHei","PingFang TC","Noto Sans CJK TC",Arial,sans-serif';
            c.textBaseline = 'top';
            c.lineWidth = Math.max(2, px / 5); c.strokeStyle = 'rgba(255,255,255,.9)';
            for (i = 0; i < ls.length; i++) { c.strokeText(ls[i], a[0], a[1] + i * px * 1.25); c.fillText(ls[i], a[0], a[1] + i * px * 1.25); }
            c.restore();
            return;
        }
        c.beginPath();
        if (m.t === 'rect') c.rect(Math.min(a[0], b[0]), Math.min(a[1], b[1]), Math.abs(b[0] - a[0]), Math.abs(b[1] - a[1]));
        else if (m.t === 'ellipse') c.ellipse((a[0] + b[0]) / 2, (a[1] + b[1]) / 2, Math.abs(b[0] - a[0]) / 2, Math.abs(b[1] - a[1]) / 2, 0, 0, Math.PI * 2);
        else if (m.t === 'cloud') cloud(c, a, b);
        else { c.moveTo(a[0], a[1]); for (i = 1; i < P.length; i++) c.lineTo(P[i][0], P[i][1]); }
        c.stroke();
        if (m.t === 'arrow' && dist(a, b) > 1) {
            var g = Math.atan2(b[1] - a[1], b[0] - a[0]), L = 10 + (m.w || 2) * 3;
            c.beginPath(); c.moveTo(b[0], b[1]);
            c.lineTo(b[0] - L * Math.cos(g - 0.42), b[1] - L * Math.sin(g - 0.42));
            c.lineTo(b[0] - L * Math.cos(g + 0.42), b[1] - L * Math.sin(g + 0.42));
            c.closePath(); c.fill();
        }
        c.restore();
    };
    Pane.prototype.measure = function (c, m, sel, live) {
        var p = m.p, i;
        if (live && this.hover && CLICK[m.t]) p = p.concat(this.hover);
        var P = this.sp(p), col = m.t === 'cal' ? '#ff9800' : '#00c853';
        if (!P.length) return;
        c.save();
        c.strokeStyle = c.fillStyle = col; c.lineWidth = 2;
        if (sel) { c.shadowColor = '#00b0ff'; c.shadowBlur = 10; }
        c.setLineDash([7, 4]);
        c.beginPath(); c.moveTo(P[0][0], P[0][1]);
        for (i = 1; i < P.length; i++) c.lineTo(P[i][0], P[i][1]);
        if (m.t === 'area' && P.length > 2) c.closePath();
        c.stroke(); c.setLineDash([]);
        if (m.t === 'area' && P.length > 2) { c.globalAlpha = 0.15; c.fill(); c.globalAlpha = 1; }
        for (i = 0; i < P.length; i++) { c.beginPath(); c.arc(P[i][0], P[i][1], 3.5, 0, Math.PI * 2); c.fill(); }
        c.restore();
        var t = m.t === 'cal' ? '' : this.measText({t: m.t, p: p});
        if (!t) return;
        if (m.t === 'dist') label(c, (P[0][0] + P[1][0]) / 2, (P[0][1] + P[1][1]) / 2, t);
        else if (m.t === 'angle') label(c, P[1][0], P[1][1], t);
        else {
            var cx = 0, cy = 0;
            for (i = 0; i < P.length; i++) { cx += P[i][0]; cy += P[i][1]; }
            label(c, cx / P.length, cy / P.length + 10, t);
        }
    };
    Pane.prototype.hit = function (x, y) {
        var k = this.key(), all = this.marks.concat(this.meas), best = null, bd = 8, q = [x, y];
        for (var i = all.length - 1; i >= 0; i--) {
            var m = all[i], d = Infinity, j;
            if (m.k !== k) continue;
            var P = this.sp(m.p);
            if (m.t === 'text') {
                var px = m.h * this.view.s, ls = String(m.s).split('\n'), w = 0;
                for (j = 0; j < ls.length; j++) w = Math.max(w, ls[j].length);
                if (x >= P[0][0] - 4 && x <= P[0][0] + w * px + 4 && y >= P[0][1] - 4 && y <= P[0][1] + ls.length * px * 1.25 + 4) d = 0;
            } else {
                if (m.t === 'rect' || m.t === 'ellipse' || m.t === 'cloud') {
                    var a = P[0], b = P[1];
                    P = [a, [b[0], a[1]], b, [a[0], b[1]], a];
                } else if (m.t === 'area') P = P.concat([P[0]]);
                for (j = 1; j < P.length; j++) d = Math.min(d, segDist(q, P[j - 1], P[j]));
            }
            if (d < bd) { bd = d; best = m; }
        }
        return best;
    };
    Pane.prototype.click = function (t, x, y) {
        var me = this, d = this.toDoc(x, y);
        if (t === 'sel') { this.selm = this.hit(x, y); this.owner.hint(this); this.drawOv(); return; }
        if (t === 'text') {
            var col = this.owner.color, w = this.owner.width, h = 16 / this.view.s, k = this.key(), seq = this.seq;
            $.messager.prompt('文字標注', '請輸入標注文字：', function (s) {
                s = $.trim(s || '');
                if (s && seq === me.seq && k === me.key()) me.addMark({t: 'text', p: d, s: s.slice(0, 500), h: h, c: col, w: w});
            });
            return;
        }
        if (CLICK[t]) {
            var c = this.cur;
            if (!c || c.t !== t) c = this.cur = {t: t, p: []};
            var P = this.sp(c.p), n = P.length;
            if (t === 'area' && n >= 3 && (dist(P[0], [x, y]) < 10 || dist(P[n - 1], [x, y]) < 6)) return this.finishPoly();
            if (n && dist(P[n - 1], [x, y]) < 3) return;
            c.p.push(d[0], d[1]);
            if (t === 'angle' && c.p.length >= 6) return this.finishPoly();
            this.hover = d;
            this.drawOv();
        }
    };
    Pane.prototype.finishPoly = function () {
        var c = this.cur;
        this.cur = null; this.hover = null;
        if (c && c.p.length >= 6) { c.k = this.key(); c.mine = 1; this.meas.push(c); this.owner.undo.push({pane: this, m: c}); }
        this.drawOv();
    };
    Pane.prototype.finishDrag = function () {
        var c = this.cur;
        this.cur = null;
        if (!c) return;
        var P = this.sp(c.p), len = 0;
        for (var i = 1; i < P.length; i++) len += dist(P[i - 1], P[i]);
        if (len < 4) return this.drawOv();
        if (c.t === 'dist') { c.k = this.key(); c.mine = 1; this.meas.push(c); this.owner.undo.push({pane: this, m: c}); return this.drawOv(); }
        if (c.t === 'cal') return this.calibrate(c);
        this.addMark(c);
    };
    Pane.prototype.calibrate = function (c) {
        var me = this, du = dist([c.p[0], c.p[1]], [c.p[2], c.p[3]]), seq = this.seq;
        this.cur = c; this.drawOv();
        $.messager.prompt('設置比例', '這段線的實際長度是多少？可帶單位 mm / cm / m / in / ft（不寫默認 mm），例如 5000 或 5 m。填 0 恢復默認。', function (s) {
            if (me.cur === c) { me.cur = null; me.drawOv(); }
            if (s === undefined || s === null || seq !== me.seq) return;
            var m = /^\s*([0-9]+(?:\.[0-9]+)?)\s*(mm|cm|dm|m|in|ft|")?\s*$/i.exec(String(s));
            if (!m) return PM.alert('請輸入數字，例如 5000 或 5 m');
            if (!(+m[1] > 0)) {
                try { if (me.file.f) localStorage.removeItem('pm_dv_cal_' + me.file.f); } catch (e) {}
                me.cal = null; me.file = $.extend({}, me.file); var f = me.file.f; me.file.f = null; me.calInit(); me.file.f = f;
            } else {
                var u = (m[2] || 'mm').toLowerCase();
                if (u === '"') u = 'in';
                me.cal = {k: +m[1] / du, u: u};
                try { if (me.file.f) localStorage.setItem('pm_dv_cal_' + me.file.f, JSON.stringify(me.cal)); } catch (e) {}
                PM.tip('比例已設置，測量結果按實際尺寸顯示');
            }
            me.owner.hint(me);
            me.drawOv();
        });
    };
    Pane.prototype.loadMarks = function () {
        var me = this, seq = this.seq, f = this.file && this.file.f;
        if (!f) return;
        $.getJSON('api/drawing.php', {act: 'marks', f: f}, function (res) {
            if (seq !== me.seq || !res || !res.ok) return;
            var keep = $.grep(me.marks, function (m) { return !m.id; });
            me.marks = $.map(res.rows, function (r) {
                return $.extend({}, r.data, {id: r.id, k: r.page, user: r.user, time: r.time, mine: r.mine});
            }).concat(keep);
            me.drawOv();
        });
    };
    Pane.prototype.addMark = function (m) {
        var me = this, k = this.key();
        var rec = {t: m.t, p: $.map(m.p, function (v) { return Math.round(v * 1e4) / 1e4; }), c: m.c || '#e53935', w: m.w || 2, k: k, mine: 1, user: this.owner.user};
        if (m.t === 'text') { rec.s = m.s; rec.h = m.h; }
        this.marks.push(rec);
        this.owner.undo.push({pane: this, m: rec});
        this.drawOv();
        if (!this.file.f) return;
        var data = {t: rec.t, p: rec.p, c: rec.c, w: rec.w};
        if (rec.t === 'text') { data.s = rec.s; data.h = rec.h; }
        rec.saving = 1;
        $.ajax({url: 'api/drawing.php?act=mark_add', type: 'POST', dataType: 'json', data: {f: this.file.f, page: k, data: JSON.stringify(data)}})
            .done(function (r) {
                rec.saving = 0;
                if (r && r.ok) { rec.id = r.id; rec.user = r.user; rec.time = r.time; if (rec.del) me.delMark(rec); }
                else { me.dropMark(rec); PM.alert(r && r.msg ? r.msg : '標注保存失敗'); }
            })
            .fail(function () { rec.saving = 0; me.dropMark(rec); PM.alert('標注保存失敗，請檢查網絡後重試'); });
    };
    Pane.prototype.dropMark = function (m) {
        this.marks = $.grep(this.marks, function (x) { return x !== m; });
        this.meas = $.grep(this.meas, function (x) { return x !== m; });
        if (this.selm === m) this.selm = null;
        this.drawOv();
    };
    Pane.prototype.delMark = function (m) {
        var me = this;
        if (MEAS[m.t]) return this.dropMark(m);
        if (!m.mine) return PM.alert('只能刪除自己的標注（標注人：' + (m.user || '') + '）');
        this.dropMark(m);
        if (m.saving) { m.del = true; return; }
        if (!m.id) return;
        $.ajax({url: 'api/drawing.php?act=mark_del', type: 'POST', dataType: 'json', data: {id: m.id}})
            .done(function (r) { if (!r || !r.ok) { PM.alert(r && r.msg ? r.msg : '刪除失敗'); me.loadMarks(); } })
            .fail(function () { PM.alert('刪除失敗，請檢查網絡後重試'); me.loadMarks(); });
    };
    Pane.prototype.png = function () {
        if (!this.kind) return PM.alert('請先在窗口中打開圖紙');
        var c = document.createElement('canvas'), x = c.getContext('2d'), name = (this.file.name || 'drawing').replace(/\.[^.]+$/, '');
        c.width = this.cv.width; c.height = this.cv.height;
        x.drawImage(this.cv, 0, 0); x.drawImage(this.ov, 0, 0);
        name += this.kind === 'pdf' ? '_第' + this.pg + '頁' : '';
        c.toBlob(function (b) { if (b) saveBlob(b, name + '_標注.png'); }, 'image/png');
    };
    function mul(m, n) {
        return [m[0] * n[0] + m[2] * n[1], m[1] * n[0] + m[3] * n[1], m[0] * n[2] + m[2] * n[3], m[1] * n[2] + m[3] * n[3],
            m[0] * n[4] + m[2] * n[5] + m[4], m[1] * n[4] + m[3] * n[5] + m[5]];
    }
    function colorOf(k, fg, dark) {
        if (k === '7') return fg;
        if (!dark && (k === '#ffff00' || k === '#ffffff')) return k === '#ffff00' ? '#b59a00' : '#000000';
        return k;
    }
    function pathOf(out, key, kind) {
        var cache = out._p || (out._p = {}), id = kind + key;
        if (cache[id]) return cache[id];
        var p = new Path2D(), list = kind === 's' ? out.strokes[key] : out.fills[key];
        for (var i = 0; i < list.length; i++) {
            var rings = kind === 's' ? [list[i]] : list[i];
            for (var r = 0; r < rings.length; r++) {
                var a = rings[r];
                p.moveTo(a[0], a[1]);
                for (var j = 2; j < a.length; j += 2) p.lineTo(a[j], a[j + 1]);
                if (kind !== 's') p.closePath();
            }
        }
        return (cache[id] = p);
    }
    /** base：世界坐標 → 畫布像素矩陣；k：該視口相對世界坐標的縮放 */
    function drawOut(c, out, base, k, fg, dark, bounds, dpr) {
        var sc = Math.sqrt(Math.abs(base[0] * base[3] - base[1] * base[2]));
        c.save();
        c.setTransform(base[0], base[1], base[2], base[3], base[4], base[5]);
        var key;
        for (key in out.fills) {
            var al = key.indexOf('|a') > 0;
            c.fillStyle = colorOf(al ? key.slice(0, -2) : key, fg, dark);
            c.globalAlpha = al ? 0.28 : 1;
            c.fill(pathOf(out, key, 'f'), 'evenodd');
        }
        c.globalAlpha = 1;
        c.lineWidth = dpr / sc;
        c.lineJoin = 'round';
        for (key in out.strokes) {
            c.strokeStyle = colorOf(key, fg, dark);
            c.stroke(pathOf(out, key, 's'));
        }
        c.restore();
        // 文字
        var ts = out.texts;
        c.save();
        c.setTransform(1, 0, 0, 1, 0, 0);
        for (var i = 0; i < ts.length; i++) {
            var t = ts[i], px = t.h * sc;
            if (px < 2 * dpr) continue;
            if (bounds) {
                var len = 0;
                for (var q = 0; q < t.s.length; q++) len = Math.max(len, t.s[q].length);
                var ext = (len + 2) * t.h * t.w + t.h * t.s.length * 2;
                if (t.x + ext < bounds[0] || t.x - ext > bounds[2] || t.y + ext < bounds[1] || t.y - ext > bounds[3]) continue;
            }
            var X = base[0] * t.x + base[2] * t.y + base[4], Y = base[1] * t.x + base[3] * t.y + base[5];
            var flip = base[3] < 0 ? -1 : 1, rot = Math.atan2(base[1], base[0]) * flip;
            c.setTransform(1, 0, 0, 1, X, Y);
            c.rotate(-(t.r) * flip + rot);
            if (t.w !== 1) c.scale(t.w, 1);
            c.fillStyle = colorOf(t.c, fg, dark);
            c.font = px.toFixed(1) + 'px "Microsoft JhengHei","PingFang TC","Noto Sans CJK TC",Arial,sans-serif';
            c.textAlign = ['left', 'center', 'right'][t.ha] || 'left';
            var n = t.s.length, lh = px * 1.667 * (t.ml || 1);
            if (n === 1 && !t.ml) {
                c.textBaseline = ['alphabetic', 'bottom', 'middle', 'top'][t.va] || 'alphabetic';
                c.fillText(t.s[0], 0, 0);
            } else {
                c.textBaseline = 'alphabetic';
                var y0 = t.va === 3 ? px : (t.va === 2 ? px / 2 - (n - 1) * lh / 2 : -(n - 1) * lh);
                for (var li = 0; li < n; li++) c.fillText(t.s[li], 0, y0 + li * lh);
            }
        }
        c.restore();
    }

    /** 看圖工作區：單屏 / 左右 / 上下 / 4 / 8 / 9 / 16 分屏；工具欄的標注、測量作用於當前窗格（藍框） */
    var LAYS = {'1': [1, 1], h: [2, 1], v: [1, 2], '4': [2, 2], '8': [4, 2], '9': [3, 3], '16': [4, 4]};
    function init(root, opt) {
        opt = opt || {};
        if (opt.ver) VER = opt.ver;
        var $r = $(root), $panes = $r.find('.dv-panes'), panes = [], cur = '1';
        var owner = {tool: 'pan', cursor: 'grab', color: '#e53935', width: 2, user: opt.user || '', undo: [], active: null};
        owner.pick = function (cb) { picker(cb); };
        owner.activate = function (p) {
            if (owner.active === p) return;
            if (owner.active) owner.active.$el.removeClass('on');
            owner.active = p;
            p.$el.addClass('on');
            owner.hint(p);
        };
        owner.hint = function (p) {
            if (p !== owner.active) return;
            var t = TOOLS[owner.tool] || '', m = p && p.selm;
            if (p && p.kind === 'skp') return $r.find('.dv-hint').text(TOOLS3D[owner.tool] || '3D 模型不支持標注和這種測量，可用「距離」「角度」測量；需要標注時可先「導出圖片」');
            if (MEAS[owner.tool] && p && p.kind) t += '　' + p.calText();
            if (owner.tool === 'sel' && m) t = MEAS[m.t] ? '已選中測量：' + p.measText(m) : '已選中標注' + (m.user ? '，標注人：' + m.user : '') + (m.time ? '（' + m.time + '）' : '') + (m.mine ? '' : '，不能刪除');
            $r.find('.dv-hint').text(t);
        };
        owner.$hint = function (t) { $r.find('.dv-hint').text(t); };
        function add() { var p = new Pane($panes, owner); panes.push(p); return p; }
        owner.activate(add());
        function layout(l) {
            if (!LAYS[l]) l = '1';
            cur = l;
            var g = LAYS[l].slice(), n = g[0] * g[1];
            if (l === '8' && $r.width() < $r.height()) g = [2, 4];
            while (panes.length < n) add();
            $panes.css({gridTemplateColumns: 'repeat(' + g[0] + ',minmax(0,1fr))', gridTemplateRows: 'repeat(' + g[1] + ',minmax(0,1fr))'});
            $.each(panes, function (i, p) { p.$el.toggle(i < n); });
            if ($.inArray(owner.active, panes) >= n) owner.activate(panes[0]);
            $panes.toggleClass('dv-many', n > 4);
            $r.find('[data-lay]').removeClass('on').filter('[data-lay="' + l + '"]').addClass('on');
            try { localStorage.setItem('pm_dv_lay', l); } catch (e) {}
            setTimeout(function () { $.each(panes, function (i, p) { p.resize(); }); }, 0);
        }
        function tool(t) {
            owner.tool = t;
            owner.cursor = t === 'pan' ? 'grab' : (t === 'sel' ? 'default' : 'crosshair');
            $r.find('[data-t]').removeClass('on').filter('[data-t="' + t + '"]').addClass('on');
            $.each(panes, function (i, p) {
                p.post({cmd: 'tool', t: t});
                p.ov.style.cursor = owner.cursor;
                if (p.cur || p.hover || (t !== 'sel' && p.selm)) { p.cur = null; p.hover = null; if (t !== 'sel') p.selm = null; p.drawOv(); }
            });
            owner.hint(owner.active);
        }
        function undo() {
            if (owner.active && owner.active.kind === 'skp') return owner.active.post({cmd: 'undo'});
            while (owner.undo.length) {
                var u = owner.undo.pop();
                if ($.inArray(u.m, u.pane.marks) >= 0 || $.inArray(u.m, u.pane.meas) >= 0) { u.pane.delMark(u.m); return; }
            }
            PM.tip('沒有可撤銷的操作');
        }
        function del() {
            var p = owner.active;
            if (p && p.kind === 'skp') return PM.alert('3D 模型的測量請用「撤銷」或「清除測量」刪除');
            if (!p || !p.selm) return PM.alert('請先用「選擇」工具點擊要刪除的標注或測量');
            p.delMark(p.selm);
            owner.hint(p);
        }
        $r.on('click', '[data-lay]', function () { layout(String($(this).data('lay'))); });
        $r.on('click', '[data-t]', function () { tool(String($(this).data('t'))); });
        $r.on('change', '.dv-col', function () { owner.color = /^#[0-9a-f]{6}$/i.test(this.value) ? this.value : '#e53935'; });
        $r.on('change', '.dv-lw', function () { owner.width = +this.value || 2; });
        $r.on('click', '[data-x]', function () {
            var x = $(this).data('x'), p = owner.active;
            if (x === 'undo') undo();
            else if (x === 'del') del();
            else if (x === 'mclr' && p && p.kind === 'skp') p.post({cmd: 'clear'});
            else if (x === 'png' && p && p.kind === 'skp') p.post({cmd: 'png'});
            else if (x === 'mclr') { if (p) { p.meas = []; if (p.selm && MEAS[p.selm.t]) p.selm = null; p.cur = null; p.drawOv(); } }
            else if (x === 'png') { if (p) p.png(); }
        });
        $r.on('click', '[data-dv=fs]', function () {
            var el = $r[0];
            if (document.fullscreenElement) document.exitFullscreen();
            else if (el.requestFullscreen) el.requestFullscreen();
        });
        $(document).on('keydown.pmdv', function (e) {
            if (!$.contains(document.documentElement, $r[0])) return $(document).off('keydown.pmdv');
            if (!$r.is(':visible') || $(e.target).is('input,textarea,select') || $('.messager-window:visible').length) return;
            if (e.keyCode === 27) tool(owner.tool);
            else if (e.keyCode === 46 && owner.active && owner.active.selm) del();
            else if (e.keyCode === 90 && (e.ctrlKey || e.metaKey)) { e.preventDefault(); undo(); }
        });
        $(window).on('resize', function () { if (cur === '8') layout(cur); });
        var saved = null;
        try { saved = localStorage.getItem('pm_dv_lay'); } catch (e) {}
        var files = opt.files || [], nf = files.length;
        layout(nf > 1 ? (nf === 2 ? 'h' : (nf <= 4 ? '4' : (nf <= 8 ? '8' : (nf <= 9 ? '9' : '16')))) : (saved && LAYS[saved] && !$('body').hasClass('pm-mobile') ? saved : '1'));
        $.each(files.slice(0, 16), function (i, f) {
            $.getJSON('api/drawing.php', {act: 'info', f: f}, function (res) {
                if (res && res.ok) panes[i].open(res.file); else panes[i].msg(PM.esc(res && res.msg ? res.msg : '文件不存在'));
            });
        });
        tool('pan');
        if (files.length) owner.activate(panes[0]);
    }

    /** 系統文件選擇窗口 */
    function picker(cb) {
        var $d = $('<div style="padding:6px;"/>').appendTo('body');
        var $tb = $('<div style="margin-bottom:6px;"><input type="text" class="dv-kw" style="width:220px;" placeholder="文件名 / 編號 / 項目"/> <a class="btn btn-small btn-primary dv-go">查詢</a> <span class="dv-cnt" style="color:#888;margin-left:6px;"></span></div>').appendTo($d);
        var $t = $('<table/>').appendTo($d);
        $d.dialog({title: '打開系統中的圖紙（PDF / DWG / SKP / RVT）', width: Math.min(820, $(window).width() - 20), height: Math.min(520, $(window).height() - 40), modal: true,
            buttons: [{text: '打開', iconCls: 'icon-ok', handler: go}, {text: '取消', handler: function () { $d.dialog('close'); }}],
            onClose: function () { $d.dialog('destroy'); }});
        $t.datagrid({fit: false, height: $d.height() - 40, singleSelect: true, rownumbers: true, data: [],
            columns: [[
                {field: 'name', title: '文件名', width: 260, formatter: function (v) { return PM.esc(v); }},
                {field: 'src', title: '來源', width: 250, formatter: function (v) { return PM.esc(v); }},
                {field: 'size', title: '大小', width: 70, align: 'right', formatter: function (v) { return v ? fsz(v) : ''; }},
                {field: 'time', title: '上傳時間', width: 130, align: 'center'}
            ]],
            onDblClickRow: function () { go(); }});
        function load() {
            $.getJSON('api/drawing.php', {act: 'files', keyword: $.trim($tb.find('.dv-kw').val())}, function (res) {
                if (!res || !res.ok) return PM.alert(res && res.msg ? res.msg : '讀取失敗');
                $t.datagrid('loadData', res.rows);
                $tb.find('.dv-cnt').text(res.total > res.rows.length ? '共 ' + res.total + ' 個，顯示最近 ' + res.rows.length + ' 個' : '共 ' + res.total + ' 個');
            });
        }
        function go() {
            var r = $t.datagrid('getSelected');
            if (!r) return PM.alert('請選擇一個文件');
            $d.dialog('close');
            cb(r);
        }
        $tb.on('click', '.dv-go', load).on('keydown', '.dv-kw', function (e) { if (e.keyCode === 13) load(); });
        load();
    }
    return {init: init};
})(jQuery);
