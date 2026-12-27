/* AI識庫：對話界面、公司文件 PDF 文字提取（pdf.js，在管理員瀏覽器中完成） */
var PMAi = (function ($) {
    'use strict';
    var LIB = 'resource/lib/', pdfP = null;
    function abs(u) { return new URL(u, location.href).href; }
    function pdfLib() {
        if (!pdfP) pdfP = (new Function('u', 'return import(u)'))(abs(LIB + 'pdfjs/pdf.min.js')).then(function (m) {
            m.GlobalWorkerOptions.workerSrc = abs(LIB + 'pdfjs/pdf.worker.min.js');
            return m;
        });
        return pdfP;
    }
    /** 讀取 PDF 全部文字（最多 2000 頁 / 150 萬字） */
    function pdfText(fileId) {
        return fetch('api/file.php?id=' + fileId, {credentials: 'same-origin'}).then(function (r) {
            var ct = r.headers.get('Content-Type') || '';
            if (!r.ok || ct.indexOf('text/html') >= 0) throw new Error('文件不存在或沒有權限');
            return r.arrayBuffer();
        }).then(function (buf) {
            return pdfLib().then(function (lib) {
                return lib.getDocument({data: new Uint8Array(buf), cMapUrl: abs(LIB + 'pdfjs/cmaps/'), cMapPacked: true, standardFontDataUrl: abs(LIB + 'pdfjs/standard_fonts/'), isEvalSupported: false}).promise;
            });
        }).then(function (pdf) {
            var n = Math.min(pdf.numPages, 2000), out = [], len = 0, i = 0;
            function next() {
                if (++i > n || len > 1500000) { pdf.destroy(); return out.join('\n\n'); }
                return pdf.getPage(i).then(function (p) { return p.getTextContent(); }).then(function (tc) {
                    var s = '';
                    $.each(tc.items, function (k, it) { s += (it.str || '') + (it.hasEOL ? '\n' : ''); });
                    s = $.trim(s);
                    if (s) { out.push('【第 ' + i + ' 頁】\n' + s); len += s.length; }
                    return next();
                });
            }
            return next();
        });
    }
    function esc(s) { return PM.esc(s); }
    /** 簡易 Markdown：粗體、行內代碼、標題、列表、表格、引用編號 */
    function md(t) {
        var lines = String(t || '').split('\n'), html = [], tbl = null, list = null;
        function inline(s) {
            return esc(s).replace(/`([^`]+)`/g, '<code>$1</code>').replace(/\*\*([^*]+)\*\*/g, '<b>$1</b>')
                .replace(/\[(\d{1,2})\]/g, '<sup><a data-ref="$1">[$1]</a></sup>');
        }
        function flush() {
            if (tbl) { html.push('<table>' + tbl.join('') + '</table>'); tbl = null; }
            if (list) { html.push('<' + list.t + ' style="margin:4px 0 4px 20px;padding:0;">' + list.i.join('') + '</' + list.t + '>'); list = null; }
        }
        $.each(lines, function (i, l) {
            var m;
            if (/^\s*\|.*\|\s*$/.test(l)) {
                if (list) flush();
                if (/^\s*\|[\s:\-|]+\|\s*$/.test(l)) return;
                var cells = $.map(l.trim().replace(/^\||\|$/g, '').split('|'), function (c) { return $.trim(c); });
                tbl = tbl || [];
                var tag = tbl.length ? 'td' : 'th';
                tbl.push('<tr>' + $.map(cells, function (c) { return '<' + tag + '>' + inline(c) + '</' + tag + '>'; }).join('') + '</tr>');
                return;
            }
            if ((m = /^\s*(?:[-*•]|(\d+)[.、)])\s+(.*)$/.exec(l))) {
                if (tbl) flush();
                var t = m[1] ? 'ol' : 'ul';
                if (list && list.t !== t) flush();
                list = list || {t: t, i: []};
                list.i.push('<li>' + inline(m[2]) + '</li>');
                return;
            }
            flush();
            if ((m = /^\s*#{1,6}\s+(.*)$/.exec(l))) html.push('<div style="font-weight:bold;margin:6px 0 2px 0;">' + inline(m[1]) + '</div>');
            else if ($.trim(l) === '') html.push('<div style="height:6px;"></div>');
            else html.push('<div>' + inline(l) + '</div>');
        });
        flush();
        return html.join('');
    }

    function init(root, opt) {
        var $r = $(root), $list = $r.find('.ai-list'), $msgs = $r.find('.ai-msgs'), $q = $r.find('textarea'), $send = $r.find('.ai-send');
        var chat = 0, busy = false, ready = true, admin = !!opt.admin;
        function empty() {
            $msgs.html('<div class="ai-empty"><b>AI識庫</b><br/>根據「網盤資料 → 公司文件」中的文件回答問題，回答下方會列出引用的文件。<br/>例如：「安全早會有什麼要求？」「某某合約的保養期是多久？」</div>');
        }
        function bubble(role, html, cls) {
            $msgs.find('.ai-empty').remove();
            var $m = $('<div class="ai-msg"/>').addClass(role === 'user' ? 'u' : 'a').addClass(cls || '').append($('<div class="b"/>').html(html)).appendTo($msgs);
            $msgs.scrollTop($msgs[0].scrollHeight);
            return $m;
        }
        function answer(text, refs) {
            var $m = bubble('assistant', md(text));
            if (refs && refs.length) {
                var $f = $('<div class="refs"/>').text('來源：').appendTo($m.find('.b'));
                $.each(refs, function (i, r) {
                    $('<a target="_blank"/>').attr({href: 'api/file.php?id=' + r.file_id, title: '打開文件'}).attr('data-n', r.n).text('[' + r.n + '] ' + r.name).appendTo($f);
                    if (r.pdf) $('<a target="_blank" title="在「查看圖紙」中打開"/>').attr('href', 'view.php?name=drawing&f=file:' + r.file_id).text('[看圖]').appendTo($f);
                });
            }
            $msgs.scrollTop($msgs[0].scrollHeight);
        }
        $msgs.on('click', 'sup a[data-ref]', function () {
            var $a = $(this).closest('.b').find('.refs a[data-n="' + $(this).data('ref') + '"]');
            if ($a.length) window.open($a.attr('href'));
        });
        function loadChats() {
            $.getJSON('api/ai.php', {act: 'chats'}, function (res) {
                if (!res || !res.ok) return;
                $list.empty();
                $.each(res.rows, function (i, c) {
                    $('<div class="ai-item"/>').attr('data-id', c.id).toggleClass('on', +c.id === chat)
                        .append($('<span class="t"/>').text(c.title || '新對話').attr('title', c.title))
                        .append($('<span class="d"/>').text((c.updated_at || c.created_at || '').slice(0, 16)))
                        .append('<span class="x" title="刪除對話">×</span>').appendTo($list);
                });
                if (!res.rows.length) $list.html('<div style="padding:12px;color:#999;">還沒有對話記錄</div>');
            });
        }
        function openChat(id) {
            chat = id;
            $list.find('.ai-item').removeClass('on').filter('[data-id="' + id + '"]').addClass('on');
            $r.removeClass('side');
            if (!id) return empty();
            $msgs.html('<div class="ai-empty">正在讀取…</div>');
            $.getJSON('api/ai.php', {act: 'msgs', chat_id: id}, function (res) {
                if (chat !== id) return;
                if (!res || !res.ok) return $msgs.html('<div class="ai-empty">' + esc(res && res.msg ? res.msg : '讀取失敗') + '</div>');
                $msgs.empty();
                $.each(res.rows, function (i, m) { if (m.role === 'user') bubble('user', esc(m.content)); else answer(m.content, m.refs); });
                if (!res.rows.length) empty();
            });
        }
        $list.on('click', '.ai-item', function (e) {
            var id = +$(this).data('id');
            if ($(e.target).hasClass('x')) {
                return PM.confirm('確定刪除這個對話？', function () {
                    PM.post('api/ai.php?act=chat_del', {chat_id: id}, function () { if (chat === id) openChat(0); loadChats(); });
                });
            }
            openChat(id);
        });
        $r.on('click', '.ai-new', function () { openChat(0); $q.focus(); });
        $r.on('click', '.ai-tog', function () { $r.toggleClass('side'); });
        function send() {
            var q = $.trim($q.val());
            if (!q || busy) return;
            if (!ready) return PM.alert('AI識庫尚未設置 API Key，請聯繫管理員在「控制面板 → AI識庫」設置');
            busy = true; $send.prop('disabled', true);
            bubble('user', esc(q));
            $q.val('');
            var $w = bubble('assistant', '<span class="wait">正在查找公司文件並生成回答，請稍候…</span>'), cid = chat;
            $.ajax({url: 'api/ai.php?act=ask', type: 'POST', dataType: 'json', timeout: 170000, data: {chat_id: cid, q: q}}).done(function (res) {
                $w.remove();
                if (res && res.ok) {
                    if (chat !== cid) return loadChats();
                    chat = res.chat_id;
                    answer(res.answer, res.refs);
                    loadChats();
                } else bubble('assistant', esc(res && res.msg ? res.msg : '回答失敗'), 'err');
            }).fail(function (x, st) {
                $w.remove();
                if (x.status === 401) return PM.kick(x.responseJSON && x.responseJSON.msg);
                bubble('assistant', esc(st === 'timeout' ? 'AI 回答超時，請稍後重試或把問題問得具體一些' : (x.responseJSON && x.responseJSON.msg ? x.responseJSON.msg : '網絡連接中斷，請稍後重試')), 'err');
            }).always(function () { busy = false; $send.prop('disabled', false); });
        }
        $send.on('click', send);
        $q.on('keydown', function (e) { if (e.keyCode === 13 && !e.shiftKey && !e.isComposing) { e.preventDefault(); send(); } });

        // ---------- 索引 ----------
        var $st = $r.find('.ai-st');
        function stText(res, extra) {
            var s = res.summary, t = '知識庫：已索引 <b>' + s.ok + '</b> 個公司文件（' + (s.chars >= 10000 ? '約 ' + Math.round(s.chars / 10000) + ' 萬字' : s.chars + ' 字') + '）';
            if (s.bad) t += '，' + s.bad + ' 個無法讀取' + (admin ? '（見「索引管理」）' : '');
            if (res.pdf_wait && !admin) t += '，<span class="ai-warn">' + res.pdf_wait + ' 個 PDF 待管理員打開本頁更新索引</span>';
            if (!res.ready) t += '　<span class="ai-warn">尚未設置 API Key，暫時不能對話</span>';
            $st.html(t + (extra ? '　' + extra : ''));
        }
        function status() {
            $.getJSON('api/ai.php', {act: 'status'}, function (res) {
                if (!res || !res.ok) return $st.text(res && res.msg ? res.msg : '讀取知識庫失敗');
                ready = !!res.ready;
                stText(res);
                if (res.more) return status();
                if (admin && res.pdf.length) pdfQueue(res.pdf, res);
            }).fail(function () { $st.text('讀取知識庫失敗，請刷新重試'); });
        }
        function pdfQueue(list, res) {
            var i = 0;
            function next() {
                if (i >= list.length || !$.contains(document.documentElement, $r[0])) return status();
                var f = list[i++];
                stText(res, '<span style="color:#e67e00;">正在讀取 PDF 文字 ' + i + '/' + list.length + '：' + esc(f.name) + '</span>');
                pdfText(f.file_id).then(function (text) {
                    return $.ajax({url: 'api/ai.php?act=index_pdf', type: 'POST', dataType: 'json', data: {disk_id: f.disk_id, sig: f.sig, text: text.slice(0, 1500000)}});
                }, function (e) {
                    return $.ajax({url: 'api/ai.php?act=index_pdf', type: 'POST', dataType: 'json', data: {disk_id: f.disk_id, sig: f.sig, error: (e && e.message) || String(e)}});
                }).then(next, next);
            }
            next();
        }
        $r.on('click', '.ai-docs', function () { docs(); });
        function docs() {
            var $d = $('<div style="padding:6px;"/>').appendTo('body'), $t = $('<table/>').appendTo($d);
            var st = {0: '待索引', 1: '已索引', 2: '無文字', 3: '不支持', 4: '讀取失敗'};
            $d.dialog({title: 'AI識庫 - 公司文件索引', width: Math.min(860, $(window).width() - 20), height: Math.min(540, $(window).height() - 40), modal: true,
                buttons: [{text: '重建全部索引', iconCls: 'icon-reload', handler: function () {
                    PM.confirm('重新讀取全部公司文件並建立索引？PDF 需要在本頁面中逐個讀取，文件多時需要幾分鐘。', function () {
                        PM.post('api/ai.php?act=reindex', {}, function () { $d.dialog('close'); status(); });
                    });
                }}, {text: '關閉', handler: function () { $d.dialog('close'); }}],
                onClose: function () { $d.dialog('destroy'); }});
            $t.datagrid({fit: false, height: $d.height() - 12, rownumbers: true, singleSelect: true, data: [],
                columns: [[
                    {field: 'name', title: '文件名', width: 300, formatter: function (v) { return esc(v); }},
                    {field: 'status', title: '狀態', width: 80, align: 'center', formatter: function (v) { return '<span style="color:' + (+v === 1 ? '#2e7d32' : (+v === 0 ? '#e67e00' : '#d93025')) + ';">' + st[v] + '</span>'; }},
                    {field: 'chars', title: '字數', width: 80, align: 'right'},
                    {field: 'msg', title: '說明', width: 230, formatter: function (v) { return esc(v); }},
                    {field: 'indexed_at', title: '索引時間', width: 130, align: 'center'}
                ]]});
            $.getJSON('api/ai.php', {act: 'docs'}, function (res) { if (res && res.ok) $t.datagrid('loadData', res.rows); });
        }
        empty();
        loadChats();
        status();
    }
    return {init: init, md: md};
})(jQuery);
