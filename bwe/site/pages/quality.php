<?php
/** 工程實務 - 質量整改：用戶對所屬工程發出整改單，指定人員整改後提交，創建人確認完成或退回 */
?>
<div id="<?php echo $uid; ?>_tb" class="search-div">
    <form onsubmit="return datagridSearch(this,'<?php echo $uid; ?>_dg');">
        <div class="search-content">
            <span><label>範圍：</label><select name="scope" style="width:110px;"><option value="">全部</option><option value="todo_fix">待我整改</option><option value="fix">我需整改</option><option value="todo_confirm">待我確認</option><option value="issued">我創建的</option></select></span>
            <span><label>項目：</label><select name="project_id" class="pm-sr-proj" style="width:180px;"><option value="">全部項目</option></select></span>
            <span><label>狀態：</label><select name="status" style="width:120px;"><option value="">全部</option><option value="open">未完成</option><option value="0">待整改</option><option value="returned">已退回待整改</option><option value="1">待確認</option><option value="2">已完成</option><option value="overdue">已逾期</option></select></span>
            <span><label>關鍵字：</label><input type="text" name="keyword" style="width:150px;" placeholder="編號 / 缺陷 / 參考資料 / 整改人"/></span>
            <span><label>發出日期：</label><input type="date" name="issued_from" style="width:135px;"/> -- <input type="date" name="issued_to" style="width:135px;"/></span>
        </div>
        <div class="search-toolbar">
            <span style="float:left;">
                <a class="easyui-linkbutton" icon="icon-add" plain="true" data-s="add">發出整改單</a>
                <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-s="edit">修改</a>
                <a class="easyui-linkbutton" icon="icon-ok" plain="true" data-s="submit">提交整改</a>
                <a class="easyui-linkbutton" icon="icon-ok" plain="true" data-s="confirm">確認 / 退回</a>
                <a class="easyui-linkbutton" icon="icon-search" plain="true" data-s="view">查看</a>
                <a class="easyui-linkbutton" icon="icon-print" plain="true" data-s="print">打印 A4</a>
                <a class="easyui-linkbutton" icon="icon-print" plain="true" data-s="export">導出 xls</a>
                <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-s="del">刪除</a>
                <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-s="reload">刷新</a>
            </span>
            <span style="float:right;"><button class="btn btn-primary btn-small" type="submit">查詢</button>&nbsp;<button class="btn btn-small clear" type="button">清空</button></span>
        </div>
    </form>
