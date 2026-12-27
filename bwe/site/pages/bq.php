<?php
/** 工程量清單：每個項目的 BQ 清單、VO 變更清單與匯總 */
$bqToolbar = function ($k) use ($uid) {
    ob_start(); ?>
    <div id="<?php echo $uid . '_' . $k; ?>_tb" class="search-div">
        <form onsubmit="return datagridSearch(this,'<?php echo $uid . '_' . $k; ?>_dg');">
            <div class="search-content">
                <span><label>章節：</label><select name="section" class="pm-bq-sec" style="width:160px;"><option value="">全部</option></select></span>
                <span><label>關鍵字：</label><input type="text" name="keyword" style="width:180px;" placeholder="編號 / 描述 / 備註"/></span>
            </div>
            <div class="search-toolbar">
                <span style="float:left;">
                    <a class="easyui-linkbutton" icon="icon-add" plain="true" data-bq="add" data-k="<?php echo $k; ?>">新增項目</a>
                    <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-bq="edit" data-k="<?php echo $k; ?>">修改</a>
                    <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-bq="del" data-k="<?php echo $k; ?>">刪除</a>
                    <a class="easyui-linkbutton" icon="icon-add" plain="true" data-bq="import" data-k="<?php echo $k; ?>">批量錄入</a>
                    <a class="easyui-linkbutton" icon="icon-undo" plain="true" data-bq="up" data-k="<?php echo $k; ?>">上移</a>
                    <a class="easyui-linkbutton" icon="icon-redo" plain="true" data-bq="down" data-k="<?php echo $k; ?>">下移</a>
                    <a class="easyui-linkbutton" icon="icon-save" plain="true" data-bq="xls" data-k="<?php echo $k; ?>">導出xls</a>
                    <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-bq="reload" data-k="<?php echo $k; ?>">刷新</a>
                </span>
                <span style="float:right;"><button class="btn btn-primary btn-small" type="submit">查詢</button>&nbsp;<button class="btn btn-small clear" type="button">清空</button></span>
            </div>
        </form>
    </div>
    <?php return ob_get_clean();
};
?>
<div class="easyui-layout" fit="true" border="false">
<div region="north" border="false" style="height:36px;overflow:hidden;">
    <div class="search-div" style="padding:5px 8px;">
        <label style="display:inline;">項目：</label><select id="<?php echo $uid; ?>_proj" style="width:280px;"></select>
        <span style="color:#888;margin-left:12px;">合價 = 數量 × 單價，自動計算；VO 中減項的數量填負數；修訂合同額 = BQ 合計 + 已批准 VO</span>
    </div>
</div>
<div region="center" border="false">
<div class="easyui-tabs" fit="true" border="false" id="<?php echo $uid; ?>_tabs">
<div title="BQ 工程量清單">
    <?php echo $bqToolbar('bq'); ?>
    <table id="<?php echo $uid; ?>_bq_dg" toolbar="#<?php echo $uid; ?>_bq_tb"></table>
</div>
<div title="VO 變更清單">
    <div class="easyui-layout" fit="true" border="false">
        <div region="north" border="false" split="true" style="height:230px;">
            <div id="<?php echo $uid; ?>_vl_tb" class="search-div"><div class="search-toolbar"><span style="float:left;">
                <a class="easyui-linkbutton" icon="icon-add" plain="true" data-vo="add">新增 VO</a>
                <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-vo="edit">修改 VO</a>
                <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-vo="del">刪除 VO</a>
                <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-vo="reload">刷新</a>
            </span><span style="float:right;color:#888;line-height:28px;padding-right:8px;">選中一個 VO，在下方錄入其變更項目</span></div></div>
            <table id="<?php echo $uid; ?>_vl_dg" toolbar="#<?php echo $uid; ?>_vl_tb"></table>
        </div>
        <div region="center" border="false">
            <?php echo $bqToolbar('vo'); ?>
            <table id="<?php echo $uid; ?>_vo_dg" toolbar="#<?php echo $uid; ?>_vo_tb"></table>
        </div>
    </div>
</div>
<div title="匯總" style="overflow:auto;">
    <div class="pm-box" id="<?php echo $uid; ?>_sum" style="max-width:900px;"></div>
