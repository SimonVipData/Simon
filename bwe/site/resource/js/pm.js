/**
 * 澳門工程管理網站 前端公共方法
 */
var PM = {
    cfg: {},
    init: function (cfg) {
        PM.cfg = cfg;
        $.ajaxSetup({headers: {'X-CSRF-Token': cfg.csrf}});
        $(document).ajaxError(function (e, xhr) { if (xhr.status === 423) PM.lockShow(); });
        // EasyUI 自帶簡體語言包：繁體模式下覆蓋常用文字
        if (window.PMLang && PMLang.lang === 'en') {
            if ($.messager) { $.messager.defaults.ok = 'OK'; $.messager.defaults.cancel = 'Cancel'; }
            if ($.fn.pagination) $.extend($.fn.pagination.defaults, {beforePageText: 'Page', afterPageText: 'of {pages}', displayMsg: 'Showing {from} to {to} of {total} records'});
            if ($.fn.datagrid) $.fn.datagrid.defaults.loadMsg = 'Processing, please wait...';
        } else if (window.PMLang && PMLang.lang === 'pt') {
            if ($.messager) { $.messager.defaults.ok = 'OK'; $.messager.defaults.cancel = 'Cancelar'; }
            if ($.fn.pagination) $.extend($.fn.pagination.defaults, {beforePageText: 'Página', afterPageText: 'de {pages}', displayMsg: 'A mostrar {from} a {to} de {total} registos'});
            if ($.fn.datagrid) $.fn.datagrid.defaults.loadMsg = 'A processar, aguarde...';
        } else if (!window.PMLang || PMLang.lang !== 'sc') {
            if ($.messager) { $.messager.defaults.ok = '確定'; $.messager.defaults.cancel = '取消'; }
            if ($.fn.pagination) $.extend($.fn.pagination.defaults, {beforePageText: '第', afterPageText: '共{pages}頁', displayMsg: '顯示{from}到{to}，共{total}條記錄'});
            if ($.fn.datagrid) $.fn.datagrid.defaults.loadMsg = '正在處理，請稍候...';
        }
        // 文件拖到頁面其他位置時，不讓瀏覽器直接打開該文件而離開系統
        // 圖片、PDF 附件鏈接在新窗口用瀏覽器打開（捕獲階段處理，避免被表格等控件攔截冒泡）
        document.addEventListener('click', function (e) {
            var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
            if (!a || a.target) return;
            var h = a.getAttribute('href') || '';
            if (/api\/(file|doc|docfile)\.php/.test(h) && h.indexOf('dl=1') < 0 && /\.(jpe?g|png|gif|pdf)$/i.test($.trim($(a).text()))) a.target = '_blank';
        }, true);
        $(document).on('dragover drop', function (e) {
            var dt = e.originalEvent.dataTransfer;
            if (dt && Array.prototype.indexOf.call(dt.types || [], 'Files') >= 0 && !$(e.target).is('input[type=file]')) e.preventDefault();
        });
    },
    esc: function (s) {
        return s === null || s === undefined ? '' : String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    },
    tip: function (msg) {
        $.messager.show({title: '提示', msg: PM.esc(msg), timeout: 2500, showType: 'slide'});
    },
    alert: function (msg, icon) {
        $.messager.alert('提示', PM.esc(msg), icon || 'warning');
    },
    confirm: function (msg, fn) {
        $.messager.confirm('確認', PM.esc(msg), function (r) { if (r) fn(); });
    },
    /** POST 請求；data 可為對象或 FormData */
    post: function (url, data, done) {
        var opt = {url: url, type: 'POST', data: data, dataType: 'json'};
        if (window.FormData && data instanceof FormData) {
            opt.processData = false;
            opt.contentType = false;
        }
        $.messager.progress({text: '處理中...'});
        $.ajax(opt).always(function () {
            $.messager.progress('close');
        }).done(function (res) {
            if (res && res.ok) {
                if (res.msg) PM.tip(res.msg);
                if (done) done(res);
            } else {
                PM.alert(res && res.msg ? res.msg : '操作失敗');
            }
        }).fail(function (xhr) {
            var res = xhr.responseJSON;
            if (xhr.status === 401) {
                PM.kick(res && res.msg);
            } else if (xhr.status === 423) {
                PM.lockShow();
            } else {
                PM.alert(res && res.msg ? res.msg : '請求失敗（' + xhr.status + '）', 'error');
            }
        });
    },
    /** datagrid：默認對單元格內容做 HTML 轉義 */
    grid: function (sel, opt) {
        $.each(opt.columns[0], function (i, c) {
            if (!c.formatter && !c.checkbox) c.formatter = PM.esc;
        });
        return $(sel).datagrid($.extend({
            fit: true, pagination: true, pageSize: 20, rownumbers: true, singleSelect: true, striped: true, nowrap: false,
            onLoadError: function (xhr) { if (xhr && xhr.status === 401) window.top.location.href = 'index.php'; }
        }, opt));
    },
    selected: function (sel) {
        var row = $(sel).datagrid('getSelected');
        if (!row) PM.alert('請先選擇一條記錄');
        return row;
    },
    reload: function (sel) {
        var $g = $(sel);
        if ($g.length) $g.datagrid('reload');
    },
    /** 刷新所有已打開的文件列表 */
    reloadDocs: function () {
        $('table.pm-doc-grid').each(function () {
            if ($.data(this, 'datagrid')) $(this).datagrid('reload');
        });
        PM.refreshTodo();
    },
    refreshTodo: function () { PM.ping(); },
    /** 秒數顯示為「X 小時 Y 分」 */
    durText: function (sec) {
        sec = Math.max(0, +sec || 0);
        var h = Math.floor(sec / 3600), m = Math.floor(sec % 3600 / 60);
        return (h ? h + ' 小時 ' : '') + m + ' 分';
    },
    /** 心跳：刷新未讀數與積分；普通用戶積分用完時強制退出 */
    ping: function () {
        $.ajax({url: 'api/me.php', data: {act: 'ping'}, dataType: 'json', global: false, error: $.noop}).done(function (res) {
            if (!res || !res.ok) return;
            $('#ft_todo').text(res.doc + res.appr + res.notice + (res.reg || 0) + (res.equip || 0) + (res.safety || 0) + (res.quality || 0) + (res.maint || 0) + (res.purchase || 0));
            $('#ft_mail').text(res.mail);
            $('#ft_chat').text(res.chat);
            PM.counts = res;
            if (res.online_sec !== undefined) $('#pm_online').text(PM.durText(res.online_sec));
            if (res.limited) PM.setCredits(res.credits);
            if (res.locked) PM.lockShow();
        }).fail(function (xhr) {
            if (xhr.status === 401) PM.kick(xhr.responseJSON && xhr.responseJSON.msg);
        });
    },
    setCredits: function (sec) {
        PM.creditEnd = new Date().getTime() + sec * 1000;
        if (!PM.creditTimer) {
            PM.creditTimer = setInterval(function () {
                var left = Math.max(0, Math.round((PM.creditEnd - new Date().getTime()) / 1000));
                $('#ft_credit').text(Math.ceil(left / 60));
                if (left <= 0) { clearInterval(PM.creditTimer); PM.creditTimer = null; PM.ping(); }
            }, 1000);
        }
    },
    /** 鎖定系統界面 */
    lock: function () {
        PM.post('api/me.php?act=lock', {}, PM.lockShow);
    },
    /** 顯示鎖定窗口：輸入登錄密碼解鎖 */
    lockShow: function () {
        if (PM.$lock) return;
        var $d = PM.$lock = $('<div/>').appendTo('body');
        var $f = $('<form onsubmit="return false;" style="width:350px;margin:20px auto;"/>').appendTo($d);
        $('<div class="alert alert-error"/>').text('界面已鎖定，請輸入登錄密碼解鎖！').appendTo($f);
        var $pw = $('<input type="password" maxlength="64" autocomplete="current-password" style="width:180px;margin:0;"/>').appendTo($f);
        $('<label style="display:inline;font-weight:normal;margin:0 6px;"/>').append($('<input type="checkbox" style="margin:0 3px 0 0;"/>').change(function () {
            $pw.attr('type', this.checked ? 'text' : 'password');
        })).append('顯示密碼').appendTo($f);
        $('<button type="submit" class="btn btn-primary">解鎖</button>').appendTo($f);
        $('<div style="margin-top:10px;font-size:12px;color:#888;"/>').text('當前用戶：' + (PM.cfg.username || '') + '　').append($('<a href="logout.php">安全退出</a>')).appendTo($f);
        $f.submit(function () {
            if (!$pw.val()) return PM.alert('請輸入登錄密碼');
            PM.post('api/me.php?act=unlock', {password: $pw.val()}, function () {
                PM.$lock = null;
                $d.dialog('destroy');
            });
            $pw.val('');
        });
        $d.dialog({title: '系統已鎖定', width: 500, height: 200, modal: true, closable: false, collapsible: false, minimizable: false,
            maximizable: false, resizable: false, draggable: false});
        setTimeout(function () { $pw.focus(); }, 100);
    },
    kick: function (msg) {
        if (PM.kicked) return;
        PM.kicked = true;
        window.alert(window.PMLang ? PMLang.conv(msg || '登錄已超時，請重新登錄') : msg);
        window.top.location.href = 'index.php';
    },
    /** 打開模態窗口（加載頁面），關閉即銷毀 */
    dialog: function (title, url, opt) {
        var $d = $('<div/>').appendTo('body');
        $d.dialog($.extend({
            title: title, href: url, width: 800, height: 520, modal: true, resizable: true, maximizable: true, cache: false,
            onClose: function () { $d.dialog('destroy'); }
        }, opt || {}));
        return $d;
    },
    /**
     * 通用表單窗口
     * opt: {title, width, height, fields:[{name,label,type,options,required,value,hint,render,getValue}], data, url, extra, okText, onOk}
     */
    form: function (opt) {
        var data = opt.data || {};
        var $d = $('<div style="padding:15px 20px;"/>').appendTo('body');
        var $form = $('<form class="pm-form" onsubmit="return false;"/>').appendTo($d);
        var $table = $('<table style="width:100%;"/>').appendTo($form);
        var custom = [];
        $.each(opt.fields, function (i, f) {
            var val = data[f.name] !== undefined && data[f.name] !== null ? data[f.name] : (f.value !== undefined ? f.value : '');
            var $tr = $('<tr/>').appendTo($table);
            $('<td class="pm-form-label"/>').html((f.required ? '<span style="color:red">*</span> ' : '') + PM.esc(f.label) + '：').appendTo($tr);
            var $td = $('<td class="pm-form-field"/>').appendTo($tr);
            var $in;
            if (f.type === 'select') {
                $in = $('<select/>').attr('name', f.name);
                $.each(f.options || [], function (j, o) {
                    $('<option/>').val(o.value).text(o.text).appendTo($in);
                });
                $in.val(String(val));
                if ($in.val() === null && $in[0].options.length) $in[0].selectedIndex = 0;
            } else if (f.type === 'textarea') {
                $in = $('<textarea rows="' + (f.rows || 4) + '"/>').attr('name', f.name).val(val);
            } else if (f.type === 'custom') {
                $in = $('<div/>');
                custom.push({f: f, $el: $in});
            } else if (f.type === 'files') {
                $in = $('<div/>');
                $.each(f.files || [], function (j, x) {
                    $('<div class="pm-file-row"/>').append($('<label style="display:inline;font-weight:normal;"/>')
                        .append($('<input type="checkbox" class="pm-file-del" style="margin:0 4px 0 0;"/>').val(x.id)).append('刪除 '))
                        .append($('<a/>').attr('href', 'api/file.php?id=' + x.id).text(x.name)).appendTo($in);
                });
                $('<input type="file" multiple="multiple"/>').attr('name', 'f_' + f.name + '[]').appendTo($in);
            } else if (f.type === 'static') {
                $in = $('<span class="pm-form-static"/>').text(val);
            } else {
                $in = $('<input/>').attr({type: f.type || 'text', name: f.name, autocomplete: 'off'});
                if (f.type !== 'file') $in.val(val);
                if (f.accept) $in.attr('accept', f.accept);
                if (f.readonly) $in.prop('readonly', true);
            }
            if (f.placeholder) $in.attr('placeholder', f.placeholder);
            $in.appendTo($td);
            if (f.hint) $('<div class="pm-form-hint"/>').text(f.hint).appendTo($td);
        });
        $.each(custom, function (i, c) { c.f.render(c.$el, data); });

        function submit() {
            var fd = new FormData($form[0]);
            var err = null;
            $.each(opt.fields, function (i, f) {
                if (f.type === 'custom') {
                    var v = f.getValue();
                    if (f.required && !v) err = err || ('請設置' + f.label);
                    fd.append(f.name, v);
                } else if (f.required && f.type !== 'static' && f.type !== 'files') {
                    var $f = $form.find('[name="' + f.name + '"]');
                    if ($.trim($f.val() || '') === '') err = err || ('請填寫' + f.label);
                }
            });
            if (err) return PM.alert(err);
            $.each(opt.extra || {}, function (k, v) { fd.append(k, v); });
            var del = $form.find('.pm-file-del:checked').map(function () { return this.value; }).get();
            if (del.length) fd.append('del_files', del.join(','));
            if (opt.beforeSubmit && opt.beforeSubmit(fd, $form) === false) return;
            PM.post(opt.url, fd, function (res) {
                $d.dialog('close');
                if (opt.onOk) opt.onOk(res);
            });
        }
        var buttons = [];
        $.each(opt.buttons || [], function (i, b) {
            buttons.push({text: b.text, iconCls: b.iconCls, handler: function () {
                var old = opt.extra;
                opt.extra = $.extend({}, old || {}, b.extra || {});
                submit();
                opt.extra = old;
            }});
        });
        if (!opt.buttons) buttons.push({text: opt.okText || '保存', iconCls: 'icon-ok', handler: submit});
        buttons.push({text: '取消', iconCls: 'icon-cancel', handler: function () { $d.dialog('close'); }});
        $d.dialog({
            title: opt.title, width: opt.width || 560, height: opt.height || 'auto', modal: true, resizable: true, buttons: buttons,
            onClose: function () { $d.dialog('destroy'); }
        });
        var maxH = $(window).height() - 40;
        if (!opt.height && $d.closest('.panel.window').outerHeight() > maxH) {
            $d.dialog('resize', {height: maxH});
            $d.dialog('center');
        }
        return $d;
    },
    optText: function (options, v) {
        for (var i = 0; i < options.length; i++) if (String(options[i].value) === String(v)) return options[i].text;
        return v === null || v === undefined ? '' : v;
    },
    /** 附件鏈接列表（datagrid formatter / 詳情） */
    fileLinks: function (list) {
        return $.map(list || [], function (x) {
            return '<a href="api/file.php?id=' + x.id + '" title="' + PM.fileSize(x.size) + '">' + PM.esc(x.name) + '</a>'
                + (/\.(pdf|dwg|dxf|skp|rvt)$/i.test(x.name || '') ? ' <a href="view.php?name=drawing&f=file:' + x.id + '" target="_blank" title="在「查看圖紙」中打開，可放大縮小、分屏對照" style="color:#1565c0;">[看圖]</a>' : '');
        }).join('<br/>');
    },
    /** 只讀詳情窗口：fields 同 PM.form */
    detail: function (title, fields, row, opt) {
        var html = '<div class="pm-box"><table class="pm-detail">';
        $.each(fields, function (i, f) {
            var v = row[f.name], out;
            if (f.type === 'files') out = PM.fileLinks(f.files) || '無';
            else if (f.html) out = f.html(row);
            else out = PM.esc(f.options ? PM.optText(f.options, v) : v).replace(/\n/g, '<br/>');
            html += '<tr><th>' + PM.esc(f.label) + '</th><td>' + out + '</td></tr>';
        });
        html += '</table></div>';
        var $d = $('<div/>').html(html).appendTo('body');
        $d.dialog($.extend({title: title, width: 680, height: 'auto', modal: true, resizable: true,
            buttons: [{text: '關閉', iconCls: 'icon-cancel', handler: function () { $d.dialog('close'); }}],
            onClose: function () { $d.dialog('destroy'); }}, opt || {}));
        return $d;
    },
    /** 用戶多選（表單 custom 字段）：users=[{id,username,real_name,role_name}]，ordered 為 true 時按勾選先後排序 */
    userPicker: function (users, selected, ordered) {
        var picked = $.map(selected || [], function (x) { return String(x); }), $box, $order;
        function name(u) { return (u.real_name || u.username) + '（' + (u.role_name || '') + '）'; }
        function draw() {
            if (!$order) return;
            $order.text(picked.length ? '先後順序：' + $.map(picked, function (id) {
                for (var i = 0; i < users.length; i++) if (String(users[i].id) === id) return users[i].real_name || users[i].username;
            }).join(' → ') : '');
        }
        return {
            render: function ($el) {
                $box = $('<div class="pm-user-pick"/>').appendTo($el);
                $.each(users, function (i, u) {
                    var $c = $('<input type="checkbox" style="margin:0 4px 0 0;"/>').val(u.id).prop('checked', $.inArray(String(u.id), picked) >= 0);
                    $c.change(function () {
                        var id = String(u.id), k = $.inArray(id, picked);
                        if (this.checked && k < 0) picked.push(id);
                        if (!this.checked && k >= 0) picked.splice(k, 1);
                        draw();
                    });
                    $('<label/>').append($c).append(document.createTextNode(name(u))).appendTo($box);
                });
                if (ordered) { $order = $('<div class="pm-form-hint" style="color:#1F5FA8;"/>').appendTo($el); draw(); }
            },
            getValue: function () { return picked.join(','); }
        };
    },
    /** 審批步驟編輯（表單 custom 字段）：roles=[{id,name}]，steps=[{id,name}]；返回 {render,getValue,set} */
    stepEditor: function (roles, steps) {
        var $ul, $sel;
        steps = steps || [];
        function draw() {
            if (!$ul) return;
            $ul.empty();
            $.each(steps, function (i, s) {
                var $li = $('<li/>').appendTo($ul);
                $('<span class="pm-step-no"/>').text('第 ' + (i + 1) + ' 步（' + (i === 0 ? '提交' : '審批') + '）').appendTo($li);
                $('<span/>').text(s.name).appendTo($li);
                var $ops = $('<span class="pm-step-ops"/>').appendTo($li);
                if (i > 0) $('<a>上移</a>').click(function () { steps.splice(i - 1, 0, steps.splice(i, 1)[0]); draw(); }).appendTo($ops);
                if (i < steps.length - 1) $('<a>下移</a>').click(function () { steps.splice(i + 1, 0, steps.splice(i, 1)[0]); draw(); }).appendTo($ops);
                $('<a style="color:#d93025">移除</a>').click(function () { steps.splice(i, 1); draw(); }).appendTo($ops);
            });
            if (!steps.length) $('<li style="color:#999;border-style:dashed;background:#fff;">尚未添加角色</li>').appendTo($ul);
            $sel.empty();
            $.each(roles, function (i, r) {
                if (!$.grep(steps, function (s) { return s.id === r.id; }).length) $('<option/>').val(r.id).text(r.name).appendTo($sel);
            });
        }
        return {
            render: function ($el) {
                $ul = $('<ul class="pm-steps"/>').appendTo($el);
                $sel = $('<select style="width:200px;height:28px;margin:0 6px 0 0;padding:3px 6px;"/>').appendTo($el);
                $('<a class="btn btn-small btn-primary">添加到末尾</a>').click(function () {
                    var id = parseInt($sel.val(), 10), r = $.grep(roles, function (x) { return x.id === id; })[0];
                    if (r) { steps.push({id: r.id, name: r.name}); draw(); }
                }).appendTo($el);
                $('<div class="pm-form-hint"/>').text('第 1 步為提交角色，之後按列表順序逐級審批；可用上移/下移調整先後。').appendTo($el);
                draw();
            },
            getValue: function () { return $.map(steps, function (s) { return s.id; }).join(','); },
            set: function (list) { steps = list; draw(); }
        };
    },
    /** 勾選框組（表單 custom 字段）：options=[{value,text}]，selected 為值數組；返回 {render,getValue} */
    checkGroup: function (options, selected) {
        var picked = $.map(selected || [], function (x) { return String(x); }), $box;
        return {
            render: function ($el) {
                $box = $('<div class="pm-user-pick"/>').appendTo($el);
                $.each(options, function (i, o) {
                    var $c = $('<input type="checkbox" style="margin:0 4px 0 0;"/>').val(o.value).prop('checked', $.inArray(String(o.value), picked) >= 0);
                    $('<label/>').append($c).append(document.createTextNode(o.text)).appendTo($box);
                });
            },
            getValue: function () { return $box.find('input:checked').map(function () { return this.value; }).get().join(','); }
        };
    },
    docStatus: function (v, row) {
        var color = {0: '#888', 1: '#e68a00', 2: '#2e8b57', 3: '#d93025'}[v] || '#333';
        return '<span style="color:' + color + ';font-weight:bold;">' + PM.esc(row.status_text) + '</span>';
    },
    fileSize: function (v) {
        v = parseInt(v, 10) || 0;
        if (v >= 1048576) return (v / 1048576).toFixed(2) + ' MB';
        if (v >= 1024) return (v / 1024).toFixed(1) + ' KB';
        return v + ' B';
    },
    viewDoc: function (id) {
        PM.dialog('文件詳情', 'page.php?name=doc_view&id=' + encodeURIComponent(id), {width: 900, height: 600});
    },
    viewAppr: function (id) {
        PM.dialog('審批詳情', 'page.php?name=appr_view&id=' + encodeURIComponent(id), {width: 900, height: 600});
    }
};
