<?php
/** 施工計劃：關聯工程的甘特圖（左側任務表格 + 右側圖示），工期自動避開不能施工日 */
?>
<div class="easyui-layout" fit="true" border="false">
<div region="west" split="true" title="施工計劃" style="width:340px;">
    <div id="<?php echo $uid; ?>_ltb" class="search-div">
        <div class="search-content" style="padding:4px 6px;">
            <select id="<?php echo $uid; ?>_proj" style="width:150px;margin:0;"><option value="">全部工程</option></select>
            <input type="text" id="<?php echo $uid; ?>_kw" placeholder="計劃名稱 / 負責人" style="width:110px;margin:0;"/>
            <button class="btn btn-small" type="button" id="<?php echo $uid; ?>_q">查詢</button>
        </div>
        <div class="search-toolbar"><span style="float:left;">
            <a class="easyui-linkbutton" icon="icon-add" plain="true" data-pl="add">新建計劃</a>
            <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-pl="edit">項目信息</a>
            <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-pl="del">刪除</a>
            <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-pl="reload">刷新</a>
        </span></div>
    </div>
    <table id="<?php echo $uid; ?>_dg" toolbar="#<?php echo $uid; ?>_ltb"></table>
</div>
<div region="center" border="false">
<div class="easyui-layout" fit="true" border="false">
    <div region="north" border="false" style="height:56px;overflow:hidden;">
        <div class="search-div"><div class="search-toolbar" style="padding:0 4px;white-space:nowrap;overflow:hidden;"><span style="float:left;">
            <a class="easyui-linkbutton" icon="icon-add" plain="true" data-g="add">新增任務</a>
            <a class="easyui-linkbutton" icon="icon-add" plain="true" data-g="child">新增子任務</a>
            <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-g="del">刪除任務</a>
            <a class="easyui-linkbutton" icon="icon-back" plain="true" data-g="outdent" title="升級（減少縮進）">升級</a>
            <a class="easyui-linkbutton" icon="icon-redo" plain="true" data-g="indent" title="降級（成為上一任務的子任務）">降級</a>
            <a class="easyui-linkbutton" icon="icon-undo" plain="true" data-g="up">上移</a>
            <a class="easyui-linkbutton" icon="icon-redo" plain="true" data-g="down">下移</a>
            <a class="easyui-linkbutton" icon="icon-add" plain="true" data-g="addcol">添加新列</a>
            <a class="easyui-linkbutton" icon="icon-save" plain="true" data-g="save" id="<?php echo $uid; ?>_save">保存</a>
            <span style="color:#ccc;margin:0 4px;">|</span>
            <a class="easyui-linkbutton" plain="true" data-z="day">日</a><a class="easyui-linkbutton" plain="true" data-z="week">週</a><a class="easyui-linkbutton" plain="true" data-z="month">月</a>
            <a class="easyui-linkbutton" icon="icon-search" plain="true" data-g="today">今天</a>
            <a class="easyui-linkbutton" icon="icon-save" plain="true" data-g="xls">導出xls</a>
            <a class="easyui-linkbutton" icon="icon-print" plain="true" data-g="print">打印</a>
        </span><span style="float:right;line-height:28px;padding-right:6px;color:#c00;" id="<?php echo $uid; ?>_dirty"></span></div></div>
        <div id="<?php echo $uid; ?>_info" style="padding:2px 8px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:#555;line-height:22px;">請在左側選擇或新建施工計劃</div>
    </div>
    <div region="center" border="false" style="overflow:hidden;">
        <div id="<?php echo $uid; ?>_g" style="position:relative;width:100%;height:100%;"></div>
    </div>
