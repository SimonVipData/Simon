<?php
/** 工程實務 - 維保合約：起止日期、合約附件，到期前（控制面板設置天數）紅色提醒 */
?>
<div id="<?php echo $uid; ?>_tb" class="search-div">
    <form onsubmit="return datagridSearch(this,'<?php echo $uid; ?>_dg');">
        <div class="search-content">
            <span><label>項目：</label><select name="project_id" class="pm-mt-proj" style="width:180px;"><option value="">全部</option><option value="0">未關聯工程</option></select></span>
            <span><label>狀態：</label><select name="status" style="width:130px;"><option value="">全部</option><option value="remind">即將到期（提醒中）</option><option value="active">有效期內</option><option value="future">未開始</option><option value="expired">已過期</option></select></span>
            <span><label>關鍵字：</label><input type="text" name="keyword" style="width:160px;" placeholder="合約名稱 / 編號 / 對方單位"/></span>
        </div>
        <div class="search-toolbar">
            <span style="float:left;">
                <a class="easyui-linkbutton" icon="icon-add" plain="true" data-m="add">新建維保合約</a>
                <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-m="edit">修改</a>
                <a class="easyui-linkbutton" icon="icon-search" plain="true" data-m="view">查看</a>
                <a class="easyui-linkbutton" icon="icon-print" plain="true" data-m="export">導出 xls</a>
                <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-m="del">刪除</a>
                <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-m="reload">刷新</a>
                <span class="pm-mt-note" style="color:#888;margin-left:8px;"></span>
            </span>
            <span style="float:right;"><button class="btn btn-primary btn-small" type="submit">查詢</button>&nbsp;<button class="btn btn-small clear" type="button">清空</button></span>
        </div>
    </form>
