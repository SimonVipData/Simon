/**
 * 施工計劃甘特圖：左側任務表格 + 右側圖示。
 * 工期按工作日計算，自動跳過計劃設置的不能施工日（澳門法定 / 公眾假期、中國大陸假期、星期日、自定義日期）；
 * 前置任務按「完成後開始」排程；有子任務的大項按子任務自動匯總。
 */
function PMGantt(el, opt) {
    this.$el = $(el);
    this.opt = opt || {};
    this.zoom = this.opt.zoom || 'day';
    this.sel = -1;
    this.dirty = false;
    this.seq = 0;
    this.lw = 0;
    this.tasks = [];
}
(function () {
    var RH = 24, DAY = 864e5;
    var Z = {day: 22, week: 8, month: 3};
    function esc(s) { return s === null || s === undefined ? '' : String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
    function d2n(s) {
        var m = /^(\d{4})-(\d{1,2})-(\d{1,2})$/.exec($.trim(s || ''));
        if (!m) return null;
        var t = Date.UTC(+m[1], +m[2] - 1, +m[3]), d = new Date(t);
        if (d.getUTCMonth() !== +m[2] - 1) return null;
        return Math.round(t / DAY);
    }
    function n2d(n) {
        var d = new Date(n * DAY);
        return d.getUTCFullYear() + '-' + ('0' + (d.getUTCMonth() + 1)).slice(-2) + '-' + ('0' + d.getUTCDate()).slice(-2);
    }
    function todayN() { var d = new Date(); return Math.round(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()) / DAY); }
    PMGantt.d2n = d2n;
    PMGantt.n2d = n2d;
    var P = PMGantt.prototype;

    /** 不能施工日原因（空字符串 = 可施工）；kind: h 假期 / w 周末 */
    P.reason = function (n) {
        var c = this._nwc[n];
        if (c !== undefined) return c;
        var nw = this.plan.nowork || {}, ds = n2d(n), w = ((n % 7) + 11) % 7, r = [], kind = '';
        var h = window.PMHoliday ? PMHoliday.get(ds) : {mo: null, cn: null};
        if (h.mo) {
            if (h.mo.t === '強制性' && nw.mo_legal) r.push('澳門法定假期：' + h.mo.n);
            else if (h.mo.t !== '強制性' && nw.mo_public) r.push('澳門公眾假期：' + h.mo.n);
        }
        if (nw.cn && h.cn) r.push('中國大陸假期：' + h.cn.n);
        if (this._extra[ds]) r.push('自定義不能施工日');
        if (r.length) kind = 'h';
        if (nw.sun && w === 0) { r.push('星期日'); kind = kind || 'w'; }
        if (nw.sat && w === 6) { r.push('星期六'); kind = kind || 'w'; }
        this._nwk[n] = kind;
        return (this._nwc[n] = r.join('；'));
    };
    P.isWork = function (n) { return !this.reason(n); };
    P.workFrom = function (n) { for (var k = 0; k < 3660 && !this.isWork(n); k++) n++; return n; };
    /** s 起（s 為工作日）第 d 個工作日 */
    P.addWork = function (s, d) {
        var n = s, c = 1, k = 0;
        while (c < d && k < 40000) { n++; k++; if (this.isWork(n)) c++; }
        return n;
    };
    P.countWork = function (s, e) { var c = 0; for (var n = s; n <= e; n++) if (this.isWork(n)) c++; return c; };

    P.load = function (plan, tasks) {
        var self = this;
        this.plan = plan;
        this.cols = $.map(plan.cols || [], function (c) { return $.extend({}, c); });
        this.ver = plan.ver;
        this.editable = !!plan.can_edit && !this.opt.print;
        this.tasks = $.map(tasks || [], function (t) {
            return {key: String(t.id), level: +t.level || 0, name: t.name || '', progress: +t.progress || 0, duration: +t.duration || 0, start: t.start || '', end: t.end || '',
                pred: $.map(t.pred || [], function (x) { return String(x); }), remark: t.remark || '', extra: $.extend({}, t.extra || {})};
        });
        this.sel = Math.min(this.sel, this.tasks.length - 1);
        this.setNowork(plan.nowork, true);
        this.setDirty(false);
        this.schedule();
        this.render();
    };
    P.setNowork = function (nw, quiet) {
        var ex = {};
        this.plan.nowork = nw || {};
        $.each(this.plan.nowork.extra || [], function (i, d) { ex[d] = true; });
        this._extra = ex;
        this._nwc = {};
        this._nwk = {};
        if (!quiet) { this.schedule(); this.render(); }
    };
    P.setDirty = function (v) {
        this.dirty = v;
        if (this.opt.onDirty) this.opt.onDirty(v);
    };

    /** 排程：葉子任務按開始時間 / 前置任務計算；大項按子任務匯總 */
    P.schedule = function () {
        var T = this.tasks, n = T.length, by = {}, i, j, self = this;
        var base = d2n(this.plan.start_date) || todayN();
        for (i = 0; i < n; i++) {
            T[i]._i = i;
            T[i]._parent = i + 1 < n && T[i + 1].level > T[i].level;
            T[i]._err = '';
            by[T[i].key] = T[i];
        }
        this._by = by;
        var pass, changed = true;
        for (pass = 0; pass <= n + 1 && changed; pass++) {
            changed = false;
            for (i = 0; i < n; i++) {
                var t = T[i];
                if (t._parent) continue;
                var m = null;
                $.each(t.pred, function (k, pk) { var p = by[pk]; if (p && p._e !== undefined && (m === null || p._e > m)) m = p._e; });
                var s = m !== null ? this.workFrom(m + 1) : this.workFrom(d2n(t.start) || base);
                var e = t.duration > 0 ? this.addWork(s, t.duration) : s;
                if (s !== t._s || e !== t._e) { changed = true; t._s = s; t._e = e; }
            }
            for (i = n - 1; i >= 0; i--) {
                var p = T[i];
                if (!p._parent) continue;
                var s1 = null, e1 = null, w = 0, sum = 0;
                for (j = i + 1; j < n && T[j].level > p.level; j++) {
                    var c = T[j];
                    if (c._s === undefined) continue;
                    if (s1 === null || c._s < s1) s1 = c._s;
                    if (e1 === null || c._e > e1) e1 = c._e;
                    if (!c._parent) { var wt = Math.max(1, c.duration); w += wt; sum += wt * c.progress; }
                }
                if (s1 === null) s1 = e1 = base;
                if (s1 !== p._s || e1 !== p._e) { changed = true; p._s = s1; p._e = e1; }
                p.progress = w ? Math.round(sum / w) : 0;
                p.duration = this.countWork(s1, e1);
            }
        }
        var cyc = changed;
        $.each(T, function (k, t) {
            t.start = n2d(t._s);
            t.end = n2d(t._e);
            if (cyc && t.pred.length) t._err = '前置任務存在循環';
        });
        this.cycle = cyc;
        return !cyc;
    };

    P.visible = function () {
        var out = [], hide = Infinity;
        $.each(this.tasks, function (i, t) {
            if (t.level > hide) return;
            hide = Infinity;
            out.push(i);
            if (t._col && t._parent) hide = t.level;
        });
        return out;
    };
    P.leftCols = function () {
        var pr = this.opt.print;
        var c = [{k: 'no', t: '序', w: 34}, {k: 'name', t: '任務名稱', w: pr ? 190 : 230}, {k: 'progress', t: '實際完成%', w: 66}, {k: 'duration', t: '工期', w: 50},
            {k: 'start', t: '開始時間', w: 84}, {k: 'end', t: '完成時間', w: 84}, {k: 'pred', t: '前置任務', w: 64}, {k: 'remark', t: '備註', w: pr ? 110 : 150}];
        var T = this.tasks, used = function (f) { for (var i = 0; i < T.length; i++) if (f(T[i])) return true; return false; };
        if (pr && !used(function (t) { return t.remark; })) c.pop();
        $.each(this.cols, function (i, x) {
            if (pr && !used(function (t) { return t.extra[x.key]; })) return;
            c.push({k: 'x:' + x.key, t: x.title, w: pr ? Math.min(x.w, 90) : x.w, custom: x.key});
        });
        if (this.editable) c.push({k: '_add', t: '添加新列', w: 76});
        return c;
    };
    P.predText = function (t) {
        var by = this._by;
        return $.map(t.pred, function (k) { return by[k] ? by[k]._i + 1 : null; }).join(',');
    };
    P.cell = function (t, c, i) {
        var v, ro = !this.editable;
        switch (c.k) {
            case 'no': return '<td class="n">' + (i + 1) + '</td>';
            case 'name':
                var pad = t.level * 14, tg = t._parent ? '<span class="pg-tg" data-tg="' + i + '">' + (t._col ? '+' : '−') + '</span>' : '<span class="pg-tg"></span>';
                return '<td title="' + esc(t.name) + '"><div class="pg-name" style="padding-left:' + pad + 'px;">' + tg + (ro ? '<span>' + esc(t.name) + '</span>' : this.inp(i, 'name', t.name)) + '</div></td>';
            case 'progress': v = t.progress + '%'; ro = ro || t._parent; break;
            case 'duration': v = t.duration + '天'; ro = ro || t._parent; break;
            case 'start': v = t.start; ro = ro || t._parent || t.pred.length > 0; break;
            case 'end': v = t.end; ro = ro || t._parent; break;
            case 'pred': v = this.predText(t); break;
            case 'remark': v = t.remark; break;
            case '_add': return '<td></td>';
            default: v = t.extra[c.custom] || '';
        }
        var cls = /^(progress|duration|start|end|pred)$/.test(c.k) ? ' class="c"' : '';
        if (ro) return '<td' + cls + ' title="' + esc(c.k === 'start' && t.pred.length && !t._parent ? '由前置任務決定' : v) + '">' + esc(v) + '</td>';
        if (c.k === 'progress') v = t.progress;
        if (c.k === 'duration') v = t.duration;
        return '<td' + cls + '>' + this.inp(i, c.k, v) + '</td>';
    };
    P.inp = function (i, k, v) { return '<input class="pg-in" data-r="' + i + '" data-c="' + esc(k) + '" value="' + esc(v) + '"' + (/^(progress|duration|start|end|pred)$/.test(k) ? ' style="text-align:center;"' : '') + '/>'; };

    P.range = function () {
        var a = null, b = null;
        $.each(this.tasks, function (i, t) { if (a === null || t._s < a) a = t._s; if (b === null || t._e > b) b = t._e; });
        var base = d2n(this.plan.start_date) || todayN();
        if (a === null) { a = base; b = base + 30; }
        var from = a - 3, to = Math.max(b + 10, from + 45);
        if (this.zoom === 'month') {
            var f = new Date(from * DAY), t2 = new Date(to * DAY);
            from = Math.round(Date.UTC(f.getUTCFullYear(), f.getUTCMonth(), 1) / DAY);
            to = Math.round(Date.UTC(t2.getUTCFullYear(), t2.getUTCMonth() + 1, 0) / DAY);
        } else if (this.zoom === 'week') {
            from -= ((from % 7) + 10) % 7;
        }
        return {from: from, to: to};
    };

    P.render = function () {
        var self = this, $el = this.$el, pr = this.opt.print;
        var $l0 = $el.find('.pg-l'), $r0 = $el.find('.pg-r');
        var st = $l0.length ? {lt: $l0.scrollTop(), ll: $l0.scrollLeft(), rl: $r0.scrollLeft()} : null;
        var cols = this.leftCols(), vis = this.visible(), T = this.tasks, i, h = [];
        var lw = 0;
        $.each(cols, function (k, c) { lw += c.w; });
        // 左側表格
        h.push('<table class="pg-t" style="width:' + lw + 'px;"><colgroup>');
        $.each(cols, function (k, c) { h.push('<col style="width:' + c.w + 'px;"/>'); });
        h.push('</colgroup><thead><tr>');
        $.each(cols, function (k, c) {
            if (c.k === '_add') h.push('<th class="pg-add"><a data-act="addcol" title="添加自定義列">+ 添加新列</a></th>');
            else if (c.custom && self.editable) h.push('<th title="雙擊修改列名"' + ' data-col="' + c.custom + '">' + esc(c.t) + '<a class="pg-cx" data-delcol="' + c.custom + '" title="刪除該列">×</a></th>');
            else h.push('<th>' + esc(c.t) + (c.k === 'duration' ? '<br/><span style="color:#888;font-size:11px;">工作日</span>' : '') + '</th>');
        });
        h.push('</tr></thead><tbody>');
        $.each(vis, function (k, i) {
            var t = T[i];
            h.push('<tr data-i="' + i + '" class="' + (t._parent ? 'pg-par ' : '') + (i === self.sel ? 'pg-sel ' : '') + (t._err ? 'pg-err' : '') + '"' + (t._err ? ' title="' + esc(t._err) + '"' : '') + '>');
            $.each(cols, function (m, c) { h.push(self.cell(t, c, i)); });
            h.push('</tr>');
        });
        h.push('</tbody></table>');
        if (!T.length) h.push('<div class="pg-empty">' + (this.editable ? '點擊「新增任務」開始排計劃' : '暫無任務') + '</div>');
        var left = h.join('');

        // 右側圖示
        var rg = this.range(), from = rg.from, to = rg.to, days = to - from + 1;
        var pw = this.opt.width || 1050, dw = pr ? Math.max(1.2, Math.min(22, Math.max(pw - lw - 8, pw * 0.45) / days)) : Z[this.zoom];
        var W = Math.ceil(days * dw), H = Math.max(vis.length, 1) * RH;
        var zoom = pr ? (dw >= 14 ? 'day' : dw >= 5 ? 'week' : 'month') : this.zoom;
        var r = [], n, d, x;
        var h1 = [], h2 = [], bg = [];
        function grp(fmt, row) {
            var cur = null, start = from;
            for (n = from; n <= to + 1; n++) {
                var key = n <= to ? fmt(new Date(n * DAY)) : null;
                if (key !== cur) {
                    if (cur !== null) row.push('<div class="pg-hc" style="left:' + ((start - from) * dw) + 'px;width:' + ((n - start) * dw) + 'px;" title="' + esc(cur) + '">' + ((n - start) * dw > 28 ? esc(cur) : '') + '</div>');
                    cur = key; start = n;
                }
            }
        }
        if (zoom === 'month') {
            grp(function (d) { return d.getUTCFullYear() + '年'; }, h1);
            grp(function (d) { return (d.getUTCMonth() + 1) + '月'; }, h2);
        } else {
            grp(function (d) { return d.getUTCFullYear() + '年' + (d.getUTCMonth() + 1) + '月'; }, h1);
            if (zoom === 'week') grp(function (d) { var m = new Date(d.getTime() - (((d.getUTCDay() + 6) % 7) * DAY)); return (m.getUTCMonth() + 1) + '/' + m.getUTCDate(); }, h2);
        }
        for (n = from; n <= to; n++) {
            var why = this.reason(n), kind = this._nwk[n];
            if (zoom === 'day') {
                d = new Date(n * DAY);
                h2.push('<div class="pg-hc' + (why ? ' nw-' + kind : '') + '" style="left:' + ((n - from) * dw) + 'px;width:' + dw + 'px;" title="' + esc(n2d(n) + (why ? ' 不能施工：' + why : '')) + '">' + d.getUTCDate() + '</div>');
            }
            if (why) bg.push('<div class="pg-nw ' + kind + '" style="left:' + ((n - from) * dw) + 'px;width:' + dw + 'px;"></div>');
        }
        r.push('<div class="pg-rh" style="width:' + W + 'px;"><div class="pg-h1">' + h1.join('') + '</div><div class="pg-h2">' + h2.join('') + '</div></div>');
        var grid = zoom === 'day' ? 'background-image:linear-gradient(to right,#eee 1px,transparent 1px);background-size:' + dw + 'px ' + RH + 'px;' : 'background-image:linear-gradient(to bottom,transparent ' + (RH - 1) + 'px,#f0f0f0 1px);background-size:100% ' + RH + 'px;';
        r.push('<div class="pg-rb" style="width:' + W + 'px;height:' + H + 'px;' + grid + '">');
        r.push(bg.join(''));
        var rowOf = {}, deps = [];
        $.each(vis, function (k, i) { rowOf[i] = k; });
        $.each(vis, function (k, i) {
            var t = T[i], top = k * RH, x1 = (t._s - from) * dw, w = (t._e - t._s + 1) * dw;
            if (i === self.sel) r.push('<div class="pg-rs" style="top:' + top + 'px;"></div>');
            var tip = esc(t.name + '\n' + t.start + ' ~ ' + t.end + '　工期 ' + t.duration + ' 天　完成 ' + t.progress + '%');
            if (t._parent) r.push('<div class="pg-sum" data-i="' + i + '" style="left:' + x1 + 'px;width:' + w + 'px;top:' + (top + 7) + 'px;" title="' + tip + '"><div class="pg-prog" style="width:' + t.progress + '%;"></div></div>');
            else if (t.duration === 0) { r.push('<div class="pg-ms" data-i="' + i + '" style="left:' + (x1 + dw / 2 - 6) + 'px;top:' + (top + 6) + 'px;" title="' + tip + '"></div>'); w = dw / 2 + 6; }
            else r.push('<div class="pg-bar" data-i="' + i + '" style="left:' + x1 + 'px;width:' + Math.max(w, 2) + 'px;top:' + (top + 6) + 'px;" title="' + tip + '"><div class="pg-prog" style="width:' + t.progress + '%;"></div></div>');
            r.push('<div class="pg-lbl" style="left:' + (x1 + w + 6) + 'px;top:' + top + 'px;">' + esc((pr || zoom !== 'day' ? '' : t.name + ' ') + t.progress + '%') + '</div>');
            $.each(t.pred, function (m, pk) { var p = self._by[pk]; if (p && rowOf[p._i] !== undefined) deps.push([p, t]); });
        });
        var tn = todayN();
        if (tn >= from && tn <= to) r.push('<div class="pg-today" style="left:' + ((tn - from) * dw + dw / 2) + 'px;" title="今天"></div>');
        if (deps.length) {
            var path = [];
            $.each(deps, function (k, pq) {
                var p = pq[0], t = pq[1];
                var px = (p._e - from + 1) * dw, py = rowOf[p._i] * RH + RH / 2, tx = (t._s - from) * dw, ty = rowOf[t._i] * RH + RH / 2;
                if (p.duration === 0 && !p._parent) px = (p._s - from) * dw + dw / 2 + 6;
                var dy = ty > py ? -1 : 1;
                if (tx >= px + 10) path.push('M' + px + ' ' + py + 'H' + (px + 5) + 'V' + ty + 'H' + (tx - 1));
                else path.push('M' + px + ' ' + py + 'H' + (px + 5) + 'V' + (ty + dy * RH / 2) + 'H' + (tx - 8) + 'V' + ty + 'H' + (tx - 1));
            });
            r.push('<svg class="pg-dep" width="' + W + '" height="' + H + '"><defs><marker id="pgarr" markerWidth="6" markerHeight="6" refX="5" refY="3" orient="auto"><path d="M0,0 L6,3 L0,6 z" fill="#555"/></marker></defs>'
                + '<path d="' + path.join(' ') + '" fill="none" stroke="#555" stroke-width="1" marker-end="url(#pgarr)"/></svg>');
        }
        r.push('</div>');
        this._from = from;
        this._dw = dw;

        if (!this.lw) this.lw = Math.min(lw + 2, Math.max(300, Math.round(($el.width() || 1000) * 0.55)));
        $el.html('<div class="pg' + (pr ? ' pg-print' : '') + '"><div class="pg-l" style="width:' + (pr ? lw + 1 : this.lw) + 'px;">' + left + '</div>' + (pr ? '' : '<div class="pg-sp"></div>')
            + '<div class="pg-r"' + (pr ? ' style="width:' + W + 'px;"' : '') + '>' + r.join('') + '</div></div>');
        if (!pr) this.bind();
        else if (lw + W + 2 > pw) $el.children('.pg').css('zoom', pw / (lw + W + 2));
        if (st) {
            $el.find('.pg-l').scrollTop(st.lt).scrollLeft(st.ll);
            $el.find('.pg-r').scrollTop(st.lt).scrollLeft(st.rl);
        }
    };

    P.bind = function () {
        var self = this, $el = this.$el, $l = $el.find('.pg-l'), $r = $el.find('.pg-r'), lock = false;
        $l.on('scroll', function () { if (lock) { lock = false; return; } if ($r.scrollTop() !== $l.scrollTop()) { lock = true; $r.scrollTop($l.scrollTop()); } });
        $r.on('scroll', function () { if (lock) { lock = false; return; } if ($l.scrollTop() !== $r.scrollTop()) { lock = true; $l.scrollTop($r.scrollTop()); } });
        $el.find('.pg-sp').on('mousedown', function (e) {
            var x0 = e.pageX, w0 = $l.width();
            $(document).on('mousemove.pgsp', function (ev) { self.lw = Math.max(120, w0 + ev.pageX - x0); $l.css('width', self.lw); })
                .on('mouseup.pgsp', function () { $(document).off('.pgsp'); });
            e.preventDefault();
        });
        $l.on('mousedown', 'tr[data-i]', function () { self.select(+$(this).attr('data-i'), true); });
        $r.on('mousedown', '[data-i]', function () { self.select(+$(this).attr('data-i'), true); });
        $r.on('mousedown', '.pg-rb', function (e) {
            if ($(e.target).is('[data-i]')) return;
            var k = Math.floor((e.pageY - $(this).offset().top) / RH), vis = self.visible();
            if (vis[k] !== undefined) self.select(vis[k], true);
        });
        $l.on('click', '[data-tg]', function () { var t = self.tasks[+$(this).attr('data-tg')]; t._col = !t._col; self.render(); });
        $l.on('click', '[data-act=addcol]', function () { self.addCol(); });
        $l.on('click', '[data-delcol]', function (e) { e.stopPropagation(); self.delCol($(this).attr('data-delcol')); });
        $l.on('dblclick', 'th[data-col]', function () { self.renameCol($(this).attr('data-col')); });
        $l.on('keydown', 'input.pg-in', function (e) {
            if (e.keyCode === 13 || e.keyCode === 38 || e.keyCode === 40) {
                var $tr = $(this).closest('tr'), $to = e.keyCode === 38 ? $tr.prev() : $tr.next(), c = $(this).attr('data-c');
                self._next = $to.length ? {r: +$to.attr('data-i'), c: c} : null;
                e.preventDefault();
                this.blur();
                if (!self._pending && self._next) { self.focusCell(self._next); self._next = null; }
            }
        });
        $l.on('change', 'input.pg-in', function () {
            var r = +$(this).attr('data-r'), c = $(this).attr('data-c'), v = $(this).val();
            self._pending = true;
            setTimeout(function () {
                self._pending = false;
                var a = document.activeElement, keep = self._next || ($(a).is('input.pg-in') ? {r: +$(a).attr('data-r'), c: $(a).attr('data-c')} : null);
                self._next = null;
                self.edit(r, c, v);
                if (keep) self.focusCell(keep);
            }, 0);
        });
    };
    P.focusCell = function (k) {
        var $i = this.$el.find('input.pg-in[data-r="' + k.r + '"][data-c="' + k.c + '"]');
        if ($i.length) { $i.focus(); $i[0].select(); }
        this.select(k.r, false);
    };
    P.select = function (i, scroll) {
        if (i === this.sel) return;
        this.sel = i;
        this.$el.find('tr.pg-sel').removeClass('pg-sel');
        this.$el.find('tr[data-i="' + i + '"]').addClass('pg-sel');
        var k = $.inArray(i, this.visible());
        this.$el.find('.pg-rs').remove();
        if (k >= 0) this.$el.find('.pg-rb').append('<div class="pg-rs" style="top:' + (k * RH) + 'px;"></div>');
        if (this.opt.onSelect) this.opt.onSelect(i);
    };
    function warn(m) { if (window.PM) PM.alert(m); else alert(m); }

    P.edit = function (i, c, v) {
        var t = this.tasks[i];
        if (!t) return;
        v = $.trim(v);
        if (c === 'name') t.name = v.slice(0, 255);
        else if (c === 'remark') t.remark = v.slice(0, 1000);
        else if (c.indexOf('x:') === 0) t.extra[c.slice(2)] = v.slice(0, 500);
        else if (c === 'progress') {
            var p = parseInt(v.replace('%', ''), 10);
            if (isNaN(p) || p < 0 || p > 100) warn('完成百分比應為 0–100'); else t.progress = p;
        } else if (c === 'duration') {
            var d = parseInt(v, 10);
            if (isNaN(d) || d < 0 || d > 36500) warn('工期應為 0 或正整數（工作日）；0 表示里程碑'); else t.duration = d;
        } else if (c === 'start') {
            var s = d2n(v);
            if (s === null) warn('開始時間格式：YYYY-MM-DD');
            else { if (!this.isWork(s)) warn(v + ' 為不能施工日（' + this.reason(s) + '），已順延到下一個可施工日'); t.start = n2d(s); }
        } else if (c === 'end') {
            var e = d2n(v);
            if (e === null) warn('完成時間格式：YYYY-MM-DD');
            else if (e < t._s) warn('完成時間不能早於開始時間 ' + t.start);
            else t.duration = Math.max(1, this.countWork(t._s, e));
        } else if (c === 'pred') {
            var old = t.pred.slice(), keys = [], bad = [], self = this;
            $.each(v.split(/[,，;；\s]+/), function (k, x) {
                if (x === '') return;
                var no = parseInt(x, 10), q = self.tasks[no - 1];
                if (!q || isNaN(no) || q === t || String(no) !== x.replace(/^0+/, '')) bad.push(x);
                else if ($.inArray(q.key, keys) < 0) keys.push(q.key);
            });
            if (bad.length) warn('前置任務填寫任務的序號，多個用逗號分隔；無效：' + bad.join(','));
            t.pred = keys;
            if (!this.schedule()) { t.pred = old; warn('前置任務不能形成循環（包括大項與其子任務之間）'); }
        }
        this.schedule();
        this.setDirty(true);
        this.render();
    };

    P.blockEnd = function (i) { var T = this.tasks, j = i + 1; while (j < T.length && T[j].level > T[i].level) j++; return j; };
    P.newTask = function (level, start) {
        return {key: 'n' + (++this.seq), level: level, name: '新任務', progress: 0, duration: 1, start: start || this.plan.start_date, end: '', pred: [], remark: '', extra: {}};
    };
    /** child: 作為所選任務的子任務插入 */
    P.addTask = function (child) {
        var T = this.tasks, i = this.sel, t;
        if (i < 0 || i >= T.length) { t = this.newTask(0, T.length ? T[T.length - 1].start : ''); T.push(t); this.sel = T.length - 1; }
        else {
            var cur = T[i], at = child ? i + 1 : this.blockEnd(i);
            t = this.newTask(child ? Math.min(9, cur.level + 1) : cur.level, cur.start);
            T.splice(at, 0, t);
            cur._col = false;
            this.sel = at;
        }
        this.changed();
        this.focusCell({r: this.sel, c: 'name'});
    };
    P.delTask = function () {
        var i = this.sel, T = this.tasks;
        if (i < 0 || !T[i]) return warn('請先選擇任務');
        var j = this.blockEnd(i), gone = {};
        $.each(T.slice(i, j), function (k, t) { gone[t.key] = true; });
        T.splice(i, j - i);
        $.each(T, function (k, t) { t.pred = $.grep(t.pred, function (x) { return !gone[x]; }); });
        this.sel = Math.min(i, T.length - 1);
        this.changed();
    };
    P.indent = function (d) {
        var i = this.sel, T = this.tasks;
        if (i < 0 || !T[i]) return warn('請先選擇任務');
        if (d > 0 && (i === 0 || T[i - 1].level < T[i].level)) return;
        if (d < 0 && T[i].level === 0) return;
        if (d > 0 && T[i].level >= 9) return;
        var j = this.blockEnd(i);
        for (var k = i; k < j; k++) T[k].level = Math.max(0, Math.min(9, T[k].level + d));
        if (d > 0) T[i - 1]._col = false;
        this.changed();
    };
    P.move = function (d) {
        var i = this.sel, T = this.tasks;
        if (i < 0 || !T[i]) return warn('請先選擇任務');
        var lv = T[i].level, j = this.blockEnd(i), blk;
        if (d < 0) {
            var k = i - 1;
            while (k >= 0 && T[k].level > lv) k--;
            if (k < 0 || T[k].level < lv) return;
            blk = T.splice(i, j - i);
            Array.prototype.splice.apply(T, [k, 0].concat(blk));
            this.sel = k;
        } else {
            if (j >= T.length || T[j].level !== lv) return;
            var e = this.blockEnd(j);
            blk = T.splice(j, e - j);
            Array.prototype.splice.apply(T, [i, 0].concat(blk));
            this.sel = i + blk.length;
        }
        this.changed();
    };
    P.changed = function () {
        this.schedule();
        this.setDirty(true);
        this.render();
    };
    P.addCol = function () {
        var self = this;
        if (this.cols.length >= 20) return warn('最多 20 個自定義列');
        $.messager.prompt('添加新列', '列名稱（如：負責人、工種、數量）', function (v) {
            v = $.trim(v || '');
            if (!v) return;
            var key;
            do { key = 'c' + Math.random().toString(36).slice(2, 8); } while ($.grep(self.cols, function (c) { return c.key === key; }).length);
            self.cols.push({key: key, title: v.slice(0, 30), w: 100});
            self.changed();
        });
    };
    P.renameCol = function (key) {
        var self = this, col = $.grep(this.cols, function (c) { return c.key === key; })[0];
        if (!col) return;
        $.messager.prompt('修改列名', '列名稱', function (v) {
            v = $.trim(v || '');
            if (!v) return;
            col.title = v.slice(0, 30);
            self.changed();
        });
        setTimeout(function () { $('.messager-input').val(col.title).select(); }, 50);
    };
    P.delCol = function (key) {
        var self = this, col = $.grep(this.cols, function (c) { return c.key === key; })[0];
        if (!col) return;
        $.messager.confirm('確認', '刪除列「' + esc(col.title) + '」及其內容？', function (r) {
            if (!r) return;
            self.cols = $.grep(self.cols, function (c) { return c.key !== key; });
            $.each(self.tasks, function (k, t) { delete t.extra[key]; });
            self.changed();
        });
    };
    P.setZoom = function (z) { this.zoom = z; this.render(); };
    P.scrollToday = function () {
        var n = todayN(), $r = this.$el.find('.pg-r');
        $r.scrollLeft(Math.max(0, (n - this._from) * this._dw - $r.width() / 3));
    };
    P.toJSON = function () {
        return $.map(this.tasks, function (t) {
            return {key: t.key, level: t.level, name: t.name, progress: t.progress, duration: t.duration, start: t.start, end: t.end, pred: t.pred, remark: t.remark, extra: t.extra};
        });
    };
})();