</div>
</div>
</div>
<script type="text/javascript">
$(function(){
    var U = '#<?php echo $uid; ?>', api = 'api/plan.php', $dg = $(U + '_dg'), projects = [], cur = null, loading = false;
    var NW = [['mo_legal', '澳門法定假期（強制性假日）'], ['mo_public', '澳門公眾假期（其他公眾假期）'], ['cn', '中國大陸假期'], ['sun', '每周日'], ['sat', '每周六']];
    var g = new PMGantt($(U + '_g')[0], {onDirty: function (v) { $(U + '_dirty').text(v ? '有未保存的修改' : ''); }});
    function q() { return {project_id: $(U + '_proj').val(), kw: $.trim($(U + '_kw').val())}; }
    PM.grid(U + '_dg', {url: api + '?act=list', queryParams: q(), pagination: false, rownumbers: false, fitColumns: true,
        columns: [[
            {field: 'name', title: '計劃 / 工程', width: 190, formatter: function (v, r) { return '<b>' + PM.esc(v) + '</b><br/><span style="color:#888;">' + PM.esc(r.project) + '</span>'; }},
            {field: 't_start', title: '工期', width: 110, formatter: function (v, r) { return r.n_tasks > 0 ? PM.esc(r.t_start) + '<br/>' + PM.esc(r.t_end) : '<span style="color:#aaa;">未排任務</span>'; }}
        ]],
        onSelect: function (i, r) { if (!loading && (!cur || cur.id !== +r.id)) open(+r.id); },
        onLoadSuccess: function () { if (cur) selectRow(cur.id); }
    });
    function selectRow(id) {
        var rows = $dg.datagrid('getRows');
        loading = true;
        for (var i = 0; i < rows.length; i++) if (+rows[i].id === id) { $dg.datagrid('selectRow', i); break; }
        loading = false;
    }
    $.getJSON(api, {act: 'opts'}, function (res) {
        if (!res.ok) return;
        projects = res.projects;
        $.each(projects, function (i, p) { $('<option/>').val(p.id).text((p.code ? p.code + ' ' : '') + p.name).appendTo(U + '_proj'); });
    });
    $(U + '_q').click(function () { $dg.datagrid('load', q()); });
    $(U + '_proj').change(function () { $dg.datagrid('load', q()); });
    $(U + '_kw').keydown(function (e) { if (e.keyCode === 13) $dg.datagrid('load', q()); });

    function nwText(nw) {
        var a = [];
        $.each(NW, function (i, x) { if (nw[x[0]]) a.push(x[1].replace(/（.*）/, '')); });
        if (nw.extra && nw.extra.length) a.push('自定義 ' + nw.extra.length + ' 天');
        return a.length ? a.join('、') : '無';
    }
    function showInfo() {
        var p = cur, h = '<b>' + PM.esc(p.name) + '</b>　工程：' + PM.esc(p.project) + '　計劃開工：' + PM.esc(p.start_date)
            + (p.manager ? '　負責人：' + PM.esc(p.manager) : '') + '　不能施工日：' + PM.esc(nwText(p.nowork))
            + '<span class="pg-lg" style="background:#fbd5d5;"></span>假期<span class="pg-lg" style="background:#e3e3e3;"></span>周末'
            + (p.can_edit ? '' : '　<span style="color:#c00;">（只讀：只有創建人或管理員可以修改）</span>');
        $(U + '_info').html(h).attr('title', p.remark || '');
    }
    function open(id, keepView) {
        if (g.dirty && cur && cur.id !== id) {
            $.messager.confirm('確認', '當前計劃有未保存的修改，放棄修改並打開其他計劃？', function (r) { if (r) { g.setDirty(false); open(id); } else selectRow(cur.id); });
            return;
        }
        $.getJSON(api, {act: 'get', id: id}, function (res) {
            if (!res.ok) return PM.alert(res.msg);
            var first = !cur || cur.id !== id;
            cur = res.plan;
            if (first) g.sel = -1;
            g.load(res.plan, res.tasks);
            showInfo();
            selectRow(id);
            if (first && !keepView) g.scrollToday();
        });
    }
    function need() { if (!cur) { PM.alert('請先在左側選擇施工計劃'); return false; } return true; }
    function needEdit() { if (!need()) return false; if (!cur.can_edit) { PM.alert('只有創建人或管理員可以修改該計劃'); return false; } return true; }

    function planForm(p) {
        var nw = p ? p.nowork : {mo_legal: 1, mo_public: 1, cn: 0, sun: 1, sat: 0, extra: []}, $box;
        PM.form({title: p ? '項目信息' : '新建施工計劃', width: 600, url: api + '?act=plan_save', extra: {id: p ? p.id : 0}, data: p || {start_date: PMGantt.n2d(Math.round(Date.UTC(new Date().getFullYear(), new Date().getMonth(), new Date().getDate()) / 864e5))},
            fields: [
                {name: 'project_id', label: '關聯工程', type: 'select', required: true, options: [{value: '', text: '請選擇'}].concat($.map(projects, function (x) { return {value: x.id, text: (x.code ? x.code + ' ' : '') + x.name}; })), value: $(U + '_proj').val()},
                {name: 'name', label: '計劃名稱', required: true, placeholder: '如：主體結構施工計劃'},
                {name: 'start_date', label: '計劃開工日期', type: 'date', required: true},
                {name: 'manager', label: '負責人'},
                {name: 'remark', label: '項目說明', type: 'textarea', rows: 3},
                {name: 'nowork', label: '不能施工日', type: 'custom', render: function ($el) {
                    $box = $el;
                    $.each(NW, function (i, x) {
                        $('<label style="display:inline-block;margin:0 14px 4px 0;font-weight:normal;"/>').append($('<input type="checkbox" style="margin:0 4px 0 0;"/>').attr('data-k', x[0]).prop('checked', !!nw[x[0]])).append(document.createTextNode(x[1])).appendTo($el);
                    });
                    $('<div style="margin-top:4px;color:#666;">其他不能施工日（每行一個日期 YYYY-MM-DD，也可用 YYYY-MM-DD~YYYY-MM-DD 表示一段日期）：</div>').appendTo($el);
                    $('<textarea rows="3" style="width:95%;" class="pg-extra"/>').val((nw.extra || []).join('\n')).appendTo($el);
                    $('<div class="pm-form-hint">設定工期時自動跳過所選日子；澳門假期、中國大陸假期與「工程日曆」使用同一份假期數據</div>').appendTo($el);
                }, getValue: function () {
                    var o = {extra: []}, bad = [];
                    $box.find('input[data-k]').each(function () { o[$(this).attr('data-k')] = this.checked ? 1 : 0; });
                    $.each($box.find('.pg-extra').val().split(/[\n,，;；]+/), function (i, s) {
                        s = $.trim(s);
                        if (!s) return;
                        var m = s.split(/\s*[~～至]\s*/), a = PMGantt.d2n(m[0]), b = m.length > 1 ? PMGantt.d2n(m[1]) : a;
                        if (a === null || b === null || b < a || b - a > 366) { bad.push(s); return; }
                        for (var n = a; n <= b; n++) o.extra.push(PMGantt.n2d(n));
                    });
                    if (bad.length) { PM.alert('日期格式不正確：' + bad.join('、')); return ''; }
                    return JSON.stringify(o);
                }}
            ],
            beforeSubmit: function (fd) { if (!fd.get('nowork')) return false; },
            onOk: function (res) { $dg.datagrid('reload'); g.setDirty(false); open(res.id, !!p); }
        });
    }
    $('[data-pl]').filter(function () { return $(this).closest(U + '_ltb').length; }).click(function () {
        var a = $(this).attr('data-pl');
        if (a === 'add') planForm(null);
        else if (a === 'reload') $dg.datagrid('reload');
        else if (a === 'edit') {
            if (!needEdit()) return;
            if (g.dirty) return PM.alert('請先保存任務的修改');
            planForm(cur);
        } else if (a === 'del') {
            if (!needEdit()) return;
            PM.confirm('刪除施工計劃「' + cur.name + '」及其全部任務？', function () {
                PM.post(api + '?act=plan_delete', {id: cur.id}, function () { cur = null; g.setDirty(false); $(U + '_g').empty(); $(U + '_info').text('請在左側選擇或新建施工計劃'); $dg.datagrid('reload'); });
            });
        }
    });
    function save() {
        if (!needEdit()) return;
        if (g.cycle) return PM.alert('前置任務存在循環，請先修正');
        PM.post(api + '?act=tasks_save', {id: cur.id, ver: g.ver, tasks: JSON.stringify(g.toJSON()), cols: JSON.stringify(g.cols)}, function () {
            g.setDirty(false);
            open(cur.id, true);
            $dg.datagrid('reload');
        });
    }
    var $root = $(U + '_g').closest('.easyui-layout');
    $root.find('[data-g]').click(function () {
        var a = $(this).attr('data-g');
        if (a === 'xls') { if (need()) window.location.href = api + '?act=export&id=' + cur.id; return; }
        if (a === 'print') { if (need()) window.open(api + '?act=print&id=' + cur.id); return; }
        if (a === 'today') { if (need()) g.scrollToday(); return; }
        if (!needEdit()) return;
        if (a === 'add') g.addTask(false);
        else if (a === 'child') { if (g.sel < 0) return PM.alert('請先選擇上級任務'); g.addTask(true); }
        else if (a === 'del') {
            if (g.sel < 0) return PM.alert('請先選擇任務');
            var t = g.tasks[g.sel], n = g.blockEnd(g.sel) - g.sel;
            PM.confirm('刪除任務「' + t.name + '」' + (n > 1 ? '及其 ' + (n - 1) + ' 個子任務' : '') + '？', function () { g.delTask(); });
        }
        else if (a === 'indent') g.indent(1);
        else if (a === 'outdent') g.indent(-1);
        else if (a === 'up') g.move(-1);
        else if (a === 'down') g.move(1);
        else if (a === 'addcol') g.addCol();
        else if (a === 'save') save();
    });
    $root.find('[data-z]').click(function () { if (need()) { g.setZoom($(this).attr('data-z')); } });
    $(U + '_g').on('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && e.keyCode === 83) { e.preventDefault(); $(':focus').blur(); setTimeout(save, 10); } });
});
</script>
