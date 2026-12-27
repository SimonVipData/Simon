<?php
/** 詢價報價：客戶報價（多版本）與供應商 / 分包商詢價（多版本、多家回覆、比價） */
$itemTb = function ($t) use ($uid) {
    ob_start(); ?>
    <div id="<?php echo $uid . '_' . $t; ?>i_tb" class="search-div"><div class="search-toolbar"><span style="float:left;">
        <a class="easyui-linkbutton" icon="icon-add" plain="true" data-it="add" data-t="<?php echo $t; ?>">新增項目</a>
        <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-it="edit" data-t="<?php echo $t; ?>">修改</a>
        <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-it="del" data-t="<?php echo $t; ?>">刪除</a>
        <a class="easyui-linkbutton" icon="icon-add" plain="true" data-it="import" data-t="<?php echo $t; ?>">批量錄入</a>
        <a class="easyui-linkbutton" icon="icon-add" plain="true" data-it="bq" data-t="<?php echo $t; ?>">從 BQ 導入</a>
        <a class="easyui-linkbutton" icon="icon-undo" plain="true" data-it="up" data-t="<?php echo $t; ?>">上移</a>
        <a class="easyui-linkbutton" icon="icon-redo" plain="true" data-it="down" data-t="<?php echo $t; ?>">下移</a>
    </span><span class="pm-qt-hint" style="float:right;color:#888;line-height:28px;padding-right:8px;"></span></div></div>
    <?php return ob_get_clean();
};
?>
<div class="easyui-tabs" fit="true" border="false" id="<?php echo $uid; ?>_tabs">
<div title="報價（客戶）">
<div class="easyui-layout" fit="true" border="false">
    <div region="north" border="false" split="true" style="height:230px;">
        <div id="<?php echo $uid; ?>_ql_tb" class="search-div">
            <form onsubmit="return datagridSearch(this,'<?php echo $uid; ?>_ql_dg');">
                <div class="search-content">
                    <span><label>項目：</label><select name="project_id" class="pm-qt-proj" style="width:200px;"><option value="">全部</option></select></span>
                    <span><label>客戶：</label><select name="customer_id" class="pm-qt-cust" style="width:180px;"><option value="">全部</option></select></span>
                    <span><label>狀態：</label><select name="status" class="pm-qt-st" style="width:90px;"><option value="">全部</option></select></span>
                    <span><label>關鍵字：</label><input type="text" name="keyword" style="width:160px;" placeholder="編號 / 標題 / 客戶"/></span>
                </div>
                <div class="search-toolbar">
                    <span style="float:left;">
                        <a class="easyui-linkbutton" icon="icon-add" plain="true" data-q="add">新增報價</a>
                        <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-q="edit">修改 / 現場考察</a>
                        <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-q="del">刪除</a>
                        <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-q="reload">刷新</a>
                    </span>
                    <span style="float:right;"><button class="btn btn-primary btn-small" type="submit">查詢</button>&nbsp;<button class="btn btn-small clear" type="button">清空</button></span>
                </div>
            </form>
        </div>
        <table id="<?php echo $uid; ?>_ql_dg" toolbar="#<?php echo $uid; ?>_ql_tb"></table>
    </div>
    <div region="center" border="false">
    <div class="easyui-layout" fit="true" border="false">
        <div region="north" border="false" split="true" style="height:170px;">
            <div id="<?php echo $uid; ?>_qv_tb" class="search-div"><div class="search-toolbar"><span style="float:left;">
                <a class="easyui-linkbutton" icon="icon-add" plain="true" data-qv="new">新建版本</a>
                <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-qv="edit">修改版本 / 狀態</a>
                <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-qv="del">刪除版本</a>
                <a class="easyui-linkbutton" icon="icon-print" plain="true" data-qv="print">打印報價單</a>
                <a class="easyui-linkbutton" icon="icon-save" plain="true" data-qv="xls">導出xls</a>
            </span><span style="float:right;color:#888;line-height:28px;padding-right:8px;">設計變更時「新建版本」，從最新版本複製明細後修改；舊版本保留只讀</span></div></div>
            <table id="<?php echo $uid; ?>_qv_dg" toolbar="#<?php echo $uid; ?>_qv_tb"></table>
        </div>
        <div region="center" border="false">
            <?php echo $itemTb('q'); ?>
            <table id="<?php echo $uid; ?>_qi_dg" toolbar="#<?php echo $uid; ?>_qi_tb"></table>
        </div>
    </div>
    </div>