</div>
<table id="<?php echo $uid; ?>_dg" toolbar="#<?php echo $uid; ?>_tb"></table>
<script type="text/javascript">
$(function(){
    var U = '#<?php echo $uid; ?>', dg = U + '_dg', api = 'api/quality.php', O = {projects: [], users: [], members: {}};
    var stColor = {0: '#b26a00', 1: '#1565c0', 2: '#1a7f37'};
    function projText(p) { return (p.code ? p.code + ' ' : '') + p.name; }
    function uName(u) { return (u.real_name || u.username) + (u.role_name ? '（' + u.role_name + '）' : ''); }
    function imgs(v, h) {
        return $.map(v || [], function(x){
            return '<a href="api/file.php?id=' + x.id + '" target="_blank" title="' + PM.esc(x.name) + '"><img src="api/file.php?id=' + x.id + '" style="height:' + h + 'px;max-width:' + (h * 2) + 'px;margin:1px;border:1px solid #ddd;"/></a>';
        }).join('');
    }
    function stFmt(v, r) {
        return '<span style="color:' + (r.status === 0 && r.return_n ? '#d93025' : stColor[v]) + ';font-weight:bold;">' + PM.esc(r.status_text) + '</span>';
    }
    function dlFmt(v, r) {
        if (!v) return '';
        if (r.overdue) return '<span style="color:#fff;background:#d93025;padding:1px 4px;" title="已逾期">' + PM.esc(v) + '</span>';
        return PM.esc(v);
    }
    PM.grid(dg, {
        url: api + '?act=list', rownumbers: true, nowrap: false,
        rowStyler: function(i, r){ if (r.overdue) return 'background:#fdecea;'; },
        columns: [[
            {field: 'sn', title: '整改編號', width: 110},
            {field: 'status', title: '狀態', width: 90, align: 'center', formatter: stFmt},
            {field: 'project_name', title: '關聯工程', width: 130, formatter: function(v, r){ return PM.esc(projText({code: r.project_code, name: v})); }},
            {field: 'title', title: '質量缺陷描述', width: 190, formatter: function(v, r){ return PM.esc(v).replace(/\n/g, '<br/>') + (r.location ? '<br/><span style="color:#888">位置：' + PM.esc(r.location) + '</span>' : ''); }},
            {field: 'files_defect', title: '缺陷圖片', width: 110, formatter: function(v){ return imgs(v, 34); }},
            {field: 'ref_note', title: '整改的參考資料', width: 160, formatter: function(v, r){ return PM.esc(v || '').replace(/\n/g, '<br/>') + (r.files_ref.length ? (v ? '<br/>' : '') + PM.fileLinks(r.files_ref) : ''); }},
            {field: 'deadline', title: '整改期限', width: 90, align: 'center', formatter: dlFmt},
            {field: 'assignee_name', title: '指定整改人員', width: 90, align: 'center'},
            {field: 'files_after', title: '整改後圖片', width: 110, formatter: function(v){ return imgs(v, 34); }},
            {field: 'done_date', title: '完成日期', width: 90, align: 'center', formatter: function(v, r){ return v ? PM.esc(v) + (r.late ? '<br/><span style="color:#d93025">逾期完成</span>' : '') : ''; }},
            {field: 'confirm_at', title: '創建人確認', width: 110, align: 'center', formatter: function(v, r){
                return r.status === 2 ? '已確認<br/><span style="color:#888">' + PM.esc((v || '').substr(0, 10)) + '</span>' : (r.status === 0 && r.return_n ? '<span style="color:#d93025">退回：' + PM.esc(r.confirm_note) + '</span>' : '');
            }},
            {field: 'issuer_name', title: '創建人', width: 80, align: 'center'},
            {field: 'issued_at', title: '創建時間', width: 130, align: 'center'}
        ]],
        onDblClickRow: function(i, r){ view(r); }
    });
    function loadOpts() {
        $.getJSON(api, {act: 'opts'}, function(o){
            if (!o || !o.ok) return PM.alert(o && o.msg ? o.msg : '讀取失敗');
            O = o;
            var $p = $(U + '_tb .pm-sr-proj'), keep = $p.val();
            $p.find('option:gt(0)').remove();
            $.each(o.projects, function(i, p){ $('<option/>').val(p.id).text(projText(p)).appendTo($p); });
            $p.val(keep);
        });
    }
    loadOpts();
    PM.post(api + '?act=seen', {}, function(){ PM.ping(); });
    function asgPicker(row) {
        var $s;
        function fill(pid) {
            var keep = $s.val() || (row.assignee_id ? String(row.assignee_id) : ''), mem = O.members[pid] || [], $a = $('<optgroup label="項目成員"/>'), $b = $('<optgroup label="其他用戶"/>');
            $s.empty().append('<option value="">請選擇整改人員</option>');
            $.each(O.users, function(i, u){ $('<option/>').val(u.id).text(uName(u)).appendTo($.inArray(parseInt(u.id, 10), mem) >= 0 ? $a : $b); });
            if ($a.children().length) $s.append($a);
            $s.append($b).val(keep);
        }
        return {
            render: function($el){
                $s = $('<select style="width:100%;"/>').appendTo($el);
                var $p = $el.closest('form').find('select[name=project_id]');
                fill($p.length ? $p.val() : row.project_id);
                $p.change(function(){ fill(this.value); });
            },
            getValue: function(){ return $s.val() || ''; }
        };
    }
    function edit(row) {
        if (!row && !O.projects.length) return PM.alert('您還沒有所屬的工程');
        row = row || {project_id: O.projects.length === 1 ? O.projects[0].id : ''};
        var ap = asgPicker(row), fields = [];
        if (row.id) fields.push({name: 'p', label: '關聯工程', type: 'static'});
        else fields.push({name: 'project_id', label: '關聯工程', type: 'select', required: true, options: [{value: '', text: '請選擇工程'}].concat($.map(O.projects, function(p){ return {value: p.id, text: projText(p)}; }))});
        fields.push(
            {name: 'title', label: '質量缺陷描述', type: 'textarea', rows: 3, required: true},
            {name: 'location', label: '位置', placeholder: '例如：B座 5/F 梁 B5-3'},
            {name: 'defect', label: '缺陷圖片', type: 'files', files: row.files_defect, hint: 'JPG / PNG / GIF，可多張'},
            {name: 'ref_note', label: '整改的參考資料', type: 'textarea', rows: 3, placeholder: '例如：圖紙編號、規範條文、施工方案要求'},
            {name: 'ref', label: '參考資料附件', type: 'files', files: row.files_ref, hint: '圖紙、規範、PDF、Word 等，可多個'},
            {name: 'deadline', label: '整改期限', type: 'date', required: true},
            {name: 'assignee_id', label: '指定整改人員', type: 'custom', required: true, render: ap.render, getValue: ap.getValue}
        );
        PM.form({title: row.id ? '修改整改單 ' + row.sn : '發出質量整改單', width: 640, url: api + '?act=save', extra: {id: row.id || 0},
            data: $.extend({}, row, {p: row.id ? projText({code: row.project_code, name: row.project_name}) : ''}), fields: fields,
            okText: row.id ? '保存' : '發出整改單', onOk: function(){ PM.reload(dg); PM.ping(); }});
    }
    function view(row) {
        $.getJSON(api, {act: 'get', id: row.id}, function(res){
            if (!res || !res.ok) return PM.alert(res && res.msg ? res.msg : '讀取失敗');
            var r = res.row;
            PM.detail('質量整改單 ' + r.sn, [
                {name: 'sn', label: '整改編號'}, {name: 'status_text', label: '狀態', html: function(x){ return stFmt(x.status, x) + (x.overdue ? ' <span style="color:#d93025">（已逾期）</span>' : ''); }},
                {name: 'project_name', label: '關聯工程', html: function(x){ return PM.esc(projText({code: x.project_code, name: x.project_name})); }},
                {name: 'issuer_name', label: '創建人', html: function(x){ return PM.esc(x.issuer_name + '　' + x.issued_at); }},
                {name: 'title', label: '質量缺陷描述'}, {name: 'location', label: '位置'},
                {name: 'files_defect', label: '缺陷圖片', html: function(x){ return imgs(x.files_defect, 120) || '無'; }},
                {name: 'ref_note', label: '整改的參考資料', html: function(x){ return PM.esc(x.ref_note || '').replace(/\n/g, '<br/>') + (x.files_ref.length ? '<div>' + PM.fileLinks(x.files_ref) + '</div>' : ''); }},
                {name: 'deadline', label: '整改期限', html: function(x){ return dlFmt(x.deadline, x); }},
                {name: 'assignee_name', label: '指定整改人員'}, {name: 'fix_note', label: '整改說明'},
                {name: 'files_after', label: '整改後圖片', html: function(x){ return imgs(x.files_after, 120) || '無'; }},
                {name: 'done_date', label: '完成日期'},
                {name: 'confirm_at', label: '創建人確認', html: function(x){
                    if (x.status === 2) return PM.esc(x.issuer_name + '　' + x.confirm_at + (x.confirm_note ? '　意見：' + x.confirm_note : ''));
                    return x.status === 0 && x.return_n ? '<span style="color:#d93025">已退回 ' + x.return_n + ' 次，最近原因：' + PM.esc(x.confirm_note) + '</span>' : '';
                }},
                {name: 'logs', label: '處理記錄', html: function(){
                    return $.map(res.logs, function(l){ return PM.esc(l.created_at + '　' + l.user_name + '　' + l.action_text + (l.note ? '：' + l.note : '')); }).join('<br/>');
                }}
            ], r, {width: 760});
            PM.ping();
        });
    }
    function submit(row) {
        PM.form({title: '提交整改 ' + row.sn, width: 600, url: api + '?act=submit', extra: {id: row.id},
            data: {info: row.title, done_date: row.done_date || new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().substr(0, 10), fix_note: row.fix_note || ''},
            fields: [
                {name: 'info', label: '質量缺陷', type: 'static', hint: row.return_n ? '退回原因：' + row.confirm_note : ''},
                {name: 'fix_note', label: '整改說明', type: 'textarea', rows: 3},
                {name: 'after', label: '整改後圖片', type: 'files', files: row.files_after, hint: '必須上傳至少一張，JPG / PNG / GIF'},
                {name: 'done_date', label: '完成日期', type: 'date', required: true}
            ], okText: '提交', onOk: function(){ PM.reload(dg); PM.ping(); }});
    }
    function selected() {
        var r = $(dg).datagrid('getSelected');
        if (!r) PM.alert('請先選擇一張整改單');
        return r;
    }
    $(U + '_tb').on('click', 'a[data-s]', function(){
        var a = $(this).data('s');
        if (a === 'reload') { loadOpts(); return PM.reload(dg); }
        if (a === 'add') return edit(null);
        if (a === 'export') return window.open(api + '?act=export&' + $(U + '_tb form').serialize());
        var r = selected();
        if (!r) return;
        if (a === 'view') return view(r);
        if (a === 'print') return window.open(api + '?act=print&id=' + r.id);
        if (a === 'edit') return r.can_edit ? edit(r) : PM.alert('只有創建人可以修改「待整改」的整改單');
        if (a === 'submit') return r.can_submit ? submit(r) : PM.alert('只有指定整改人員可以提交「待整改」的整改單');
        if (a === 'confirm') {
            if (!r.can_confirm) return PM.alert('只有創建人可以確認「待確認」的整改單');
            return PM.form({title: '確認整改 ' + r.sn, width: 600, url: api + '?act=confirm', extra: {id: r.id},
                data: {info: r.title, done: (r.done_date || '') + (r.fix_note ? '　' + r.fix_note : '')},
                fields: [{name: 'info', label: '質量缺陷', type: 'static'}, {name: 'done', label: '完成日期 / 說明', type: 'static'},
                    {name: 'imgs', label: '整改後圖片', type: 'custom', render: function($el){ $el.html(imgs(r.files_after, 80) || '無'); }, getValue: function(){ return ''; }},
                    {name: 'note', label: '意見', type: 'textarea', rows: 3, hint: '退回時必須填寫原因'}],
                buttons: [{text: '確認完成', iconCls: 'icon-ok', extra: {agree: 1}}, {text: '退回重新整改', iconCls: 'icon-no', extra: {agree: 0}}],
                onOk: function(){ PM.reload(dg); PM.ping(); }});
        }
        if (a === 'del') {
            if (!r.can_delete) return PM.alert('只有管理員，或創建人在整改人員提交前可以刪除');
            return PM.confirm('確定刪除整改單 ' + r.sn + ' 嗎？圖片和處理記錄會一併刪除。', function(){ PM.post(api + '?act=delete', {ids: r.id}, function(){ PM.reload(dg); PM.ping(); }); });
        }
    });
});
</script>
