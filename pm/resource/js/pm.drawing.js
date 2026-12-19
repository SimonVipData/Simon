/* 工程管理 - 查看圖紙：PDF（pdf.js）放大縮小 / 翻頁 / 旋轉，DWG（libredwg-web 解析 + pm.cad.js 繪製），單屏 / 左右 / 上下分屏 */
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

    /** 一個看圖窗格 */
    function Pane($host, owner) {
        var me = this;
        this.owner = owner;
        this.$el = $('<div class="dv-pane"/>').appendTo($host);
        this.$bar = $('<div class="dv-bar"/>').appendTo(this.$el).html(
            '<a class="dv-b" data-a="sys" title="打開系統中已上傳的圖紙">系統文件</a>' +
            '<label class="dv-b" title="從本機選擇文件（只在瀏覽器中打開，不會上傳）">本地文件<input type="file" accept=".pdf,.dwg,.dxf" style="display:none;"/></label>' +
            '<span class="dv-name">未打開圖紙</span>' +
            '<span class="dv-tools">' +
            '<a class="dv-b" data-a="out" title="縮小">－</a><span class="dv-zoom">-</span><a class="dv-b" data-a="in" title="放大">＋</a>' +
            '<a class="dv-b" data-a="fit" title="適合窗口（雙擊圖紙也可以）">適合窗口</a>' +
            '<span class="dv-pdf"><a class="dv-b" data-a="prev" title="上一頁">◀</a><input class="dv-pg" type="text"/>/<span class="dv-pgn">1</span><a class="dv-b" data-a="next" title="下一頁">▶</a>' +
            '<a class="dv-b" data-a="rot" title="順時針旋轉 90°">旋轉</a></span>' +
            '<span class="dv-cad"><select class="dv-lay" title="模型 / 布局"></select><a class="dv-b" data-a="bg" title="切換黑底 / 白底">黑底</a></span>' +
            '<a class="dv-b" data-a="dl" title="下載原文件">下載</a>' +
            '</span>');
        this.$wrap = $('<div class="dv-view"/>').appendTo(this.$el);
        this.cv = $('<canvas/>').appendTo(this.$wrap)[0];
        this.$msg = $('<div class="dv-msg"/>').appendTo(this.$wrap).html('請點擊「系統文件」或「本地文件」打開 PDF / DWG 圖紙<br/><span>滾輪或雙指縮放，拖動平移，雙擊適合窗口</span>');
        this.view = {s: 1, tx: 0, ty: 0};
        this.kind = null; this.dark = true; this.rot = 0;
        this.$el.find('.dv-tools').hide();
        this.$bar.on('click', '.dv-b[data-a]', function () { me.act($(this).data('a')); });
        this.$bar.find('input[type=file]').on('change', function () {
            var f = this.files && this.files[0];
            if (f) me.open({name: f.name, size: f.size, blob: f});
            this.value = '';
        });
        this.$bar.find('.dv-pg').on('change', function () { me.page(parseInt(this.value, 10) || 1); });
        this.$bar.find('.dv-lay').on('change', function () { me.cadShow(+this.value); });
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
        this.cv.width = Math.round(w * dpr); this.cv.height = Math.round(h * dpr);
        this.cv.style.width = w + 'px'; this.cv.style.height = h + 'px';
        if (ow && oh) { this.view.tx += (w - ow) / 2; this.view.ty += (h - oh) / 2; }
        this.redraw(true);
    };
    Pane.prototype.bind = function () {
        var me = this, cv = this.cv, pts = {}, last = null;
        function list() { return Object.keys(pts).map(function (k) { return pts[k]; }); }
        $(cv).on('pointerdown', function (ev) {
            var e = ev.originalEvent;
            cv.setPointerCapture && cv.setPointerCapture(e.pointerId);
            pts[e.pointerId] = {x: e.offsetX, y: e.offsetY};
            last = null;
        }).on('pointermove', function (ev) {
            var e = ev.originalEvent;
            if (!pts[e.pointerId] || !me.kind) return;
            pts[e.pointerId] = {x: e.offsetX, y: e.offsetY};
            var l = list(), cur;
            if (l.length === 1) cur = {x: l[0].x, y: l[0].y, d: 0};
            else cur = {x: (l[0].x + l[1].x) / 2, y: (l[0].y + l[1].y) / 2, d: Math.sqrt(Math.pow(l[0].x - l[1].x, 2) + Math.pow(l[0].y - l[1].y, 2))};
            if (last && last.n === l.length) {
                me.view.tx += cur.x - last.x; me.view.ty += cur.y - last.y;
                if (cur.d && last.d) me.zoomAt(cur.d / last.d, cur.x, cur.y, true);
                me.redraw();
            }
            last = cur; last.n = l.length;
        }).on('pointerup pointercancel', function (ev) {
            delete pts[ev.originalEvent.pointerId];
            last = null;
        }).on('wheel', function (ev) {
            var e = ev.originalEvent;
            if (!me.kind) return;
            e.preventDefault();
            var r = cv.getBoundingClientRect();
            me.zoomAt(Math.pow(1.0015, -Math.max(-300, Math.min(300, e.deltaY * (e.deltaMode === 1 ? 30 : 1)))), e.clientX - r.left, e.clientY - r.top);
        }).on('dblclick', function () { me.fit(); });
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
        if (a === 'in') this.zoomAt(1.25, this.cw / 2, this.ch / 2);
        else if (a === 'out') this.zoomAt(0.8, this.cw / 2, this.ch / 2);
        else if (a === 'fit') this.fit();
        else if (a === 'prev') this.page(this.pg - 1);
        else if (a === 'next') this.page(this.pg + 1);
        else if (a === 'rot') { this.rot = (this.rot + 90) % 360; this.page(this.pg); }
        else if (a === 'bg') { this.dark = !this.dark; this.$bar.find('[data-a=bg]').text(this.dark ? '黑底' : '白底'); this.redraw(true); }
        else if (a === 'dl') {
            if (this.file.url) window.open(this.file.url);
            else { var u = URL.createObjectURL(this.file.blob), l = document.createElement('a'); l.href = u; l.download = this.file.name; document.body.appendChild(l); l.click(); l.remove(); setTimeout(function () { URL.revokeObjectURL(u); }, 5000); }
        }
    };
    Pane.prototype.reset = function () {
        if (this.task) { try { this.task.cancel(); } catch (e) {} this.task = null; }
        if (this.pdf) { try { this.pdf.destroy(); } catch (e) {} }
        this.pdf = null; this.cad = null; this.kind = null; this.snap = null; this.rot = 0;
        var c = this.cv.getContext('2d'); c.setTransform(1, 0, 0, 1, 0, 0); c.clearRect(0, 0, this.cv.width, this.cv.height);
    };
    Pane.prototype.open = function (f) {
        var me = this, ext = extOf(f.name), seq = (this.seq = (this.seq || 0) + 1);
        this.reset();
        this.file = f;
        this.$bar.find('.dv-name').text(f.name).attr('title', f.name + (f.src ? '\n來源：' + f.src : '') + (f.size ? '\n大小：' + fsz(f.size) : ''));
        this.$el.find('.dv-tools').hide();
        if (ext === 'dxf') return this.msg('暫不支持 DXF 格式，請在 AutoCAD 中另存為 DWG 或輸出 PDF 後再查看。<br/><span>可按「下載」用本機軟件打開。</span>'), this.$el.find('.dv-tools').show().find('.dv-pdf,.dv-cad,.dv-zoom,[data-a=in],[data-a=out],[data-a=fit]').hide();
        if (ext !== 'pdf' && ext !== 'dwg') return this.msg('只支持 PDF 和 DWG 文件');
        this.msg('正在讀取文件…');
        var get = f.blob ? f.blob.arrayBuffer() : fetch(f.url, {credentials: 'same-origin'}).then(function (r) {
            var ct = r.headers.get('Content-Type') || '';
            if (!r.ok || ct.indexOf('text/html') >= 0) throw new Error('文件不存在或您沒有查看權限');
            return r.arrayBuffer();
        });
        get.then(function (buf) {
            if (seq !== me.seq) return;
            return ext === 'pdf' ? me.loadPdf(buf, seq) : me.loadDwg(buf, seq);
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
            me.$el.find('.dv-tools').show().find('.dv-cad').hide().end().find('.dv-pdf,.dv-zoom,[data-a]').show();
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
            me.pw = vp.width; me.ph = vp.height;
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
            me.$el.find('.dv-tools').show().find('.dv-pdf').hide().end().find('.dv-cad,.dv-zoom,[data-a]').show();
            me.$el.find('.dv-pdf [data-a]').hide();
            me.msg('');
            me.cadShow(r.model.n || r.model.texts.length || !r.layouts.length ? -1 : 0);
        });
    };
    Pane.prototype.cadShow = function (i) {
        this.out = i < 0 ? this.cad.model : this.cad.layouts[i].out;
        this.$bar.find('.dv-lay').val(String(i));
        this.fit();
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

    /** 看圖工作區：layout 1 單屏 / h 左右分屏 / v 上下分屏 */
    function init(root, opt) {
        if (opt && opt.ver) VER = opt.ver;
        var $r = $(root), $panes = $r.find('.dv-panes'), panes = [], owner = {};
        owner.pick = function (cb) { picker(cb); };
        panes.push(new Pane($panes, owner));
        function layout(l) {
            if (l !== '1' && panes.length < 2) panes.push(new Pane($panes, owner));
            $panes.removeClass('dv-l1 dv-lh dv-lv').addClass('dv-l' + l);
            $r.find('[data-lay]').removeClass('on').filter('[data-lay=' + l + ']').addClass('on');
            try { localStorage.setItem('pm_dv_lay', l); } catch (e) {}
            setTimeout(function () { $.each(panes, function (i, p) { p.resize(); }); }, 0);
        }
        $r.on('click', '[data-lay]', function () { layout(String($(this).data('lay'))); });
        $r.on('click', '[data-dv=fs]', function () {
            var el = $r[0];
            if (document.fullscreenElement) document.exitFullscreen();
            else if (el.requestFullscreen) el.requestFullscreen();
        });
        var saved = null;
        try { saved = localStorage.getItem('pm_dv_lay'); } catch (e) {}
        var files = opt && opt.files ? opt.files : [];
        layout(files.length > 1 ? 'h' : (saved && /^(1|h|v)$/.test(saved) && !$('body').hasClass('pm-mobile') ? saved : '1'));
        $.each(files, function (i, f) {
            $.getJSON('api/drawing.php', {act: 'info', f: f}, function (res) {
                if (res && res.ok) panes[i].open(res.file); else panes[i].msg(PM.esc(res && res.msg ? res.msg : '文件不存在'));
            });
        });
    }

    /** 系統文件選擇窗口 */
    function picker(cb) {
        var $d = $('<div style="padding:6px;"/>').appendTo('body');
        var $tb = $('<div style="margin-bottom:6px;"><input type="text" class="dv-kw" style="width:220px;" placeholder="文件名 / 編號 / 項目"/> <a class="btn btn-small btn-primary dv-go">查詢</a> <span class="dv-cnt" style="color:#888;margin-left:6px;"></span></div>').appendTo($d);
        var $t = $('<table/>').appendTo($d);
        $d.dialog({title: '打開系統中的圖紙（PDF / DWG）', width: Math.min(820, $(window).width() - 20), height: Math.min(520, $(window).height() - 40), modal: true,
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