</div>
</div>
<div title="詢價（供應商 / 分包商）">
<div class="easyui-layout" fit="true" border="false">
    <div region="north" border="false" split="true" style="height:230px;">
        <div id="<?php echo $uid; ?>_il_tb" class="search-div">
            <form onsubmit="return datagridSearch(this,'<?php echo $uid; ?>_il_dg');">
                <div class="search-content">
                    <span><label>項目：</label><select name="project_id" class="pm-qt-proj" style="width:200px;"><option value="">全部</option></select></span>
                    <span><label>關鍵字：</label><input type="text" name="keyword" style="width:160px;" placeholder="編號 / 標題"/></span>
                </div>
                <div class="search-toolbar">
                    <span style="float:left;">
                        <a class="easyui-linkbutton" icon="icon-add" plain="true" data-i="add">新增詢價</a>
                        <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-i="edit">修改</a>
                        <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-i="del">刪除</a>
                        <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-i="reload">刷新</a>
                    </span>
                    <span style="float:right;"><button class="btn btn-primary btn-small" type="submit">查詢</button>&nbsp;<button class="btn btn-small clear" type="button">清空</button></span>
                </div>
            </form>
        </div>
        <table id="<?php echo $uid; ?>_il_dg" toolbar="#<?php echo $uid; ?>_il_tb"></table>
    </div>
    <div region="center" border="false">
    <div class="easyui-layout" fit="true" border="false">
        <div region="north" border="false" split="true" style="height:170px;">
            <div id="<?php echo $uid; ?>_iv_tb" class="search-div"><div class="search-toolbar"><span style="float:left;">
                <a class="easyui-linkbutton" icon="icon-add" plain="true" data-iv="new">新建版本</a>
                <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-iv="edit">修改版本 / 選定單位</a>
                <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-iv="del">刪除版本</a>
                <a class="easyui-linkbutton" icon="icon-save" plain="true" data-iv="xls">導出比價表xls</a>
            </span><span style="float:right;color:#888;line-height:28px;padding-right:8px;">新建版本會複製詢價項目和詢價單位，各家需重新回覆；舊版本的回覆保留</span></div></div>
            <table id="<?php echo $uid; ?>_iv_dg" toolbar="#<?php echo $uid; ?>_iv_tb"></table>
        </div>
        <div region="center" border="false">
        <div class="easyui-tabs" fit="true" border="false" id="<?php echo $uid; ?>_itabs">
            <div title="詢價項目">
                <?php echo $itemTb('i'); ?>
                <table id="<?php echo $uid; ?>_ii_dg" toolbar="#<?php echo $uid; ?>_ii_tb"></table>
            </div>
            <div title="詢價單位及回覆">
                <div id="<?php echo $uid; ?>_vd_tb" class="search-div"><div class="search-toolbar"><span style="float:left;">
                    <a class="easyui-linkbutton" icon="icon-add" plain="true" data-vd="add">加入供應商 / 分包商</a>
                    <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-vd="reply">錄入回覆</a>
                    <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-vd="del">移除</a>
                </span><span style="float:right;color:#888;line-height:28px;padding-right:8px;">單位名單取自「項目帳本」的供應商 / 分包商臺帳</span></div></div>
                <table id="<?php echo $uid; ?>_vd_dg" toolbar="#<?php echo $uid; ?>_vd_tb"></table>
            </div>
            <div title="比價表" style="overflow:auto;"><div class="pm-box" id="<?php echo $uid; ?>_cmp"></div></div>
        </div>
        </div>
    </div>
    </div>
