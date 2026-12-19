/* DWG / DXF 圖形轉換：libredwg-web 解析得到的 DwgDatabase → 線段 / 填充 / 文字顯示列表（不依賴 DOM，可在 Node 中測試） */
(function (G) {
    'use strict';
    var TAU = Math.PI * 2, MAX_PTS = 6e6;

    /** AutoCAD 顏色索引（ACI）→ #rrggbb；7 號為前景色（黑底白、白底黑），返回 '7' */
    function aci(i) {
        i = Math.abs(i | 0);
        var base = [null, '#ff0000', '#ffff00', '#00ff00', '#00ffff', '#0000ff', '#ff00ff', '7', '#808080', '#c0c0c0'];
        if (i < 10) return base[i] || '7';
        if (i >= 250) { var g = [51, 91, 132, 173, 214, 255][i - 250]; return rgb(g, g, g); }
        var h = Math.floor((i - 10) / 10) * 15, k = (i - 10) % 10, v = [1, 1, 0.65, 0.65, 0.5, 0.5, 0.3, 0.3, 0.15, 0.15][k], s = k % 2 ? 0.5 : 1;
        var c = v * s, x = c * (1 - Math.abs((h / 60) % 2 - 1)), m = v - c, r = 0, gg = 0, b = 0;
        if (h < 60) { r = c; gg = x; } else if (h < 120) { r = x; gg = c; } else if (h < 180) { gg = c; b = x; }
        else if (h < 240) { gg = x; b = c; } else if (h < 300) { r = x; b = c; } else { r = c; b = x; }
        return rgb((r + m) * 255, (gg + m) * 255, (b + m) * 255);
    }
    function rgb(r, g, b) {
        return '#' + [r, g, b].map(function (v) { v = Math.max(0, Math.min(255, Math.round(v))).toString(16); return v.length < 2 ? '0' + v : v; }).join('');
    }

    // 2D 仿射矩陣 [a, b, c, d, e, f]：x' = a·x + c·y + e，y' = b·x + d·y + f
    var I = [1, 0, 0, 1, 0, 0];
    function mul(m, n) {
        return [m[0] * n[0] + m[2] * n[1], m[1] * n[0] + m[3] * n[1], m[0] * n[2] + m[2] * n[3], m[1] * n[2] + m[3] * n[3],
            m[0] * n[4] + m[2] * n[5] + m[4], m[1] * n[4] + m[3] * n[5] + m[5]];
    }
    function T(x, y) { return [1, 0, 0, 1, x || 0, y || 0]; }
    function R(a) { var c = Math.cos(a || 0), s = Math.sin(a || 0); return [c, s, -s, c, 0, 0]; }
    function S(x, y) { return [x, 0, 0, y, 0, 0]; }
    function ocs(e) { var z = e.extrusionDirection; return z && z.z < -1e-9 ? [-1, 0, 0, 1, 0, 0] : I; }
    function num(v, d) { v = +v; return isFinite(v) ? v : d; }

    function mtextPlain(s) {
        return String(s || '')
            .replace(/\\U\+([0-9a-fA-F]{4})/g, function (a, h) { return String.fromCharCode(parseInt(h, 16)); })
            .replace(/\\\\/g, '\u0001').replace(/\\[Pp]/g, '\n').replace(/\\~/g, ' ')
            .replace(/\\S([^;]*?)[\^\/#]([^;]*?);/g, '$1/$2')
            .replace(/\\[ACcFfHhQqTtWwp][^;\\]*;/g, '').replace(/\\[LlOoKkNX]/g, '')
            .replace(/[{}]/g, '').replace(/\u0001/g, '\\');
    }
    function textPlain(s) {
        return String(s || '').replace(/%%[cC]/g, '\u00d8').replace(/%%[dD]/g, '\u00b0').replace(/%%[pP]/g, '\u00b1').replace(/%%[uUoOkK]/g, '').replace(/%%%/g, '%');
    }

    function Out() {
        this.strokes = {}; this.fills = {}; this.texts = []; this.views = [];
        this.n = 0; this.box = [Infinity, Infinity, -Infinity, -Infinity]; this.centers = [];
    }
    Out.prototype.ext = function (x, y) {
        var b = this.box;
        if (x < b[0]) b[0] = x; if (y < b[1]) b[1] = y; if (x > b[2]) b[2] = x; if (y > b[3]) b[3] = y;
    };
    /** pts：局部坐標扁平數組 [x0, y0, x1, y1, ...]，按矩陣 m 轉換 */
    Out.prototype.poly = function (m, pts, color, closed) {
        if (pts.length < 4 || this.n > MAX_PTS) return;
        var o = new Array(pts.length), cx = 0, cy = 0, x0 = Infinity, y0 = Infinity, x1 = -Infinity, y1 = -Infinity;
        for (var i = 0; i < pts.length; i += 2) {
            var x = m[0] * pts[i] + m[2] * pts[i + 1] + m[4], y = m[1] * pts[i] + m[3] * pts[i + 1] + m[5];
            if (!isFinite(x) || !isFinite(y)) return;
            o[i] = x; o[i + 1] = y; this.ext(x, y); cx += x; cy += y;
            if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y;
        }
        if (closed && (o[0] !== o[o.length - 2] || o[1] !== o[o.length - 1])) o.push(o[0], o[1]);
        this.n += pts.length / 2;
        this.centers.push(cx * 2 / pts.length, cy * 2 / pts.length, x0, y0, x1, y1);
        (this.strokes[color] || (this.strokes[color] = [])).push(o);
    };
    Out.prototype.fill = function (m, rings, color, alpha) {
        var key = color + (alpha ? '|a' : ''), list = [];
        for (var r = 0; r < rings.length; r++) {
            var pts = rings[r]; if (pts.length < 6) continue;
            var o = new Array(pts.length);
            for (var i = 0; i < pts.length; i += 2) {
                o[i] = m[0] * pts[i] + m[2] * pts[i + 1] + m[4]; o[i + 1] = m[1] * pts[i] + m[3] * pts[i + 1] + m[5];
                if (!isFinite(o[i]) || !isFinite(o[i + 1])) return;
                this.ext(o[i], o[i + 1]);
            }
            this.n += pts.length / 2;
            list.push(o);
        }
        if (list.length) (this.fills[key] || (this.fills[key] = [])).push(list);
    };
    /** 文字：x, y 為插入點；ha 0 左 1 中 2 右；va 0 基線 1 底 2 中 3 頂 */
    Out.prototype.text = function (m, x, y, h, rot, str, color, ha, va, wf) {
        str = String(str || '');
        if (!str.replace(/\s/g, '') || !(h > 0)) return;
        var px = m[0] * x + m[2] * y + m[4], py = m[1] * x + m[3] * y + m[5], k = Math.sqrt(Math.abs(m[0] * m[3] - m[1] * m[2])) || 1;
        if (!isFinite(px) || !isFinite(py)) return;
        var hh = h * k, lines = str.split('\n');
        this.texts.push({x: px, y: py, h: hh, r: (rot || 0) + Math.atan2(m[1], m[0]), s: lines, c: color, ha: ha || 0, va: va || 0, w: wf > 0 ? wf : 1});
        this.ext(px, py);
        var len = 0;
        for (var i = 0; i < lines.length; i++) len = Math.max(len, lines[i].length);
        this.ext(px + Math.cos(rot || 0) * len * hh * 0.8, py + Math.sin(rot || 0) * len * hh * 0.8);
        this.centers.push(px, py, px, py, px, py);
    };

    function arcPts(cx, cy, r, a0, a1, ccw) {
        if (ccw === false) { var t = a0; a0 = -a1; a1 = -t; }
        var sweep = a1 - a0;
        while (sweep <= 0) sweep += TAU;
        if (sweep > TAU + 1e-9) sweep = TAU;
        var n = Math.max(4, Math.min(180, Math.ceil(sweep / TAU * 96))), out = [];
        for (var i = 0; i <= n; i++) {
            var a = a0 + sweep * i / n;
            out.push(cx + r * Math.cos(a), cy + r * (ccw === false ? -Math.sin(a) : Math.sin(a)));
        }
        return out;
    }
    function ellPts(c, maj, ratio, t0, t1, ccw, mirror) {
        var mx = maj.x, my = maj.y, nx = -my * ratio, ny = mx * ratio;
        if (mirror) { nx = -nx; ny = -ny; }
        if (ccw === false) { var t = t0; t0 = TAU - t1; t1 = TAU - t; nx = -nx; ny = -ny; }
        var sweep = t1 - t0;
        while (sweep <= 0) sweep += TAU;
        if (sweep > TAU + 1e-9) sweep = TAU;
        var n = Math.max(8, Math.min(180, Math.ceil(sweep / TAU * 96))), out = [];
        for (var i = 0; i <= n; i++) {
            var a = t0 + sweep * i / n, co = Math.cos(a), si = Math.sin(a);
            out.push(c.x + mx * co + nx * si, c.y + my * co + ny * si);
        }
        return out;
    }
    /** 帶凸度（bulge）的多段線頂點 → 點列 */
    function bulgePts(vs, closed) {
        var out = [], n = vs.length;
        for (var i = 0; i < n; i++) {
            var p = vs[i], q = vs[(i + 1) % n], b = num(p.bulge, 0);
            out.push(num(p.x, 0), num(p.y, 0));
            if ((i === n - 1 && !closed) || !b) continue;
            var dx = q.x - p.x, dy = q.y - p.y, d = Math.sqrt(dx * dx + dy * dy);
            if (!d) continue;
            var th = 4 * Math.atan(b), off = d / 2 / Math.tan(th / 2), cx = (p.x + q.x) / 2 - dy / d * off, cy = (p.y + q.y) / 2 + dx / d * off;
            var r = Math.sqrt((p.x - cx) * (p.x - cx) + (p.y - cy) * (p.y - cy)), a0 = Math.atan2(p.y - cy, p.x - cx);
            var seg = Math.max(2, Math.min(48, Math.ceil(Math.abs(th) / TAU * 64)));
            for (var k = 1; k < seg; k++) { var a = a0 + th * k / seg; out.push(cx + r * Math.cos(a), cy + r * Math.sin(a)); }
        }
        if (closed && n > 1) out.push(num(vs[0].x, 0), num(vs[0].y, 0));
        return out;
    }
    function splinePts(e) {
        var cp = e.controlPoints || [], kn = e.knots || [], p = e.degree || 3, w = e.weights || [];
        if (cp.length >= 2 && kn.length >= cp.length + p + 1) {
            var lo = kn[p], hi = kn[cp.length], n = Math.min(600, Math.max(24, cp.length * 10)), out = [];
            for (var i = 0; i <= n; i++) {
                var u = lo + (hi - lo) * i / n, pt = deBoor(p, kn, cp, w, Math.min(u, hi - 1e-12 * Math.max(1, Math.abs(hi))));
                if (pt) out.push(pt[0], pt[1]);
            }
            if (cp.length && out.length) { out[out.length - 2] = cp[cp.length - 1].x; out[out.length - 1] = cp[cp.length - 1].y; }
            return out;
        }
        var fp = e.fitPoints || [];
        if (fp.length >= 2) return catmull(fp);
        if (cp.length >= 2) return catmull(cp);
        return [];
    }
    function deBoor(p, U, P, W, u) {
        var k = p;
        while (k < P.length - 1 && u >= U[k + 1]) k++;
        var d = [];
        for (var j = 0; j <= p; j++) {
            var q = P[k - p + j]; if (!q) return null;
            var wt = W.length ? num(W[k - p + j], 1) : 1;
            d.push([q.x * wt, q.y * wt, wt]);
        }
        for (var r = 1; r <= p; r++) {
            for (var jj = p; jj >= r; jj--) {
                var i = k - p + jj, den = U[i + p - r + 1] - U[i], a = den ? (u - U[i]) / den : 0;
                d[jj] = [(1 - a) * d[jj - 1][0] + a * d[jj][0], (1 - a) * d[jj - 1][1] + a * d[jj][1], (1 - a) * d[jj - 1][2] + a * d[jj][2]];
            }
        }
        return [d[p][0] / d[p][2], d[p][1] / d[p][2]];
    }
    function catmull(pts) {
        var out = [], n = pts.length;
        for (var i = 0; i < n - 1; i++) {
            var p0 = pts[Math.max(0, i - 1)], p1 = pts[i], p2 = pts[i + 1], p3 = pts[Math.min(n - 1, i + 2)];
            for (var t = 0; t < 1; t += 0.125) {
                var t2 = t * t, t3 = t2 * t;
                out.push(0.5 * (2 * p1.x + (-p0.x + p2.x) * t + (2 * p0.x - 5 * p1.x + 4 * p2.x - p3.x) * t2 + (-p0.x + 3 * p1.x - 3 * p2.x + p3.x) * t3),
                    0.5 * (2 * p1.y + (-p0.y + p2.y) * t + (2 * p0.y - 5 * p1.y + 4 * p2.y - p3.y) * t2 + (-p0.y + 3 * p1.y - 3 * p2.y + p3.y) * t3));
            }
        }
        out.push(pts[n - 1].x, pts[n - 1].y);
        return out;
    }
    function hatchRings(e) {
        var rings = [];
        (e.boundaryPaths || []).forEach(function (bp) {
            if (bp.vertices && bp.vertices.length) { rings.push(bulgePts(bp.vertices, true)); return; }
            var pts = [];
            (bp.edges || []).forEach(function (ed) {
                var seg = [];
                if (ed.type === 1 && ed.start && ed.end) seg = [ed.start.x, ed.start.y, ed.end.x, ed.end.y];
                else if (ed.type === 2 && ed.center) seg = arcPts(ed.center.x, ed.center.y, ed.radius, ed.startAngle, ed.endAngle, ed.isCCW !== false);
                else if (ed.type === 3 && ed.center && ed.end) seg = ellPts(ed.center, ed.end, num(ed.lengthOfMinorAxis, 1), ed.startAngle, ed.endAngle, ed.isCCW !== false, false);
                else if (ed.type === 4) seg = splinePts(ed);
                for (var i = 0; i < seg.length; i++) pts.push(seg[i]);
            });
            if (pts.length >= 6) rings.push(pts);
        });
        return rings;
    }

    /** 解析結果 → {model, layouts:[{name, out}]}；out 為顯示列表 */
    function build(db) {
        var layers = {}, blocks = {}, byHandle = {}, owner = {};
        ((db.tables && db.tables.LAYER && db.tables.LAYER.entries) || []).forEach(function (l) { layers[l.name] = l; });
        var brs = (db.tables && db.tables.BLOCK_RECORD && db.tables.BLOCK_RECORD.entries) || [];
        brs.forEach(function (b) { blocks[b.name] = b; byHandle[b.handle] = b; });
        (db.entities || []).forEach(function (e) { (owner[e.ownerBlockRecordSoftId] || (owner[e.ownerBlockRecordSoftId] = [])).push(e); });
        function ents(b) { return b ? (owner[b.handle] && owner[b.handle].length ? owner[b.handle] : (b.entities || [])) : []; }
        var stats = {skipped: {}};

        function color(e, ctx) {
            var lay = e.layer === '0' && ctx.layer ? ctx.layer : e.layer, L = layers[lay], ci = e.colorIndex;
            if (ci === 256 || ci === undefined || ci === null) return L ? aci(L.colorIndex) : '7';
            if (ci === 0) return ctx.color || '7';
            return aci(ci);
        }
        function hidden(e, ctx) {
            if (e.isVisible === false) return true;
            var lay = e.layer === '0' && ctx.layer ? ctx.layer : e.layer, L = layers[lay];
            return !!(L && (L.off || L.frozen || L.colorIndex < 0));
        }
        function draw(list, out, ctx, depth) {
            for (var i = 0; i < list.length; i++) {
                if (out.n > MAX_PTS) return;
                try { one(list[i], out, ctx, depth); } catch (err) { stats.skipped[list[i].type + '!'] = (stats.skipped[list[i].type + '!'] || 0) + 1; }
            }
        }
        function textEnt(t, M, c) {
            var h = num(t.textHeight, 0), ha = t.halign | 0, va = t.valign | 0, p = t.startPoint || {x: 0, y: 0};
            if ((ha || va) && t.endPoint && (t.endPoint.x || t.endPoint.y) && ha !== 3 && ha !== 5) p = t.endPoint;
            if (ha === 4) { ha = 1; va = 2; }
            if (ha > 2) ha = 0;
            out_.text(M, p.x, p.y, h, num(t.rotation, 0), textPlain(t.text), c, ha, va, num(t.xScale, 1));
        }
        var out_;
        function one(e, out, ctx, depth) {
            out_ = out;
            if (hidden(e, ctx)) return;
            var c = color(e, ctx), M = mul(ctx.M, ocs(e)), t = e.type;
            switch (t) {
            case 'LINE': out.poly(ctx.M, [e.startPoint.x, e.startPoint.y, e.endPoint.x, e.endPoint.y], c); break;
            case 'LWPOLYLINE': if (e.vertices && e.vertices.length > 1) out.poly(M, bulgePts(e.vertices, e.flag & 1), c); break;
            case 'POLYLINE2D': case 'POLYLINE3D':
                if (e.flag & 64) break;
                var vs = (e.vertices || []).filter(function (v) { return !(v.flag & 16); });
                if (vs.length > 1) out.poly(t === 'POLYLINE2D' ? M : ctx.M, bulgePts(vs, e.flag & 1), c);
                break;
            case 'CIRCLE': out.poly(M, arcPts(e.center.x, e.center.y, e.radius, 0, TAU), c, true); break;
            case 'ARC': out.poly(M, arcPts(e.center.x, e.center.y, e.radius, e.startAngle, e.endAngle), c); break;
            case 'ELLIPSE': out.poly(ctx.M, ellPts(e.center, e.majorAxisEndPoint, num(e.axisRatio, 1), num(e.startAngle, 0), num(e.endAngle, TAU), true, e.extrusionDirection && e.extrusionDirection.z < 0), c); break;
            case 'SPLINE': out.poly(ctx.M, splinePts(e), c); break;
            case 'TEXT': textEnt(e, M, c); break;
            case 'ATTRIB':
                if (!(e.flags & 1) && e.text) textEnt(e.text, M, c);
                break;
            case 'MTEXT':
                var ap = (e.attachmentPoint || 1) - 1, d = e.direction, rot = d && (d.x || d.y) ? Math.atan2(d.y, d.x) : num(e.rotation, 0);
                out.text(ctx.M, e.insertionPoint.x, e.insertionPoint.y, num(e.textHeight, 0), rot, textPlain(mtextPlain(e.text)), c, ap % 3, [3, 2, 1][Math.floor(ap / 3)] || 3, 1, 1);
                out.texts.length && (out.texts[out.texts.length - 1].ml = num(e.lineSpacing, 1));
                break;
            case 'INSERT':
                var blk = blocks[e.name];
                if (!blk || depth > 12) break;
                var bp = blk.basePoint || {x: 0, y: 0}, cols = Math.max(1, e.columnCount | 0), rows = Math.max(1, e.rowCount | 0);
                var sub = {color: c, layer: e.layer === '0' && ctx.layer ? ctx.layer : e.layer};
                for (var ci = 0; ci < cols && ci < 100; ci++) {
                    for (var ri = 0; ri < rows && ri < 100; ri++) {
                        sub.M = mul(mul(mul(mul(M, T(e.insertionPoint.x, e.insertionPoint.y)), R(num(e.rotation, 0))), T(ci * num(e.columnSpacing, 0), ri * num(e.rowSpacing, 0))),
                            mul(S(num(e.xScale, 1) || 1, num(e.yScale, 1) || 1), T(-bp.x, -bp.y)));
                        draw(ents(blk), out, sub, depth + 1);
                    }
                }
                if (e.attribs) draw(e.attribs, out, ctx, depth + 1);
                break;
            case 'DIMENSION':
                var db_ = blocks[e.name];
                if (db_ && depth <= 12) draw(ents(db_), out, {M: mul(M, T(e.insertionPoint ? e.insertionPoint.x : 0, e.insertionPoint ? e.insertionPoint.y : 0)), color: c, layer: e.layer}, depth + 1);
                break;
            case 'ACAD_TABLE':
                var tb = byHandle[e.blockRecordHandle];
                if (tb && depth <= 12) draw(ents(tb), out, {M: ctx.M, color: c, layer: e.layer}, depth + 1);
                break;
            case 'SOLID': case 'TRACE':
                var q = [e.corner1, e.corner2, e.corner4 || e.corner3, e.corner3].filter(Boolean), qp = [];
                q.forEach(function (p) { qp.push(p.x, p.y); });
                out.fill(M, [qp], c);
                break;
            case '3DFACE':
                var f = [e.corner1, e.corner2, e.corner3, e.corner4].filter(Boolean), fp = [];
                f.forEach(function (p) { fp.push(p.x, p.y); });
                out.poly(ctx.M, fp, c, true);
                break;
            case 'HATCH':
                var rings = hatchRings(e);
                if (rings.length) out.fill(M, rings, c, !(e.solidFill === 1 || /^SOLID$/i.test(e.patternName || '')));
                break;
            case 'LEADER':
                var lp = [];
                (e.vertices || []).forEach(function (p) { lp.push(p.x, p.y); });
                out.poly(ctx.M, lp, c);
                break;
            default:
                stats.skipped[t] = (stats.skipped[t] || 0) + 1;
            }
        }

        var ms = null, papers = [];
        brs.forEach(function (b) {
            var n = String(b.name || '').toUpperCase();
            if (n === '*MODEL_SPACE') ms = b;
            else if (n.indexOf('*PAPER_SPACE') === 0) papers.push(b);
        });
        var model = new Out();
        var mlist = ms ? ents(ms) : [];
        if (!mlist.length) mlist = (db.entities || []).filter(function (e) { return !papers.some(function (p) { return p.handle === e.ownerBlockRecordSoftId; }); });
        draw(mlist, model, {M: I}, 0);
        finish(model);

        var names = {};
        ((db.objects && db.objects.LAYOUT) || []).forEach(function (l) { names[l.paperSpaceTableId] = {name: l.layoutName, order: l.tabOrder || 0}; });
        var layouts = [];
        papers.forEach(function (b) {
            var list = ents(b);
            if (!list.length) return;
            var out = new Out(), vps = list.filter(function (e) { return e.type === 'VIEWPORT'; });
            draw(list, out, {M: I}, 0);
            vps.forEach(function (v, i) {
                if (v.viewportId === 1 || (i === 0 && vps.length > 1 && v.viewportId === undefined) || !(v.viewHeight > 0) || !(v.height > 0) || (v.status === 0 && v.viewportId === 1)) return;
                var k = v.height / v.viewHeight, tp = v.targetPoint || {x: 0, y: 0}, dc = v.displayCenter || {x: 0, y: 0}, vc = v.viewportCenter;
                var mx = tp.x + dc.x, my = tp.y + dc.y, tw = num(v.viewTwistAngle, 0);
                var Mv = mul(mul(T(vc.x, vc.y), R(-tw)), mul(S(k, k), T(-mx, -my)));
                out.views.push({clip: [vc.x - v.width / 2, vc.y - v.height / 2, vc.x + v.width / 2, vc.y + v.height / 2], M: Mv});
                out.ext(vc.x - v.width / 2, vc.y - v.height / 2); out.ext(vc.x + v.width / 2, vc.y + v.height / 2);
                out.centers.push(vc.x, vc.y, vc.x - v.width / 2, vc.y - v.height / 2, vc.x + v.width / 2, vc.y + v.height / 2);
            });
            if (!out.n && !out.texts.length && !out.views.length) return;
            finish(out);
            var nm = names[b.handle];
            layouts.push({name: nm ? nm.name : b.name, order: nm ? nm.order : 99, out: out});
        });
        layouts.sort(function (a, b) { return a.order - b.order; });
        var hd = db.header || {}, un = hd.INSUNITS !== undefined ? hd.INSUNITS : hd.insunits;
        return {model: model, layouts: layouts, stats: stats, units: +un || 0};
    }

    /** 計算「適合窗口」範圍：圖元中心取 5%–95% 分位並向外擴大一倍，只合併中心落在其中的圖元範圍，避免遠處零星圖元把圖紙縮得很小 */
    function finish(out) {
        var b = out.box, c = out.centers, n = c.length / 6;
        out.fit = b.slice();
        if (n > 20 && isFinite(b[0])) {
            var xs = [], ys = [], i;
            for (i = 0; i < c.length; i += 6) { xs.push(c[i]); ys.push(c[i + 1]); }
            xs.sort(function (a, b) { return a - b; }); ys.sort(function (a, b) { return a - b; });
            var lo = Math.floor(n * 0.05), hi = Math.min(n - 1, Math.ceil(n * 0.95) - 1);
            var w = (xs[hi] - xs[lo]) || 1, h = (ys[hi] - ys[lo]) || 1, k = [xs[lo] - w, ys[lo] - h, xs[hi] + w, ys[hi] + h], f = [Infinity, Infinity, -Infinity, -Infinity];
            for (i = 0; i < c.length; i += 6) {
                if (c[i] < k[0] || c[i] > k[2] || c[i + 1] < k[1] || c[i + 1] > k[3]) continue;
                f[0] = Math.min(f[0], c[i + 2]); f[1] = Math.min(f[1], c[i + 3]); f[2] = Math.max(f[2], c[i + 4]); f[3] = Math.max(f[3], c[i + 5]);
            }
            if (isFinite(f[0])) {
                var fw = (f[2] - f[0]) || 1, fh = (f[3] - f[1]) || 1;
                out.fit = [f[0] - fw * 0.03, f[1] - fh * 0.03, f[2] + fw * 0.03, f[3] + fh * 0.03];
            }
        }
        out.centers = null;
    }

    G.PMCad = {build: build, aci: aci, mtextPlain: mtextPlain};
})(typeof window !== 'undefined' ? window : globalThis);
