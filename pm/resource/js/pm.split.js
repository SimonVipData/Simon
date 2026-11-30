/**
 * 工程輔助 - 分屏工作台（4 / 6 / 8 / 9 / 12 分屏）
 * 分屏類型：page 系統功能頁（view.php 單頁視圖）、wx 天氣來源、url 自定義網址
 */
var PMSplit = (function () {
    var LAYOUTS = [4, 6, 8, 9, 12], MAX = 12;
    var DEF = [{k: 'page', v: 'work_calendar'}, {k: 'page', v: 'note'}, {k: 'page', v: 'worklist'}, {k: 'page', v: 'doc_mine'},
        {k: 'page', v: 'office_chat'}, {k: 'page', v: 'doc_todo'}, {k: 'page', v: 'todo'}, {k: 'wx', v: 'smg_radar'},
        {k: 'page', v: 'office_remind'}, {k: 'page', v: 'office_mail'}, {k: 'page', v: 'doc_all'}, {k: 'page', v: 'forum'}];
    /* 默認頁面無權限時（如管理員沒有「我的文件」），依次用以下頁面替補 */
    var FALLBACK = ['project', 'doc_all', 'todo', 'office_remind', 'office_mail', 'forum', 'customer', 'material', 'sub', 'labor', 'disk_share', 'office_vote'];
    var KINDS = {page: '菜單頁面', wx: '天氣來源', url: '自定義網址'};

    function copy(o) { return JSON.parse(JSON.stringify(o)); }
    function wxp() { return window.PMWeather ? PMWeather.presets : {}; }

    function Wall(U, srcs, data) {
        var w = this, pages = {};
        $.each(srcs, function (i, s) { pages[s[0]] = {t: s[1], g: s[2]}; });
        function builtin() {
            var used = {}, out = [];
            $.each(DEF, function (i, p) { if (p.k === 'page' && pages[p.v]) used[p.v] = 1; });
            $.each(DEF, function (i, p) {
                if (p.k === 'page' && !pages[p.v]) {
                    var alt = null;
                    $.each(FALLBACK.concat($.map(srcs, function (s) { return s[0]; })), function (j, v) {
                        if (!alt && pages[v] && !used[v] && v !== 'weather') alt = v;
                    });
                    p = alt ? {k: 'page', v: alt} : {k: 'wx', v: 'smg_sat'};
                    if (alt) used[alt] = 1;
                }
                out.push($.extend({t: '', u: '', r: 0}, p));
            });
            return {layout: 8, panes: out};
        }
        /** fix：來自默認設置時，把當前用戶沒有權限的菜單換成可用的菜單 */
        function norm(c, fix) {
            var b = builtin();
            c = c && c.panes ? copy(c) : b;
            if (fix && c !== b) {
                var used = {};
                $.each(c.panes, function (i, p) { if (p && p.k === 'page' && pages[p.v]) used[p.v] = 1; });
                $.each(c.panes, function (i, p) {
                    if (!p || p.k !== 'page' || pages[p.v]) return;
                    var alt = null;
                    $.each(FALLBACK.concat($.map(srcs, function (s) { return s[0]; })), function (j, v) {
                        if (!alt && pages[v] && !used[v] && v !== 'weather') alt = v;
                    });
                    if (alt) { used[alt] = 1; c.panes[i] = $.extend({}, p, {v: alt, t: ''}); }
                });
            }
            if ($.inArray(c.layout, LAYOUTS) < 0) c.layout = 8;
            for (var i = 0; i < MAX; i++) c.panes[i] = $.extend({k: 'page', v: '', t: '', u: '', r: 0}, c.panes[i] || b.panes[i]);
            c.panes.length = MAX;
            return c;
        }
        /** 分屏實際參數：標題、iframe 地址、新窗口地址；無權限時 err 為提示 */
        function info(p) {
            var x = {title: p.t, src: '', err: '', r: p.r};
            if (p.k === 'page') {
                if (!pages[p.v]) x.err = '沒有此菜單的權限或已被管理員關閉，請點「設置」更換';
                else x.src = 'view.php?name=' + encodeURIComponent(p.v);
                x.title = x.title || (pages[p.v] ? pages[p.v].t : '（無權限）');
            } else if (p.k === 'wx') {
                var d = wxp()[p.v];
                if (!pages.weather) x.err = '「天氣預測」已被管理員關閉，請點「設置」更換';
                else if (!d) x.err = '天氣來源不存在，請點「設置」更換';
                else x.src = 'view.php?name=weather&solo=' + encodeURIComponent(p.v);
                x.title = x.title || (d ? d.t : '天氣');
            } else {
                x.src = p.u;
                x.title = x.title || p.u;
                if (!p.u) x.err = '請點「設置」填寫網址';
            }
            return x;
        }

        w.$root = $(U + '_wall');
        w.$grid = $(U + '_grid');
        w.def = norm(data.def, true);
        w.cfg = data.mine ? norm(data.mine) : norm(data.def, true);
        w.timers = [];
        w.save = function () {
            $.ajax({url: 'api/split.php', type: 'POST', dataType: 'json', global: false, data: {act: 'save', cfg: JSON.stringify(w.cfg)}});
        };
        function buildPane(idx, $box) {
            var x = info(w.cfg.panes[idx]);
            $box.empty();
            var $hd = $('<div class="wx-hd"/>').appendTo($box);
            $('<span class="wx-no"/>').text(idx + 1).appendTo($hd);
            $('<span class="wx-t"/>').text(x.title).attr('title', x.title).appendTo($hd);
            var $ops = $('<span class="wx-ops"/>').appendTo($hd);
            var $bd = $('<div class="wx-bd" style="background:#fff;"/>');
            $('<a href="javascript:void(0)" class="wx-set">設置</a>').click(function () { w.edit(idx); }).appendTo($ops);
            $('<a href="javascript:void(0)">刷新</a>').click(function () { buildPane(idx, $box); }).appendTo($ops);
            if (x.src) $('<a target="_blank" rel="noopener noreferrer">新窗口</a>').attr('href', x.src).appendTo($ops);
            $('<a href="javascript:void(0)" class="wx-max">放大</a>').click(function () {
                var on = !$box.hasClass('wx-full');
                w.$grid.children('.wx-full').removeClass('wx-full').find('.wx-max').text('放大');
                $box.toggleClass('wx-full', on);
                $(this).text(on ? '還原' : '放大');
            }).appendTo($ops);
            $bd.appendTo($box);
            if (x.err) { $('<div class="wx-msg"/>').text(x.err).appendTo($bd); return; }
            var $f = $('<iframe frameborder="0" allowfullscreen="true"/>').attr('src', x.src).appendTo($bd);
            if (x.r > 0) {
                var t = setInterval(function () {
                    if (!$.contains(document, $f[0])) return clearInterval(t);
                    $f.attr('src', x.src);
                }, x.r * 60000);
                w.timers.push(t);
            }
        }
        w.render = function () {
            $.each(w.timers, function (i, t) { clearInterval(t); });
            w.timers = [];
            w.$grid.empty().attr('class', 'wx-grid wx-l' + w.cfg.layout);
            w.boxes = [];
            for (var i = 0; i < w.cfg.layout; i++) {
                var $b = $('<div class="wx-pane" data-k="iframe"/>').appendTo(w.$grid);
                w.boxes.push($b);
                buildPane(i, $b);
            }
            $(U + '_wall .wx-lay').removeClass('wx-on').filter('[data-n=' + w.cfg.layout + ']').addClass('wx-on');
        };
        w.edit = function (idx) {
            var p = w.cfg.panes[idx], $d, $k, $page, $wx, $url, $title, $r;
            function sync() {
                var k = $k.val();
                $page.closest('tr').toggle(k === 'page');
                $wx.closest('tr').toggle(k === 'wx');
                $url.closest('tr').toggle(k === 'url');
            }
            function sel($el, items, val) {
                var $s = $('<select style="width:100%;"/>').appendTo($el);
                $.each(items, function (i, it) { $('<option/>').val(it[0]).text(it[1]).appendTo($s); });
                if (val) $s.val(val);
                return $s;
            }
            var none = function () { return ''; };
            $d = PM.form({
                title: '分屏 ' + (idx + 1) + ' 設置', width: 600,
                fields: [
                    {name: 'k', label: '類型', type: 'custom', render: function ($el) {
                        $k = sel($el, $.map(KINDS, function (t, k) { return [[k, t]]; }), p.k).change(sync);
                    }, getValue: none},
                    {name: 'v', label: '菜單頁面', type: 'custom', render: function ($el) {
                        $page = sel($el, $.map(srcs, function (s) { return [[s[0], s[2] + ' - ' + s[1]]]; }), p.k === 'page' ? p.v : '');
                    }, getValue: none},
                    {name: 'w', label: '天氣來源', type: 'custom', render: function ($el) {
                        var items = [];
                        $.each(wxp(), function (k, d) { if (k !== 'custom') items.push([k, d.t]); });
                        $wx = sel($el, items, p.k === 'wx' ? p.v : 'smg_radar');
                    }, getValue: none},
                    {name: 'u', label: '網址', type: 'custom', render: function ($el) {
                        $url = $('<input type="text" style="width:100%;" placeholder="https://"/>').val(p.k === 'url' ? p.u : '').appendTo($el);
                        $('<div class="pm-form-hint">部分網站禁止嵌入其他網頁，此時請用「新窗口」打開</div>').appendTo($el);
                    }, getValue: none},
                    {name: 't', label: '標題', type: 'custom', render: function ($el) {
                        $title = $('<input type="text" style="width:100%;" maxlength="50"/>').val(p.t).appendTo($el);
                        $('<div class="pm-form-hint">留空則使用菜單或來源名稱</div>').appendTo($el);
                    }, getValue: none},
                    {name: 'r', label: '自動刷新（分鐘）', type: 'custom', render: function ($el) {
                        $r = $('<input type="number" min="0" max="1440" style="width:120px;" placeholder="不刷新"/>').val(p.r || '').appendTo($el);
                        $('<div class="pm-form-hint">留空或 0 為不自動刷新（刷新會清除分屏裡未保存的輸入）</div>').appendTo($el);
                    }, getValue: none}
                ],
                okText: '確定',
                beforeSubmit: function () {
                    var k = $k.val(), u = $.trim($url.val()), r = parseInt($r.val(), 10);
                    if (k === 'url' && !/^https?:\/\/\S+$/i.test(u)) { PM.alert('請填寫以 http:// 或 https:// 開頭的網址'); return false; }
                    if (k === 'page' && !$page.val()) { PM.alert('請選擇菜單頁面'); return false; }
                    w.cfg.panes[idx] = {k: k, v: k === 'page' ? $page.val() : (k === 'wx' ? $wx.val() : ''), u: k === 'url' ? u : '',
                        t: $.trim($title.val()), r: r > 0 ? Math.min(r, 1440) : 0};
                    w.save();
                    buildPane(idx, w.boxes[idx]);
                    $d.dialog('close');
                    return false;
                }
            });
            sync();
        };
        $(U + '_wall .wx-lay').click(function () { w.cfg.layout = +$(this).attr('data-n'); w.save(); w.render(); });
        $(U + '_reload').click(function () { w.render(); });
        $(U + '_fs').click(function () {
            var el = w.$root[0];
            var fn = el.requestFullscreen || el.webkitRequestFullscreen || el.msRequestFullscreen;
            if (document.fullscreenElement || document.webkitFullscreenElement) {
                (document.exitFullscreen || document.webkitExitFullscreen).call(document);
            } else if (fn) fn.call(el);
        });
        $(U + '_reset').click(function () {
            PM.confirm('確定恢復默認的分屏設置嗎？', function () {
                PM.post('api/split.php', {act: 'reset'}, function () { w.cfg = norm(copy(w.def)); w.render(); });
            });
        });
        $(U + '_setdef').click(function () {
            PM.confirm('確定把當前分屏設置設為所有用戶的默認設置嗎？（用戶沒有權限的菜單會自動替換）', function () {
                PM.post('api/split.php', {act: 'save_default', cfg: JSON.stringify(w.cfg)}, function () { w.def = norm(w.cfg, true); });
            });
        });
        $(U + '_resetdef').click(function () {
            PM.confirm('確定清除管理員設定的默認設置，恢復系統內置默認嗎？', function () {
                PM.post('api/split.php', {act: 'reset_default'}, function () { w.def = norm(null); });
            });
        });
        w.render();
    }

    return {
        init: function (U, srcs) {
            $.getJSON('api/split.php', {act: 'get'}, function (d) {
                if (!d || !d.ok) return PM.alert(d && d.msg ? d.msg : '讀取設置失敗');
                new Wall(U, srcs, d);
            });
        }
    };
})();