</div>
</div>
</div>
<script type="text/javascript">
$(function(){
    var U = '#<?php echo $uid; ?>', api = 'api/quote.php', O = {projects: [], customers: [], parties: [], status: {}, vd_status: {}};
    var cur = {q: 0, qv: 0, qLatest: false, qEdit: false, qProj: 0, i: 0, iv: 0, iLatest: false, iEdit: false, iProj: 0};
    function money(v){
        if (v === null || v === undefined || v === '') return '';
        var n = parseFloat(v); if (isNaN(n)) return PM.esc(v);
        var s = Math.abs(n).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        return n < 0 ? '<span style="color:#d93025">-' + s + '</span>' : s;
    }
    function qty(v){ if (v === null || v === undefined || v === '') return ''; var n = parseFloat(v); return isNaN(n) ? '' : PM.esc(String(n)); }
    function projText(p){ return (p.code ? p.code + ' ' : '') + p.name; }
    function today(){ var d = new Date(), z = function(n){ return (n < 10 ? '0' : '') + n; }; return d.getFullYear() + '-' + z(d.getMonth() + 1) + '-' + z(d.getDate()); }
    function projOpts(none){ var a = none ? [{value: '0', text: none}] : []; $.each(O.projects, function(i, p){ a.push({value: String(p.id), text: projText(p)}); }); return a; }
    function stColor(s){ return {accepted: '#188038', rejected: '#d93025', sent: '#1a73e8', replied: '#188038', declined: '#999'}[s] || '#666'; }
    function stFmt(v, r){ return v ? '<span style="color:' + stColor(r.status) + '">' + PM.esc(v) + '</span>' : ''; }
    function clear(dg){ $(dg).datagrid('loadData', {total: 0, rows: [], footer: []}); }

    /* ---------- 報價 ---------- */
    var ql = U + '_ql_dg', qv = U + '_qv_dg', qi = U + '_qi_dg';
    PM.grid(ql, {url: api + '?act=q_list', columns: [[
        {field: 'quote_no', title: '報價編號', width: 120},
        {field: 'title', title: '報價標題', width: 220},
        {field: 'cust', title: '客戶', width: 160},
        {field: 'project_code', title: '項目', width: 150, formatter: function(v, r){ return r.project_id > 0 ? PM.esc((v ? v + ' ' : '') + (r.project_name || '')) : '<span style="color:#999">（未指定）</span>'; }},
        {field: 'site_date', title: '考察日期', width: 85, align: 'center'},
        {field: 'ver', title: '最新版本', width: 65, align: 'center', formatter: function(v){ return v ? 'V' + v : ''; }},
        {field: 'status_text', title: '狀態', width: 65, align: 'center', formatter: stFmt},
        {field: 'total', title: '報價總額(MOP)', width: 120, align: 'right', formatter: money},
        {field: 'files', title: '附件', width: 140, formatter: function(v){ return PM.fileLinks(v); }},
        {field: 'creator_name', title: '創建人', width: 70, align: 'center'}
    ]], onSelect: function(i, r){ selQ(r); }, onDblClickRow: function(i, r){ qEdit(r); },
        onLoadSuccess: function(d){
            var idx = -1; $.each(d.rows || [], function(i, r){ if (String(r.id) === String(cur.q)) idx = i; });
            if (idx < 0 && (d.rows || []).length) idx = 0;
            if (idx >= 0) $(ql).datagrid('selectRow', idx); else selQ(null);
        }});
    function selQ(r){
        cur.q = r ? r.id : 0; cur.qEdit = r ? !!r.can_edit : false; cur.qProj = r ? parseInt(r.project_id, 10) || 0 : 0;
        if (!r) { cur.qv = 0; clear(qv); clear(qi); return; }
        var o = $(qv).datagrid('options'); o.queryParams.quote_id = cur.q; $(qv).datagrid('load');
    }
    PM.grid(qv, {url: api + '?act=q_vers', queryParams: {quote_id: 0}, pagination: false,
        onBeforeLoad: function(p){ return p.quote_id > 0; },
        columns: [[
            {field: 'ver', title: '版本', width: 50, align: 'center', formatter: function(v){ return 'V' + v; }},
            {field: 'ver_date', title: '日期', width: 85, align: 'center'},
            {field: 'status_text', title: '狀態', width: 65, align: 'center', formatter: stFmt},
            {field: 'reason', title: '變更原因', width: 240},
            {field: 'cnt', title: '項目數', width: 55, align: 'center'},
            {field: 'subtotal', title: '小計', width: 110, align: 'right', formatter: money},
            {field: 'markup_pct', title: '管理費%', width: 60, align: 'right', formatter: qty},
            {field: 'discount', title: '折扣', width: 90, align: 'right', formatter: money},
            {field: 'total', title: '報價總額(MOP)', width: 120, align: 'right', formatter: function(v){ return '<b>' + money(v) + '</b>'; }},
            {field: 'diff', title: '較上一版增減', width: 110, align: 'right', formatter: function(v){ return v === null ? '' : (parseFloat(v) > 0 ? '+' : '') + money(v); }},
            {field: 'creator_name', title: '創建人', width: 70, align: 'center'}
        ]],
        onSelect: function(i, r){ selQv(r, i === $(qv).datagrid('getRows').length - 1); },
        onLoadSuccess: function(d){
            var rows = d.rows || [], idx = rows.length - 1;
            $.each(rows, function(i, r){ if (String(r.id) === String(cur.qv)) idx = i; });
            if (idx >= 0) $(qv).datagrid('selectRow', idx); else selQv(null);
        }});
    function selQv(r, latest){
        cur.qv = r ? r.id : 0; cur.qLatest = !!latest;
        $(U + '_qi_tb .pm-qt-hint').text(r ? ('V' + r.ver + (latest ? '（最新版本，可修改）' : '（舊版本，只讀）')) : '');
        if (!r) return clear(qi);
        var o = $(qi).datagrid('options'); o.queryParams.ver_id = cur.qv; $(qi).datagrid('load');
    }
    function itemCols(withRate){
        var c = [{field: 'ck', checkbox: true}, {field: 'section', title: '章節', width: 110}, {field: 'item_no', title: '編號', width: 70, align: 'center'},
            {field: 'description', title: '項目描述', width: 300}, {field: 'unit', title: '單位', width: 50, align: 'center'},
            {field: 'qty', title: '數量', width: 80, align: 'right', formatter: qty}];
        if (withRate) c.push({field: 'rate', title: '單價(MOP)', width: 100, align: 'right', formatter: money},
            {field: 'amount', title: '合價(MOP)', width: 130, align: 'right', formatter: function(v, r){ return r.id ? money(v) : '<b>' + money(v) + '</b>'; }});
        c.push({field: 'remarks', title: '備註', width: 150});
        return [c];
    }
    PM.grid(qi, {url: api + '?act=qi_list', queryParams: {ver_id: 0}, pagination: false, singleSelect: false, showFooter: true,
        onBeforeLoad: function(p){ return p.ver_id > 0; }, columns: itemCols(true), onDblClickRow: function(i, r){ itemEdit('q', r); }});

    function qEdit(row){
        if (row && !row.can_edit) return PM.alert('只有創建人或管理員可以修改');
        var co = [{value: '0', text: '（其他 / 手工填寫）'}];
        $.each(O.customers, function(i, c){ co.push({value: String(c.id), text: c.name}); });
        var fn = function(){
            PM.form({title: row ? '修改報價單 ' + row.quote_no : '新增報價單', width: 680, url: api + '?act=q_save', extra: {id: row ? row.id : 0},
                data: row || {customer_id: '0', project_id: '0'},
                fields: [
                    {name: 'title', label: '報價標題', required: true, placeholder: '例如：XX 大廈外牆翻新工程報價'},
                    {name: 'customer_id', label: '客戶', type: 'select', options: co, hint: '客戶取自「客戶管理」；不在名單內可選「其他」並填寫下方客戶名稱'},
                    {name: 'customer_name', label: '客戶名稱', placeholder: '選「其他」時填寫'},
                    {name: 'project_id', label: '項目', type: 'select', options: projOpts('（不指定項目）'), hint: '指定項目後，該項目成員都可查閱；不指定時只有創建人和管理員可見'},
                    {name: 'site_date', label: '現場考察日期', type: 'date'},
                    {name: 'site_notes', label: '現場考察記錄', type: 'textarea', rows: 6, placeholder: '現場條件、施工範圍、限制、測量數據、風險及假設等'},
                    {name: 'att', label: '考察照片 / 圖紙', type: 'files', files: row ? row.files : []}
                ],
                onOk: function(res){ if (res && res.id) cur.q = res.id; PM.reload(ql); }});
        };
        fn();
    }
    $(U + '_ql_tb').on('click', 'a[data-q]', function(){
        var a = $(this).data('q');
        if (a === 'reload') return PM.reload(ql);
        if (a === 'add') return qEdit(null);
        var r = PM.selected(ql); if (!r) return;
        if (a === 'edit') return qEdit(r);
        if (a === 'del') {
            if (!r.can_edit) return PM.alert('只有創建人或管理員可以刪除');
            PM.confirm('確定刪除報價單「' + r.quote_no + '」及其全部版本嗎？', function(){ PM.post(api + '?act=q_delete', {id: r.id}, function(){ cur.q = 0; PM.reload(ql); }); });
        }
    });
    $(U + '_qv_tb').on('click', 'a[data-qv]', function(){
        var a = $(this).data('qv');
        if (!cur.q) return PM.alert('請先選擇報價單');
        if (a === 'new') {
            if (!cur.qEdit) return PM.alert('只有創建人或管理員可以新建版本');
            return PM.form({title: '新建報價版本', width: 560, url: api + '?act=qv_new', extra: {quote_id: cur.q},
                fields: [{name: 'reason', label: '變更原因', type: 'textarea', rows: 3, required: true, placeholder: '例如：業主修改設計，外牆面積增加'}],
                okText: '新建', onOk: function(res){ cur.qv = res.id; PM.reload(qv); PM.reload(ql); }});
        }
        var r = PM.selected(qv); if (!r) return;
        if (a === 'print') return window.open(api + '?act=q_print&ver_id=' + r.id);
        if (a === 'xls') return window.open(api + '?act=q_export&ver_id=' + r.id);
        if (!cur.qEdit) return PM.alert('只有創建人或管理員可以修改');
        if (a === 'edit') {
            return PM.form({title: '修改版本 V' + r.ver, width: 600, url: api + '?act=qv_save', extra: {id: r.id}, data: r,
                fields: [
                    {name: 'ver_date', label: '報價日期', type: 'date'},
                    {name: 'status', label: '狀態', type: 'select', options: $.map(O.status, function(t, v){ return {value: v, text: t}; })},
                    {name: 'reason', label: '變更原因'},
                    {name: 'markup_pct', label: '管理費及利潤 %', hint: '按明細小計計算，例如 10 表示加 10%'},
                    {name: 'discount', label: '折扣(MOP)'},
                    {name: 'remarks', label: '備註 / 報價條款', type: 'textarea', rows: 5, placeholder: '有效期、付款方式、不包括項目等，會打印在報價單上'}
                ],
                onOk: function(){ PM.reload(qv); PM.reload(ql); }});
        }
        if (a === 'del') {
            PM.confirm('確定刪除版本 V' + r.ver + ' 及其明細嗎？', function(){ PM.post(api + '?act=qv_delete', {id: r.id}, function(){ cur.qv = 0; PM.reload(qv); PM.reload(ql); }); });
        }
    });

    /* ---------- 明細（報價 / 詢價共用） ---------- */
    function ctx(t){ return t === 'q' ? {v: cur.qv, latest: cur.qLatest, edit: cur.qEdit, dg: qi, proj: cur.qProj} : {v: cur.iv, latest: cur.iLatest, edit: cur.iEdit, dg: ii, proj: cur.iProj}; }
    function after(t){ if (t === 'q') { PM.reload(qi); PM.reload(qv); PM.reload(ql); } else { PM.reload(ii); PM.reload(iv); } }
    function canItem(t){
        var c = ctx(t);
        if (!c.v) { PM.alert('請先選擇版本'); return null; }
        if (!c.edit) { PM.alert('只有創建人或管理員可以修改'); return null; }
        if (!c.latest) { PM.alert('舊版本不能修改，請選最新版本或新建版本'); return null; }
        return c;
    }
    function itemEdit(t, row){
        var c = canItem(t); if (!c || (row && !row.id)) return;
        var f = [
            {name: 'section', label: '章節'}, {name: 'item_no', label: '編號'},
            {name: 'description', label: '項目描述', type: 'textarea', rows: 3, required: true},
            {name: 'unit', label: '單位'}, {name: 'qty', label: '數量', required: true}];
        if (t === 'q') f.push({name: 'rate', label: '單價(MOP)', required: true}, {name: 'amount', label: '合價(MOP)', type: 'static'});
        f.push({name: 'remarks', label: '備註'});
        var $d = PM.form({title: (row ? '修改' : '新增') + '項目', width: 600, url: api + '?act=' + t + 'i_save', extra: {id: row ? row.id : 0, ver_id: c.v},
            data: row ? $.extend({}, row, {qty: parseFloat(row.qty)}) : {}, fields: f, onOk: function(){ after(t); }});
        if (t === 'q') {
            var $f = $d.find('form'), calc = function(){
                var q = parseFloat(($f.find('[name=qty]').val() || '').replace(/,/g, '')), r = parseFloat(($f.find('[name=rate]').val() || '').replace(/,/g, ''));
                $f.find('.pm-form-static').html(isNaN(q) || isNaN(r) ? '' : money(Math.round(q * r * 100) / 100));
            };
            $f.on('input', '[name=qty],[name=rate]', calc); calc();
        }
    }
    function bqPick(t){
        var c = canItem(t); if (!c) return;
        var $d = $('<div style="padding:8px;"/>').appendTo('body'), $top = $('<div style="margin-bottom:6px;"/>').appendTo($d);
        var $proj = $('<select style="width:300px;"/>'), $rate = $('<label style="display:inline;margin-left:12px;"><input type="checkbox" checked="checked" style="margin:0 4px 0 0;"/>帶入 BQ 單價</label>');
        if (c.proj) { $top.append('項目：' + PM.esc(projText($.grep(O.projects, function(p){ return p.id == c.proj; })[0] || {name: ''}))); }
        else { $top.append('項目：').append($proj); $.each(O.projects, function(i, p){ $('<option/>').val(p.id).text(projText(p)).appendTo($proj); }); }
        if (t === 'q') $top.append($rate);
        var $tb = $('<table/>').appendTo($d);
        $d.dialog({title: '從項目 BQ / VO 導入', width: 860, height: 520, modal: true, resizable: true,
            buttons: [{text: '導入選中項目', iconCls: 'icon-ok', handler: function(){
                var rows = $tb.datagrid('getSelections');
                if (!rows.length) return PM.alert('請勾選要導入的項目');
                PM.post(api + '?act=' + t + 'i_from_bq', {ver_id: c.v, project_id: c.proj || $proj.val(), with_rate: $rate.find('input').prop('checked') ? 1 : 0,
                    bq_ids: $.map(rows, function(r){ return r.id; }).join(',')}, function(res){ if (res && res.msg) PM.tip(res.msg); $d.dialog('close'); after(t); });
            }}, {text: '取消', iconCls: 'icon-cancel', handler: function(){ $d.dialog('close'); }}],
            onClose: function(){ $d.dialog('destroy'); }});
        $tb.datagrid({fit: false, height: 400, singleSelect: false, rownumbers: true, columns: [[{field: 'ck', checkbox: true},
            {field: 'vo_no', title: 'BQ / VO', width: 70, formatter: function(v){ return v ? PM.esc(v) : 'BQ'; }},
            {field: 'section', title: '章節', width: 100}, {field: 'item_no', title: '編號', width: 60}, {field: 'description', title: '項目描述', width: 300},
            {field: 'unit', title: '單位', width: 45, align: 'center'}, {field: 'qty', title: '數量', width: 70, align: 'right', formatter: qty},
            {field: 'rate', title: '單價', width: 80, align: 'right', formatter: money}]]});
        function load(){
            var p = c.proj || $proj.val();
            if (!p) return $tb.datagrid('loadData', []);
            $.getJSON(api, {act: 'bq_items', project_id: p}, function(d){ if (!d || !d.ok) return PM.alert(d && d.msg ? d.msg : '讀取失敗'); $tb.datagrid('loadData', d.rows); });
        }
        $proj.change(load); load();
    }
    function importDlg(t){
        var c = canItem(t); if (!c) return;
        var cols = t === 'q' ? '章節、編號、描述、單位、數量、單價、備註' : '章節、編號、描述、單位、數量、備註';
        PM.form({title: '批量錄入項目', width: 760, url: api + '?act=' + t + 'i_import', extra: {ver_id: c.v},
            fields: [{name: 'text', label: '清單數據', type: 'textarea', rows: 14, required: true,
                hint: '每行一項，欄位順序：' + cols + '。可從 Excel 直接複製粘貼（Tab 分隔），也可用 | 分隔；第一行為表頭時自動跳過。'}],
            okText: '錄入', onOk: function(res){ if (res && res.msg) PM.tip(res.msg); after(t); }});
    }
    $(U + '_tabs').on('click', 'a[data-it]', function(){
        var a = $(this).data('it'), t = $(this).data('t'), c = ctx(t);
        if (a === 'add') return itemEdit(t, null);
        if (a === 'import') return importDlg(t);
        if (a === 'bq') return bqPick(t);
        var rows = $.grep($(c.dg).datagrid('getSelections'), function(r){ return !!r.id; });
        if (!rows.length) return PM.alert('請先選擇項目');
        if (a === 'edit') return itemEdit(t, rows[0]);
        if (!canItem(t)) return;
        if (a === 'up' || a === 'down') return PM.post(api + '?act=' + t + 'i_move', {ver_id: c.v, id: rows[0].id, dir: a}, function(){ PM.reload(c.dg); });
        if (a === 'del') PM.confirm('確定刪除選中的 ' + rows.length + ' 項嗎？' + (t === 'i' ? '各家對這些項目的回覆單價也會刪除。' : ''), function(){
            PM.post(api + '?act=' + t + 'i_delete', {ver_id: c.v, ids: $.map(rows, function(r){ return r.id; }).join(',')}, function(){ after(t); });
        });
    });

    /* ---------- 詢價 ---------- */
    var il = U + '_il_dg', iv = U + '_iv_dg', ii = U + '_ii_dg', vd = U + '_vd_dg';
    PM.grid(il, {url: api + '?act=i_list', columns: [[
        {field: 'inq_no', title: '詢價編號', width: 120},
        {field: 'title', title: '詢價標題', width: 240},
        {field: 'project_code', title: '項目', width: 180, formatter: function(v, r){ return PM.esc((v ? v + ' ' : '') + (r.project_name || '')); }},
        {field: 'ver', title: '最新版本', width: 65, align: 'center', formatter: function(v){ return v ? 'V' + v : ''; }},
        {field: 'due_date', title: '回覆截止', width: 85, align: 'center'},
        {field: 'vendors', title: '已回覆 / 詢價單位', width: 110, align: 'center', formatter: function(v, r){ return r.replied + ' / ' + v; }},
        {field: 'awarded', title: '選定單位', width: 150, formatter: function(v){ return v ? '<span style="color:#188038">' + PM.esc(v) + '</span>' : ''; }},
        {field: 'creator_name', title: '創建人', width: 70, align: 'center'}
    ]], onSelect: function(i, r){ selI(r); }, onDblClickRow: function(i, r){ iEdit(r); },
        onLoadSuccess: function(d){
            var idx = -1; $.each(d.rows || [], function(i, r){ if (String(r.id) === String(cur.i)) idx = i; });
            if (idx < 0 && (d.rows || []).length) idx = 0;
            if (idx >= 0) $(il).datagrid('selectRow', idx); else selI(null);
        }});
    function selI(r){
        cur.i = r ? r.id : 0; cur.iEdit = r ? !!r.can_edit : false; cur.iProj = r ? parseInt(r.project_id, 10) || 0 : 0;
        if (!r) { cur.iv = 0; clear(iv); selIv(null); return; }
        var o = $(iv).datagrid('options'); o.queryParams.inq_id = cur.i; $(iv).datagrid('load');
    }
    PM.grid(iv, {url: api + '?act=i_vers', queryParams: {inq_id: 0}, pagination: false,
        onBeforeLoad: function(p){ return p.inq_id > 0; },
        columns: [[
            {field: 'ver', title: '版本', width: 50, align: 'center', formatter: function(v){ return 'V' + v; }},
            {field: 'ver_date', title: '詢價日期', width: 85, align: 'center'},
            {field: 'due_date', title: '回覆截止', width: 85, align: 'center'},
            {field: 'reason', title: '變更原因', width: 240},
            {field: 'cnt', title: '項目數', width: 55, align: 'center'},
            {field: 'vendors', title: '已回覆 / 單位', width: 90, align: 'center', formatter: function(v, r){ return r.replied + ' / ' + v; }},
            {field: 'best_total', title: '最低總價(MOP)', width: 120, align: 'right', formatter: money},
            {field: 'awarded', title: '選定單位', width: 150, formatter: function(v){ return v ? '<span style="color:#188038">' + PM.esc(v) + '</span>' : ''; }},
            {field: 'creator_name', title: '創建人', width: 70, align: 'center'}
        ]],
        onSelect: function(i, r){ selIv(r, i === $(iv).datagrid('getRows').length - 1); },
        onLoadSuccess: function(d){
            var rows = d.rows || [], idx = rows.length - 1;
            $.each(rows, function(i, r){ if (String(r.id) === String(cur.iv)) idx = i; });
            if (idx >= 0) $(iv).datagrid('selectRow', idx); else selIv(null);
        }});
    function selIv(r, latest){
        cur.iv = r ? r.id : 0; cur.iLatest = !!latest;
        $(U + '_ii_tb .pm-qt-hint').text(r ? ('V' + r.ver + (latest ? '（最新版本，可修改）' : '（舊版本，只讀）')) : '');
        if (!r) { clear(ii); clear(vd); $(U + '_cmp').html(''); return; }
        $.each([ii, vd], function(i, g){ var o = $(g).datagrid('options'); o.queryParams.ver_id = cur.iv; $(g).datagrid('load'); });
        loadCmp();
    }
    PM.grid(ii, {url: api + '?act=ii_list', queryParams: {ver_id: 0}, pagination: false, singleSelect: false,
        onBeforeLoad: function(p){ return p.ver_id > 0; }, columns: itemCols(false), onDblClickRow: function(i, r){ itemEdit('i', r); }});
    PM.grid(vd, {url: api + '?act=vd_list', queryParams: {ver_id: 0}, pagination: false,
        onBeforeLoad: function(p){ return p.ver_id > 0; },
        columns: [[
            {field: 'party_name', title: '單位名稱', width: 200, formatter: function(v, r){ return PM.esc(v) + (r.awarded ? ' <span style="color:#188038">（選定）</span>' : ''); }},
            {field: 'party_kind', title: '類別', width: 60, align: 'center', formatter: function(v){ return v === 'sub' ? '分包商' : '供應商'; }},
            {field: 'contact', title: '聯絡人', width: 80}, {field: 'phone', title: '電話', width: 100},
            {field: 'status_text', title: '狀態', width: 65, align: 'center', formatter: stFmt},
            {field: 'reply_date', title: '回覆日期', width: 85, align: 'center'},
            {field: 'priced', title: '已報項目', width: 65, align: 'center'},
            {field: 'total', title: '報價總額(MOP)', width: 120, align: 'right', formatter: money},
            {field: 'files', title: '報價附件', width: 160, formatter: function(v){ return PM.fileLinks(v); }},
            {field: 'remarks', title: '備註', width: 160}
        ]], onDblClickRow: function(i, r){ reply(r); }});
    function iEdit(row){
        if (row && !row.can_edit) return PM.alert('只有創建人或管理員可以修改');
        if (!O.projects.length) return PM.alert('您沒有所屬項目，不能新增詢價');
        var f = [{name: 'title', label: '詢價標題', required: true, placeholder: '例如：鋼筋供應詢價 / 機電分包詢價'},
            {name: 'project_id', label: '項目', type: 'select', options: projOpts(), required: true}];
        if (!row) f.push({name: 'due_date', label: '回覆截止日期', type: 'date'});
        f.push({name: 'remarks', label: '詢價說明', type: 'textarea', rows: 4, placeholder: '規格要求、交貨期、付款條件等'});
        PM.form({title: row ? '修改詢價單 ' + row.inq_no : '新增詢價單', width: 620, url: api + '?act=i_save', extra: {id: row ? row.id : 0}, data: row || {}, fields: f,
            onOk: function(res){ if (res && res.id) cur.i = res.id; PM.reload(il); }});
    }
    $(U + '_il_tb').on('click', 'a[data-i]', function(){
        var a = $(this).data('i');
        if (a === 'reload') return PM.reload(il);
        if (a === 'add') return iEdit(null);
        var r = PM.selected(il); if (!r) return;
        if (a === 'edit') return iEdit(r);
        if (a === 'del') {
            if (!r.can_edit) return PM.alert('只有創建人或管理員可以刪除');
            PM.confirm('確定刪除詢價單「' + r.inq_no + '」及其全部版本和回覆嗎？', function(){ PM.post(api + '?act=i_delete', {id: r.id}, function(){ cur.i = 0; PM.reload(il); }); });
        }
    });
    $(U + '_iv_tb').on('click', 'a[data-iv]', function(){
        var a = $(this).data('iv');
        if (!cur.i) return PM.alert('請先選擇詢價單');
        if (a === 'new') {
            if (!cur.iEdit) return PM.alert('只有創建人或管理員可以新建版本');
            return PM.form({title: '新建詢價版本', width: 560, url: api + '?act=iv_new', extra: {inq_id: cur.i},
                fields: [{name: 'reason', label: '變更原因', type: 'textarea', rows: 3, required: true, placeholder: '例如：設計變更，鋼筋規格由 T16 改為 T20'}],
                okText: '新建', onOk: function(res){ cur.iv = res.id; PM.reload(iv); PM.reload(il); }});
        }
        var r = PM.selected(iv); if (!r) return;
        if (a === 'xls') return window.open(api + '?act=i_export&ver_id=' + r.id);
        if (!cur.iEdit) return PM.alert('只有創建人或管理員可以修改');
        if (a === 'edit') {
            $.getJSON(api, {act: 'vd_list', ver_id: r.id}, function(d){
                var ao = [{value: '0', text: '（未選定）'}];
                $.each(d.rows || [], function(i, x){ ao.push({value: String(x.id), text: x.party_name + (x.status === 'replied' ? '（' + money(x.total).replace(/<[^>]+>/g, '') + '）' : '（' + x.status_text + '）')}); });
                PM.form({title: '修改版本 V' + r.ver, width: 600, url: api + '?act=iv_save', extra: {id: r.id}, data: r,
                    fields: [{name: 'ver_date', label: '詢價日期', type: 'date'}, {name: 'due_date', label: '回覆截止日期', type: 'date'},
                        {name: 'reason', label: '變更原因'}, {name: 'awarded_id', label: '選定單位', type: 'select', options: ao, hint: '比價後記錄選定的供應商 / 分包商'}],
                    onOk: function(){ PM.reload(iv); PM.reload(il); }});
            });
            return;
        }
        if (a === 'del') {
            PM.confirm('確定刪除版本 V' + r.ver + ' 及其項目和回覆嗎？', function(){ PM.post(api + '?act=iv_delete', {id: r.id}, function(){ cur.iv = 0; PM.reload(iv); PM.reload(il); }); });
        }
    });
    function canVd(){
        if (!cur.iv) { PM.alert('請先選擇版本'); return false; }
        if (!cur.iEdit) { PM.alert('只有創建人或管理員可以修改'); return false; }
        if (!cur.iLatest) { PM.alert('舊版本不能修改，請選最新版本或新建版本'); return false; }
        return true;
    }
    function afterVd(){ PM.reload(vd); PM.reload(iv); PM.reload(il); loadCmp(); }
    function addVendors(){
        if (!canVd()) return;
        if (!O.parties.length) return PM.alert('項目帳本中還沒有供應商或分包商，請先到「項目帳本」的臺帳中新增');
        var have = {};
        $.each($(vd).datagrid('getRows'), function(i, r){ have[r.party_id] = 1; });
        var picked = {};
        PM.form({title: '加入供應商 / 分包商', width: 560, url: api + '?act=vd_add', extra: {ver_id: cur.iv},
            fields: [{name: 'party_ids', label: '單位', type: 'custom', required: true, render: function($el){
                var $box = $('<div style="max-height:320px;overflow:auto;border:1px solid #ddd;padding:6px;"/>').appendTo($el);
                $.each([['supplier', '供應商'], ['sub', '分包商']], function(i, k){
                    $('<div style="font-weight:bold;margin:4px 0;"/>').text(k[1]).appendTo($box);
                    $.each(O.parties, function(j, p){
                        if (p.kind !== k[0]) return;
                        var $l = $('<label style="display:block;font-weight:normal;"/>').appendTo($box);
                        var $c = $('<input type="checkbox" style="margin:0 4px 0 0;"/>').val(p.id).appendTo($l);
                        $l.append(document.createTextNode(p.name + (have[p.id] ? '（已加入）' : '')));
                        if (have[p.id]) $c.prop('disabled', true);
                        $c.change(function(){ if (this.checked) picked[p.id] = 1; else delete picked[p.id]; });
                    });
                });
            }, getValue: function(){ return $.map(picked, function(v, k){ return k; }).join(','); }}],
            okText: '加入', onOk: function(res){ if (res && res.msg) PM.tip(res.msg); afterVd(); }});
    }
    function reply(r){
        if (!canVd()) return;
        $.getJSON(api, {act: 'compare', ver_id: cur.iv}, function(c){
            if (!c || !c.ok) return PM.alert(c && c.msg ? c.msg : '讀取失敗');
            var pr = c.prices[r.id] || {}, $rt;
            PM.form({title: '錄入回覆 - ' + r.party_name, width: 860, url: api + '?act=vd_reply', extra: {id: r.id}, data: $.extend({}, r, {status: r.status === 'pending' ? 'replied' : r.status, reply_date: r.reply_date || today()}),
                fields: [
                    {name: 'status', label: '狀態', type: 'select', options: $.map(O.vd_status, function(t, v){ return {value: v, text: t}; })},
                    {name: 'reply_date', label: '回覆日期', type: 'date'},
                    {name: 'rates', label: '回覆單價', type: 'custom', render: function($el){
                        var h = '<div style="max-height:300px;overflow:auto;"><table class="pm-detail" style="width:100%;"><tr><th>編號</th><th>項目描述</th><th>單位</th><th>數量</th><th style="width:110px;">單價(MOP)</th><th style="width:110px;">合價(MOP)</th></tr>';
                        $.each(c.items, function(i, it){
                            var v = pr[it.id] !== undefined ? pr[it.id] : '';
                            h += '<tr><td>' + PM.esc(it.item_no) + '</td><td>' + PM.esc(it.description) + '</td><td style="text-align:center;">' + PM.esc(it.unit) + '</td><td style="text-align:right;">' + qty(it.qty)
                                + '</td><td><input type="text" class="pm-qt-rate" data-id="' + it.id + '" data-qty="' + it.qty + '" value="' + PM.esc(String(v)) + '" style="width:95px;text-align:right;"/></td><td class="pm-qt-amt" style="text-align:right;"></td></tr>';
                        });
                        if (!c.items.length) h += '<tr><td colspan="6" style="color:#999;">本版本還沒有詢價項目</td></tr>';
                        h += '<tr><td colspan="5" style="text-align:right;"><b>合計</b></td><td class="pm-qt-sum" style="text-align:right;font-weight:bold;"></td></tr></table></div><div class="pm-form-hint">空白表示該項未報價</div>';
                        $rt = $(h).appendTo($el);
                        var calc = function(){
                            var s = 0;
                            $rt.find('.pm-qt-rate').each(function(){
                                var x = parseFloat(($(this).val() || '').replace(/,/g, '')), a = isNaN(x) ? null : Math.round(x * parseFloat($(this).data('qty')) * 100) / 100;
                                $(this).closest('tr').find('.pm-qt-amt').html(a === null ? '' : money(a)); if (a !== null) s += a;
                            });
                            $rt.find('.pm-qt-sum').html(money(Math.round(s * 100) / 100));
                        };
                        $rt.on('input', '.pm-qt-rate', calc); calc();
                    }, getValue: function(){
                        var o = {}; $rt.find('.pm-qt-rate').each(function(){ if ($.trim($(this).val()) !== '') o[$(this).data('id')] = $.trim($(this).val()); });
                        return JSON.stringify(o);
                    }},
                    {name: 'att', label: '報價附件', type: 'files', files: r.files},
                    {name: 'remarks', label: '備註', placeholder: '交貨期、有效期、付款條件等'}
                ],
                onOk: afterVd});
        });
    }
    $(U + '_vd_tb').on('click', 'a[data-vd]', function(){
        var a = $(this).data('vd');
        if (a === 'add') return addVendors();
        var r = PM.selected(vd); if (!r) return;
        if (a === 'reply') return reply(r);
        if (a === 'del' && canVd()) PM.confirm('確定移除「' + r.party_name + '」及其回覆嗎？', function(){ PM.post(api + '?act=vd_delete', {id: r.id}, afterVd); });
    });
    function loadCmp(){
        var $c = $(U + '_cmp');
        if (!cur.iv) return $c.html('<div class="pm-note">請先選擇詢價版本</div>');
        $.getJSON(api, {act: 'compare', ver_id: cur.iv}, function(d){
            if (!d || !d.ok) return $c.text(d && d.msg ? d.msg : '讀取失敗');
            if (!d.items.length || !d.vendors.length) return $c.html('<div class="pm-note">需要先錄入詢價項目並加入詢價單位</div>');
            var low = 'background:#d9f2d9;font-weight:bold;';
            var h = '<table class="pm-detail" style="width:100%;"><tr><th rowspan="2">編號</th><th rowspan="2">項目描述</th><th rowspan="2">單位</th><th rowspan="2">數量</th>';
            $.each(d.vendors, function(i, v){ h += '<th colspan="2">' + PM.esc(v.party_name) + (v.id == d.awarded_id ? '<br/><span style="color:#188038">（選定）</span>' : '') + '<br/><small style="color:' + stColor(v.status) + '">' + PM.esc(O.vd_status[v.status] || '') + '</small></th>'; });
            h += '</tr><tr>';
            $.each(d.vendors, function(){ h += '<th>單價</th><th>合價</th>'; });
            h += '</tr>';
            $.each(d.items, function(i, it){
                h += '<tr><td>' + PM.esc(it.item_no) + '</td><td>' + PM.esc(it.description) + '</td><td style="text-align:center;">' + PM.esc(it.unit) + '</td><td style="text-align:right;">' + qty(it.qty) + '</td>';
                $.each(d.vendors, function(j, v){
                    var p = (d.prices[v.id] || {})[it.id];
                    if (p === undefined) { h += '<td></td><td></td>'; return; }
                    var s = d.low[it.id] !== null && d.low[it.id] !== undefined && v.status === 'replied' && parseFloat(p) === parseFloat(d.low[it.id]) ? low : '';
                    h += '<td style="text-align:right;' + s + '">' + money(p) + '</td><td style="text-align:right;' + s + '">' + money(Math.round(p * it.qty * 100) / 100) + '</td>';
                });
                h += '</tr>';
            });
            h += '<tr><td colspan="4" style="text-align:right;"><b>總價</b></td>';
            $.each(d.vendors, function(j, v){
                var s = d.best_total !== null && v.status === 'replied' && parseFloat(v.total) === parseFloat(d.best_total) ? low : 'font-weight:bold;';
                h += '<td colspan="2" style="text-align:right;' + s + '">' + money(v.total) + (v.priced < d.items.length ? '<br/><small style="color:#d93025">缺 ' + (d.items.length - v.priced) + ' 項</small>' : '') + '</td>';
            });
            h += '</tr></table><div class="pm-form-hint" style="margin-top:6px;">綠色為各項最低單價及最低總價（只比較「已回覆」且全部項目都有報價的單位）。選定單位請在「修改版本 / 選定單位」中設置。</div>';
            $c.html(h);
        });
    }
    $(U + '_itabs').tabs({onSelect: function(t, i){ if (i === 2) loadCmp(); }});

    $.getJSON(api, {act: 'opts'}, function(o){
        if (!o || !o.ok) return PM.alert(o && o.msg ? o.msg : '讀取失敗');
        O = o;
        $(U + '_tabs .pm-qt-proj').each(function(){ var $s = $(this); $.each(o.projects, function(i, p){ $('<option/>').val(p.id).text(projText(p)).appendTo($s); }); });
        $.each(o.customers, function(i, c){ $('<option/>').val(c.id).text(c.name).appendTo($(U + '_ql_tb .pm-qt-cust')); });
        $.each(o.status, function(k, t){ $('<option/>').val(k).text(t).appendTo($(U + '_ql_tb .pm-qt-st')); });
    });
});
</script>