</div>
<table id="<?php echo $uid; ?>_dg" toolbar="#<?php echo $uid; ?>_tb"></table>
<script type="text/javascript">
$(function(){
    var U = '#<?php echo $uid; ?>', dg = U + '_dg', api = 'api/maint.php', O = {projects: [], days: 30};
    function projText(p) { return p.name ? (p.code ? p.code + ' ' : '') + p.name : ''; }
    function red(v, r) { return r.expired || r.remind ? '<span style="color:#d93025;font-weight:bold;">' + PM.esc(v) + '</span>' : PM.esc(v); }
    PM.grid(dg, {
        url: api + '?act=list', rownumbers: true, nowrap: false,
        rowStyler: function(i, r){ if (r.expired || r.remind) return 'color:#d93025;font-weight:bold;'; },
        columns: [[
            {field: 'contract_no', title: '合約編號', width: 120},
            {field: 'title', title: '合約名稱', width: 200},
            {field: 'project_name', title: '關聯工程', width: 150, formatter: function(v, r){ return PM.esc(projText({code: r.project_code, name: v})); }},
            {field: 'party', title: '對方單位', width: 150},
            {field: 'start_date', title: '起始日期', width: 100, align: 'center'},
            {field: 'end_date', title: '結束日期', width: 100, align: 'center', formatter: red},
            {field: 'state_text', title: '狀態', width: 120, align: 'center', formatter: red},
            {field: 'files_att', title: '合約附件', width: 180, formatter: function(v){ return PM.fileLinks(v || []); }},
            {field: 'remark', title: '備註', width: 160, formatter: function(v){ return PM.esc(v || '').replace(/\n/g, '<br/>'); }},
            {field: 'creator_name', title: '創建人', width: 80, align: 'center'},
            {field: 'created_at', title: '創建時間', width: 130, align: 'center'}
        ]],
        onLoadSuccess: function(d){ if (d && d.days !== undefined) $(U + '_tb .pm-mt-note').text('結束日期前 ' + d.days + ' 天內及已過期的合約以紅色顯示'); },
        onDblClickRow: function(i, r){ view(r); }
    });
    function loadOpts() {
        $.getJSON(api, {act: 'opts'}, function(o){
            if (!o || !o.ok) return PM.alert(o && o.msg ? o.msg : '讀取失敗');
            O = o;
            var $p = $(U + '_tb .pm-mt-proj'), keep = $p.val();
            $p.find('option:gt(1)').remove();
            $.each(o.projects, function(i, p){ $('<option/>').val(p.id).text(projText(p)).appendTo($p); });
            $p.val(keep);
        });
    }
    loadOpts();
    function edit(row) {
        row = row || {project_id: O.projects.length === 1 ? O.projects[0].id : ''};
        var opts = [{value: '', text: '不關聯工程'}].concat($.map(O.projects, function(p){ return {value: p.id, text: projText(p)}; }));
        if (row.project_id && !$.grep(O.projects, function(p){ return +p.id === +row.project_id; }).length) opts.push({value: row.project_id, text: projText({code: row.project_code, name: row.project_name})});
        PM.form({title: row.id ? '修改維保合約' : '新建維保合約', width: 620, url: api + '?act=save', extra: {id: row.id || 0},
            data: $.extend({}, row, {project_id: row.project_id ? String(row.project_id) : ''}),
            fields: [
                {name: 'title', label: '合約名稱', required: true, placeholder: '例如：消防系統維修保養合約'},
                {name: 'contract_no', label: '合約編號'},
                {name: 'project_id', label: '關聯工程', type: 'select', options: opts, hint: '關聯工程後，該工程的成員都可以查看；不關聯則只有自己和管理員可見'},
                {name: 'party', label: '對方單位', placeholder: '維保公司 / 業主'},
                {name: 'start_date', label: '起始日期', type: 'date', required: true},
                {name: 'end_date', label: '結束日期', type: 'date', required: true, hint: '結束日期前 ' + O.days + ' 天起以紅色字體提醒（天數由管理員在控制面板設置）'},
                {name: 'att', label: '合約附件', type: 'files', files: row.files_att, hint: 'PDF、Word、圖片、掃描件等，可多個'},
                {name: 'remark', label: '備註', type: 'textarea', rows: 3}
            ], onOk: function(){ PM.reload(dg); PM.ping(); }});
    }
    function view(r) {
        PM.detail('維保合約', [
            {name: 'title', label: '合約名稱'}, {name: 'contract_no', label: '合約編號'},
            {name: 'project_name', label: '關聯工程', html: function(x){ return PM.esc(projText({code: x.project_code, name: x.project_name})) || '未關聯'; }},
            {name: 'party', label: '對方單位'}, {name: 'start_date', label: '起始日期'},
            {name: 'end_date', label: '結束日期', html: function(x){ return red(x.end_date, x); }},
            {name: 'state_text', label: '狀態', html: function(x){ return red(x.state_text, x); }},
            {name: 'files_att', label: '合約附件', html: function(x){ return PM.fileLinks(x.files_att) || '無'; }},
            {name: 'remark', label: '備註'},
            {name: 'creator_name', label: '創建人', html: function(x){ return PM.esc(x.creator_name + '　' + x.created_at); }}
        ], r, {width: 640});
    }
    $(U + '_tb').on('click', 'a[data-m]', function(){
        var a = $(this).data('m');
        if (a === 'reload') { loadOpts(); return PM.reload(dg); }
        if (a === 'add') return edit(null);
        if (a === 'export') return window.open(api + '?act=export&' + $(U + '_tb form').serialize());
        var r = $(dg).datagrid('getSelected');
        if (!r) return PM.alert('請先選擇一份維保合約');
        if (a === 'view') return view(r);
        if (a === 'edit') return r.can_edit ? edit(r) : PM.alert('只有創建人或管理員可以修改');
        if (a === 'del') {
            if (!r.can_edit) return PM.alert('只有創建人或管理員可以刪除');
            return PM.confirm('確定刪除維保合約「' + r.title + '」嗎？合約附件會一併刪除。', function(){ PM.post(api + '?act=delete', {ids: r.id}, function(){ PM.reload(dg); PM.ping(); }); });
        }
    });
});
</script>