</div>
</div>
</div>
</div>
<script type="text/javascript">
$(function(){
    var U = '#<?php echo $uid; ?>', api = 'api/bq.php', $proj = $(U + '_proj'), curVo = 0, ST = {};
    function money(v){
        if (v === null || v === undefined || v === '') return '';
        var n = parseFloat(v); if (isNaN(n)) return PM.esc(v);
        var s = Math.abs(n).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        return n < 0 ? '<span style="color:#d93025">-' + s + '</span>' : s;
    }
    function qty(v){ if (v === null || v === undefined || v === '') return ''; var n = parseFloat(v); return isNaN(n) ? '' : PM.esc(String(n)); }
    function projText(p){ return (p.code ? p.code + ' ' : '') + p.name; }
    function pid(){ return $proj.val() || ''; }
    function today(){ var d = new Date(), z = function(n){ return (n < 10 ? '0' : '') + n; }; return d.getFullYear() + '-' + z(d.getMonth() + 1) + '-' + z(d.getDate()); }
    function itemGrid(k) {
        PM.grid(U + '_' + k + '_dg', {url: api + '?act=items', queryParams: {project_id: pid(), vo_id: 0}, mustParamNames: 'project_id,vo_id',
            singleSelect: false, showFooter: true, pageSize: 50, pageList: [20, 50, 100, 200],
            onBeforeLoad: function(p){ return !!p.project_id && (k === 'bq' || p.vo_id > 0); },
            onLoadSuccess: function(d){
                var $s = $(U + '_' + k + '_tb .pm-bq-sec'), v = $s.val();
                $s.find('option:gt(0)').remove();
                $.each(d.sections || [], function(i, s){ $('<option/>').val(s).text(s).appendTo($s); });
                $s.val(v || '');
            },
            columns: [[
                {field: 'ck', checkbox: true},
                {field: 'section', title: '章節', width: 110},
                {field: 'item_no', title: '編號', width: 70, align: 'center'},
                {field: 'description', title: '項目描述', width: 300},
                {field: 'unit', title: '單位', width: 50, align: 'center'},
                {field: 'qty', title: '數量', width: 80, align: 'right', formatter: qty},
                {field: 'rate', title: '單價(MOP)', width: 100, align: 'right', formatter: money},
                {field: 'amount', title: '合價(MOP)', width: 120, align: 'right', formatter: money},
                {field: 'remarks', title: '備註', width: 150},
                {field: 'creator_name', title: '錄入人', width: 70, align: 'center'}
            ]],
            onDblClickRow: function(i, r){ itemEdit(k, r); }
        });
    }
    itemGrid('bq'); itemGrid('vo');
    var vl = U + '_vl_dg';
    PM.grid(vl, {url: api + '?act=vo_list', queryParams: {project_id: pid()}, pagination: false, showFooter: true,
        onBeforeLoad: function(p){ return !!p.project_id; },
        columns: [[
            {field: 'vo_no', title: 'VO 編號', width: 100},
            {field: 'title', title: '變更內容', width: 260},
            {field: 'vo_date', title: '日期', width: 90, align: 'center'},
            {field: 'status_text', title: '狀態', width: 70, align: 'center', formatter: function(v, r){
                var c = {approved: '#188038', rejected: '#d93025', submitted: '#1a73e8'}[r.status] || '#666';
                return v ? '<span style="color:' + c + '">' + PM.esc(v) + '</span>' : '';
            }},
            {field: 'cnt', title: '項目數', width: 60, align: 'center'},
            {field: 'amount', title: '變更金額(MOP)', width: 120, align: 'right', formatter: money},
            {field: 'remarks', title: '備註', width: 180},
            {field: 'creator_name', title: '創建人', width: 70, align: 'center'}
        ]],
        onSelect: function(i, r){ selectVo(r.id); },
        onLoadSuccess: function(d){
            var rows = d.rows || [], idx = -1;
            $.each(rows, function(i, r){ if (String(r.id) === String(curVo)) idx = i; });
            if (idx >= 0) $(vl).datagrid('selectRow', idx); else selectVo(0);
        }
    });
    function selectVo(id) {
        curVo = id || 0;
        var o = $(U + '_vo_dg').datagrid('options');
        o.queryParams.vo_id = curVo; o.queryParams.project_id = pid();
        if (curVo) $(U + '_vo_dg').datagrid('load'); else $(U + '_vo_dg').datagrid('loadData', {total: 0, rows: [], footer: []});
    }
    function voOf(k){ return k === 'vo' ? curVo : 0; }
    function itemEdit(k, row) {
        if (!pid()) return PM.alert('請先選擇項目');
        if (k === 'vo' && !curVo) return PM.alert('請先在上方選中一個 VO');
        if (row && !row.can_edit) return PM.alert('只有錄入人或管理員可以修改');
        var data = row ? $.extend({}, row, {qty: parseFloat(row.qty), rate: row.rate}) : {section: $(U + '_' + k + '_tb .pm-bq-sec').val() || ''};
        var $d = PM.form({title: (row ? '修改' : '新增') + (k === 'vo' ? ' VO ' : ' BQ ') + '項目', width: 600, url: api + '?act=item_save',
            extra: {id: row ? row.id : 0, project_id: pid(), vo_id: voOf(k)}, data: data,
            fields: [
                {name: 'section', label: '章節', placeholder: '例如：A 土建工程'},
                {name: 'item_no', label: '編號', placeholder: '例如：A1.01'},
                {name: 'description', label: '項目描述', type: 'textarea', rows: 3, required: true},
                {name: 'unit', label: '單位', placeholder: 'm、m²、m³、kg、項…'},
                {name: 'qty', label: '數量', required: true, hint: k === 'vo' ? '減項填負數，例如 -12.5' : ''},
                {name: 'rate', label: '單價(MOP)', required: true},
                {name: 'amount', label: '合價(MOP)', type: 'static'},
                {name: 'remarks', label: '備註'}
            ],
            onOk: function(){ PM.reload(U + '_' + k + '_dg'); if (k === 'vo') PM.reload(vl); }
        });
        var $f = $d.find('form'), calc = function(){
            var q = parseFloat(($f.find('[name=qty]').val() || '').replace(/,/g, '')), r = parseFloat(($f.find('[name=rate]').val() || '').replace(/,/g, ''));
            $f.find('.pm-form-static').html(isNaN(q) || isNaN(r) ? '' : money(Math.round(q * r * 100) / 100));
        };
        $f.on('input', '[name=qty],[name=rate]', calc); calc();
    }
    function importDlg(k) {
        if (!pid()) return PM.alert('請先選擇項目');
        if (k === 'vo' && !curVo) return PM.alert('請先在上方選中一個 VO');
        PM.form({title: '批量錄入' + (k === 'vo' ? ' VO ' : ' BQ ') + '項目', width: 760, url: api + '?act=item_import', extra: {project_id: pid(), vo_id: voOf(k)},
            fields: [{name: 'text', label: '清單數據', type: 'textarea', rows: 14, required: true,
                hint: '每行一項，欄位順序：章節、編號、描述、單位、數量、單價、備註。可從 Excel 選中這 7 列直接複製粘貼（Tab 分隔），也可用 | 分隔；第一行為表頭時自動跳過。',
                placeholder: 'A 土建工程\tA1.01\t挖土方\tm³\t120\t85.5\t\nA 土建工程|A1.02|C30 混凝土|m³|56|1250|'}],
            okText: '錄入', onOk: function(res){ if (res && res.msg) PM.tip(res.msg); PM.reload(U + '_' + k + '_dg'); if (k === 'vo') PM.reload(vl); }});
    }
    $(U + '_tabs').on('click', 'a[data-bq]', function(){
        var a = $(this).data('bq'), k = $(this).data('k'), dg = U + '_' + k + '_dg';
        if (a === 'reload') return PM.reload(dg);
        if (a === 'add') return itemEdit(k, null);
        if (a === 'import') return importDlg(k);
        if (a === 'xls') {
            if (!pid() || (k === 'vo' && !curVo)) return PM.alert(k === 'vo' ? '請先選中一個 VO' : '請先選擇項目');
            return window.open(api + '?' + $.param($.extend({}, $(dg).datagrid('options').queryParams, {act: 'export', project_id: pid(), vo_id: voOf(k)})));
        }
        var rows = $(dg).datagrid('getSelections');
        if (!rows.length) return PM.alert('請先選擇項目');
        if (a === 'edit') return itemEdit(k, rows[0]);
        if (a === 'up' || a === 'down') return PM.post(api + '?act=item_move', {id: rows[0].id, dir: a}, function(){ PM.reload(dg); });
        if (a === 'del') {
            PM.confirm('確定刪除選中的 ' + rows.length + ' 項嗎？', function(){
                PM.post(api + '?act=item_delete', {ids: $.map(rows, function(r){ return r.id; }).join(',')}, function(){ PM.reload(dg); if (k === 'vo') PM.reload(vl); });
            });
        }
    });
    function voEdit(row) {
        if (!pid()) return PM.alert('請先選擇項目');
        if (row && !row.can_edit) return PM.alert('只有創建人或管理員可以修改');
        PM.form({title: (row ? '修改' : '新增') + ' VO', width: 560, url: api + '?act=vo_save', extra: {id: row ? row.id : 0, project_id: pid()},
            data: row || {vo_date: today(), status: 'draft'},
            fields: [
                {name: 'vo_no', label: 'VO 編號', required: true, placeholder: '例如：VO-001'},
                {name: 'title', label: '變更內容', required: true},
                {name: 'vo_date', label: '日期', type: 'date'},
                {name: 'status', label: '狀態', type: 'select', options: $.map(ST, function(t, v){ return {value: v, text: t}; })},
                {name: 'remarks', label: '備註', type: 'textarea', rows: 3}
            ],
            onOk: function(res){ if (res && res.id) curVo = res.id; PM.reload(vl); }});
    }
    $(U + '_tabs').on('click', 'a[data-vo]', function(){
        var a = $(this).data('vo');
        if (a === 'reload') return PM.reload(vl);
        if (a === 'add') return voEdit(null);
        var r = PM.selected(vl);
        if (!r) return;
        if (a === 'edit') return voEdit(r);
        if (a === 'del') {
            if (!r.can_edit) return PM.alert('只有創建人或管理員可以刪除');
            PM.confirm('確定刪除「' + r.vo_no + '」及其 ' + r.cnt + ' 個變更項目嗎？', function(){ PM.post(api + '?act=vo_delete', {id: r.id}, function(){ curVo = 0; PM.reload(vl); }); });
        }
    });
    function loadSummary() {
        var $s = $(U + '_sum');
        if (!pid()) return $s.html('<div class="pm-note">請先選擇項目</div>');
        $.getJSON(api, {act: 'summary', project_id: pid()}, function(d){
            if (!d || !d.ok) return $s.text(d && d.msg ? d.msg : '讀取失敗');
            var h = '<h4>' + PM.esc($proj.find('option:selected').text()) + '</h4><table class="pm-detail" style="width:100%;">';
            h += '<tr><th style="width:220px;">BQ 原合同額</th><td style="text-align:right;">' + money(d.bq) + '</td></tr>';
            h += '<tr><th>已批准 VO 金額</th><td style="text-align:right;">' + money(d.approved) + '</td></tr>';
            h += '<tr><th><b>修訂合同額</b></th><td style="text-align:right;"><b>' + money(d.revised) + '</b></td></tr></table>';
            h += '<h4>BQ 按章節</h4><table class="pm-detail" style="width:100%;"><tr><th>章節</th><th style="width:80px;">項目數</th><th style="width:160px;">金額(MOP)</th></tr>';
            $.each(d.sections, function(i, s){ h += '<tr><td>' + PM.esc(s.section || '（未分章節）') + '</td><td style="text-align:center;">' + s.cnt + '</td><td style="text-align:right;">' + money(s.amount) + '</td></tr>'; });
            if (!d.sections.length) h += '<tr><td colspan="3" style="color:#999;">暫無 BQ 項目</td></tr>';
            h += '</table><h4>VO 按狀態</h4><table class="pm-detail" style="width:100%;"><tr><th>狀態</th><th style="width:80px;">VO 數</th><th style="width:160px;">金額(MOP)</th></tr>';
            $.each(d.status, function(k, t){ var v = d.vo[k] || {cnt: 0, amount: 0}; h += '<tr><td>' + PM.esc(t) + '</td><td style="text-align:center;">' + v.cnt + '</td><td style="text-align:right;">' + money(v.amount) + '</td></tr>'; });
            $s.html(h + '</table>');
        });
    }
    $(U + '_tabs').tabs({onSelect: function(t, i){ if (i === 2) loadSummary(); }});
    $proj.change(function(){
        var p = pid();
        $(U + '_bq_dg').datagrid('options').queryParams.project_id = p;
        $(U + '_bq_dg').datagrid('load');
        $(vl).datagrid('options').queryParams.project_id = p;
        curVo = 0; PM.reload(vl);
        loadSummary();
    });
    $.getJSON(api, {act: 'opts'}, function(o){
        if (!o || !o.ok) return PM.alert(o && o.msg ? o.msg : '讀取失敗');
        ST = o.status;
        if (!o.projects.length) { $('<option/>').val('').text('（您沒有所屬項目）').appendTo($proj); return; }
        $.each(o.projects, function(i, p){ $('<option/>').val(p.id).text(projText(p)).appendTo($proj); });
        $proj.change();
    });
});
</script>
