<?php
/** 設備管理：設備資料；借用須設備管理人同意，使用人歸還後須設備管理人確認才閉合 */
?>
<div class="easyui-tabs" fit="true" border="false" id="<?php echo $uid; ?>_tabs">
<div title="設備列表">
<div id="<?php echo $uid; ?>_tb" class="search-div">
    <form onsubmit="return datagridSearch(this,'<?php echo $uid; ?>_dg');">
        <div class="search-content">
            <span><label>關鍵字：</label><input type="text" name="keyword" style="width:180px;" placeholder="編號 / 名稱 / 型號 / 證書號"/></span>
            <span><label>存放位置：</label><input type="text" name="location" style="width:130px;"/></span>
            <span><label>證書：</label><select name="cert" style="width:120px;"><option value="">全部</option><option value="soon">30 天內到期</option><option value="expired">已過期</option><option value="none">未填有效期</option></select></span>
            <span><label>狀態：</label><select name="state" style="width:100px;"><option value="">全部</option><option value="avail">有可借</option><option value="out">有借出</option></select></span>
        </div>
        <div class="search-toolbar">
            <span style="float:left;">
                <a class="easyui-linkbutton" icon="icon-ok" plain="true" data-e="apply">申請借用</a>
                <a class="easyui-linkbutton" icon="icon-search" plain="true" data-e="view">查看</a>
                <a class="easyui-linkbutton" icon="icon-add" plain="true" data-e="add" style="display:none;">新增設備</a>
                <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-e="edit" style="display:none;">修改</a>
                <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-e="del" style="display:none;">刪除</a>
                <a class="easyui-linkbutton" icon="icon-print" plain="true" data-e="export">導出 xls</a>
                <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-e="reload">刷新</a>
                <span class="pm-eq-mgrs" style="color:#888;margin-left:8px;"></span>
            </span>
            <span style="float:right;"><button class="btn btn-primary btn-small" type="submit">查詢</button>&nbsp;<button class="btn btn-small clear" type="button">清空</button></span>
        </div>
    </form>
</div>
<table id="<?php echo $uid; ?>_dg" toolbar="#<?php echo $uid; ?>_tb"></table>
</div>
<div title="借用記錄">
<div id="<?php echo $uid; ?>_ltb" class="search-div">
    <form onsubmit="return datagridSearch(this,'<?php echo $uid; ?>_ldg');">
        <div class="search-content">
            <span><label>範圍：</label><select name="scope" id="<?php echo $uid; ?>_scope" style="width:120px;"><option value="">全部記錄</option><option value="mine">我的借用</option><option value="todo" class="pm-eq-mgr-opt">待我處理</option></select></span>
            <span><label>狀態：</label><select name="status" style="width:120px;"><option value="">全部</option><option value="open">未閉合</option><option value="0">待審批</option><option value="1">已借出</option><option value="3">歸還待確認</option><option value="4">已歸還</option><option value="2">已拒絕</option><option value="5">已取消</option></select></span>
            <span><label>關鍵字：</label><input type="text" name="keyword" style="width:160px;" placeholder="設備 / 用途 / 申請人"/></span>
            <span><label>申請時間：</label><input type="date" name="apply_from" style="width:135px;"/> -- <input type="date" name="apply_to" style="width:135px;"/></span>
            <input type="hidden" name="equip_id" value=""/>
        </div>
        <div class="search-toolbar">
            <span style="float:left;">
                <a class="easyui-linkbutton" icon="icon-ok" plain="true" data-l="approve">審批（同意 / 拒絕）</a>
                <a class="easyui-linkbutton" icon="icon-undo" plain="true" data-l="return">歸還</a>
                <a class="easyui-linkbutton" icon="icon-ok" plain="true" data-l="confirm">確認歸還</a>
                <a class="easyui-linkbutton" icon="icon-cancel" plain="true" data-l="cancel">取消申請</a>
                <a class="easyui-linkbutton" icon="icon-search" plain="true" data-l="view">查看</a>
                <a class="easyui-linkbutton" icon="icon-print" plain="true" data-l="export">導出 xls</a>
                <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-l="reload">刷新</a>
            </span>
            <span style="float:right;"><button class="btn btn-primary btn-small" type="submit">查詢</button>&nbsp;<button class="btn btn-small clear" type="button">清空</button></span>
        </div>
    </form>
</div>
<table id="<?php echo $uid; ?>_ldg" toolbar="#<?php echo $uid; ?>_ltb"></table>
</div>
</div>
<script type="text/javascript">
$(function(){
    var U = '#<?php echo $uid; ?>', dg = U + '_dg', ldg = U + '_ldg', api = 'api/equip.php', O = {projects: [], locations: []};
    var stColor = {0: '#b26a00', 1: '#1565c0', 2: '#999', 3: '#b26a00', 4: '#1a7f37', 5: '#999'};
    function certFmt(v, row) {
        if (!v) return '';
        if (row.cert_state === 'expired') return '<span style="color:#fff;background:#d93025;padding:1px 4px;" title="已過期">' + PM.esc(v) + '</span>';
        if (row.cert_state === 'soon') return '<span style="background:#ffe08a;padding:1px 4px;" title="30 天內到期">' + PM.esc(v) + '</span>';
        return PM.esc(v);
    }
    function photoFmt(v) {
        return $.map(v || [], function(x, i){
            return i < 3 ? '<a href="api/file.php?id=' + x.id + '" target="_blank" title="' + PM.esc(x.name) + '"><img src="api/file.php?id=' + x.id + '" style="height:36px;max-width:60px;margin:1px;border:1px solid #ddd;"/></a>' : '';
        }).join('');
    }
    function fileFmt(v) { return $.map(v || [], function(x){ return '<a href="api/file.php?id=' + x.id + '" target="_blank">' + PM.esc(x.name) + '</a>'; }).join('<br/>'); }
    function stFmt(v, row) { return '<span style="color:' + (stColor[v] || '#333') + ';font-weight:bold;">' + PM.esc(row.status_text) + '</span>'; }
    function projText(p) { return (p.code ? p.code + ' ' : '') + p.name; }
    PM.grid(dg, {
        url: api + '?act=list', rownumbers: true, singleSelect: false,
        columns: [[
            {field: 'ck', checkbox: true},
            {field: 'code', title: '設備編號', width: 90},
            {field: 'name', title: '設備名稱', width: 130},
            {field: 'model', title: '型號', width: 110},
            {field: 'qty', title: '數量', width: 50, align: 'center'},
            {field: 'avail', title: '可借', width: 50, align: 'center', formatter: function(v){ return v > 0 ? '<b style="color:#1a7f37">' + v + '</b>' : '<span style="color:#d93025">0</span>'; }},
            {field: 'location', title: '存放位置', width: 120},
            {field: 'cert_no', title: '校驗證書號', width: 115},
            {field: 'cert_expiry', title: '證書有效期', width: 100, align: 'center', formatter: certFmt},
            {field: 'files_cert', title: '證書附件', width: 120, formatter: fileFmt},
            {field: 'files_photo', title: '實物圖片', width: 130, formatter: photoFmt},
            {field: 'last_user', title: '最後使用人', width: 90, align: 'center'},
            {field: 'last_out_at', title: '借出日期時間', width: 135, align: 'center'},
            {field: 'last_back_at', title: '歸還日期時間', width: 135, align: 'center', formatter: function(v, row){ return v ? PM.esc(v) : (row.last_loan_id > 0 ? '<span style="color:#d93025">未歸還</span>' : ''); }},
            {field: 'pending_n', title: '待審批', width: 55, align: 'center', formatter: function(v){ return v > 0 ? '<b style="color:#b26a00">' + v + '</b>' : ''; }},
            {field: 'remark', title: '備註', width: 140}
        ]],
        onDblClickRow: function(i, row){ view(row); }
    });
    PM.grid(ldg, {
        url: api + '?act=loans', rownumbers: true,
        columns: [[
            {field: 'id', title: '申請號', width: 55, align: 'center'},
            {field: 'status', title: '狀態', width: 85, align: 'center', formatter: stFmt},
            {field: 'equip_name', title: '設備', width: 150, formatter: function(v, row){ return PM.esc((row.equip_code ? row.equip_code + ' ' : '') + v + (row.equip_model ? '（' + row.equip_model + '）' : '')); }},
            {field: 'qty', title: '數量', width: 45, align: 'center'},
            {field: 'user_name', title: '使用人', width: 75, align: 'center'},
            {field: 'project_name', title: '關聯工程', width: 120, formatter: function(v, row){ return v ? PM.esc((row.project_code ? row.project_code + ' ' : '') + v) : ''; }},
            {field: 'purpose', title: '用途', width: 140},
            {field: 'plan_back', title: '預計歸還', width: 85, align: 'center'},
            {field: 'apply_at', title: '申請時間', width: 135, align: 'center'},
            {field: 'approve_user', title: '審批人', width: 85, align: 'center'},
            {field: 'out_at', title: '借出日期時間', width: 135, align: 'center'},
            {field: 'return_at', title: '申請歸還時間', width: 135, align: 'center'},
            {field: 'confirm_user', title: '確認人', width: 85, align: 'center'},
            {field: 'back_at', title: '歸還日期時間', width: 135, align: 'center'},
            {field: 'approve_note', title: '審批意見', width: 120, formatter: function(v, row){ return PM.esc([v, row.confirm_note].filter(function(x){ return x; }).join('；')); }}
        ]],
        onDblClickRow: function(i, row){ viewLoan(row); }
    });
    function loadOpts(cb) {
        $.getJSON(api, {act: 'opts'}, function(o){
            if (!o || !o.ok) return PM.alert(o && o.msg ? o.msg : '讀取失敗');
            O = o;
            $(U + '_tb [data-e=add],' + U + '_tb [data-e=edit],' + U + '_tb [data-e=del]').toggle(!!o.can_edit);
            $(U + '_ltb [data-l=approve],' + U + '_ltb [data-l=confirm]').toggle(!!o.is_mgr);
            if (!o.is_mgr) $(U + '_scope .pm-eq-mgr-opt').remove();
            $(U + '_tb .pm-eq-mgrs').text(o.managers.length ? '設備管理人：' + o.managers.join('、') : '尚未設定設備管理人');
            if (cb) cb();
        });
    }
    loadOpts();
    PM.post(api + '?act=seen', {}, function(){ PM.ping(); });
    function edit(row) {
        row = row || {qty: 1};
        PM.form({title: row.id ? '修改設備' : '新增設備', width: 600, url: api + '?act=save', data: row, extra: {id: row.id || 0},
            fields: [
                {name: 'code', label: '設備編號'},
                {name: 'name', label: '設備名稱', required: true},
                {name: 'model', label: '型號'},
                {name: 'qty', label: '數量', type: 'number', required: true},
                {name: 'location', label: '存放位置', type: 'custom', render: function($el, d){
                    var $in = $('<input type="text" class="pm-eq-loc" autocomplete="off" list="' + U.substr(1) + '_locs"/>').val(d.location || '').appendTo($el);
                    var $dl = $('<datalist/>').attr('id', U.substr(1) + '_locs').appendTo($el);
                    $.each(O.locations || [], function(i, x){ $('<option/>').val(x).appendTo($dl); });
                }, getValue: function(){ return $.trim($('.pm-eq-loc:last').val()); }},
                {name: 'cert_no', label: '校驗證書號'},
                {name: 'cert_expiry', label: '證書有效期', type: 'date', hint: '30 天內到期顯示黃色，已過期顯示紅色'},
                {name: 'cert', label: '證書附件', type: 'files', files: row.files_cert},
                {name: 'photo', label: '實物圖片', type: 'files', files: row.files_photo, hint: 'JPG / PNG / GIF，可多張'},
                {name: 'remark', label: '備註', type: 'textarea', rows: 3}
            ],
            onOk: function(){ PM.reload(dg); loadOpts(); }});
    }
    function view(row) {
        var $d = PM.detail('設備資料', [
            {name: 'code', label: '設備編號'}, {name: 'name', label: '設備名稱'}, {name: 'model', label: '型號'},
            {name: 'qty', label: '數量', html: function(r){ return r.qty + '（可借 ' + r.avail + '，借出 ' + r.out_qty + '）'; }},
            {name: 'location', label: '存放位置'}, {name: 'cert_no', label: '校驗證書號'},
            {name: 'cert_expiry', label: '證書有效期', html: function(r){ return certFmt(r.cert_expiry, r); }},
            {name: 'cert', label: '證書附件', type: 'files', files: row.files_cert},
            {name: 'photo', label: '實物圖片', html: function(r){
                return $.map(r.files_photo || [], function(x){ return '<a href="api/file.php?id=' + x.id + '" target="_blank"><img src="api/file.php?id=' + x.id + '" style="max-height:160px;max-width:200px;margin:2px;border:1px solid #ddd;"/></a>'; }).join('') || '無';
            }},
            {name: 'last_user', label: '最後使用人'}, {name: 'last_out_at', label: '借出日期時間'}, {name: 'last_back_at', label: '歸還日期時間'},
            {name: 'remark', label: '備註'}
        ], row);
        return $d;
    }
    function apply(row) {
        if (!O.managers.length) return PM.alert('系統尚未設定設備管理人，請聯繫管理員到「控制面板 → 設備管理人」設定');
        if (row.avail < 1) return PM.alert('該設備目前沒有可借數量');
        var warn = row.cert_state === 'expired' ? '注意：該設備校驗證書已過期（' + row.cert_expiry + '）' : (row.cert_state === 'soon' ? '注意：該設備校驗證書將於 ' + row.cert_expiry + ' 到期' : '');
        PM.form({title: '申請借用：' + (row.code ? row.code + ' ' : '') + row.name, width: 560, url: api + '?act=apply', extra: {equip_id: row.id},
            data: {qty: 1, info: (row.model ? '型號：' + row.model + '　' : '') + '可借 ' + row.avail + ' 件' + (row.location ? '　存放：' + row.location : '')},
            fields: [
                {name: 'info', label: '設備', type: 'static', hint: warn},
                {name: 'qty', label: '借用數量', type: 'number', required: true},
                {name: 'purpose', label: '用途', type: 'textarea', rows: 3, required: true},
                {name: 'project_id', label: '關聯工程', type: 'select', options: [{value: 0, text: '（不關聯）'}].concat($.map(O.projects, function(p){ return {value: p.id, text: projText(p)}; }))},
                {name: 'plan_back', label: '預計歸還日期', type: 'date'}
            ], okText: '提交申請',
            onOk: function(){ PM.reload(dg); PM.reload(ldg); PM.ping(); }});
    }
    function selected(g) {
        var r = $(g).datagrid('getSelected');
        if (!r) PM.alert('請先選擇一條記錄');
        return r;
    }
    $(U + '_tb').on('click', 'a[data-e]', function(){
        var a = $(this).data('e'), rows;
        if (a === 'reload') { loadOpts(); return PM.reload(dg); }
        if (a === 'add') return edit(null);
        if (a === 'export') return window.open(api + '?act=export&' + $(U + '_tb form').serialize());
        if (a === 'del') {
            rows = $(dg).datagrid('getSelections');
            if (!rows.length) return PM.alert('請先勾選設備');
            return $.messager.confirm('確認', '確定刪除所選 ' + rows.length + ' 個設備？其借用記錄和附件會一併刪除。', function(y){
                if (y) PM.post(api + '?act=delete', {ids: $.map(rows, function(r){ return r.id; }).join(',')}, function(){ PM.reload(dg); PM.reload(ldg); });
            });
        }
        rows = $(dg).datagrid('getSelections');
        if (rows.length !== 1) return PM.alert('請選擇一個設備');
        if (a === 'edit') return edit(rows[0]);
        if (a === 'view') return view(rows[0]);
        if (a === 'apply') return apply(rows[0]);
    });
    function viewLoan(row) {
        PM.detail('借用記錄 #' + row.id, [
            {name: 'status_text', label: '狀態'}, {name: 'equip_name', label: '設備', html: function(r){ return PM.esc((r.equip_code ? r.equip_code + ' ' : '') + r.equip_name + (r.equip_model ? '（' + r.equip_model + '）' : '')); }},
            {name: 'equip_location', label: '存放位置'}, {name: 'qty', label: '數量'}, {name: 'user_name', label: '使用人'},
            {name: 'project_name', label: '關聯工程'}, {name: 'purpose', label: '用途'}, {name: 'plan_back', label: '預計歸還日期'},
            {name: 'apply_at', label: '申請時間'}, {name: 'approve_user', label: '審批人'}, {name: 'approve_at', label: '審批時間'}, {name: 'approve_note', label: '審批意見'},
            {name: 'out_at', label: '借出日期時間'}, {name: 'return_at', label: '申請歸還時間'}, {name: 'return_note', label: '歸還說明'},
            {name: 'confirm_user', label: '確認人'}, {name: 'back_at', label: '歸還日期時間'}, {name: 'confirm_note', label: '確認意見'}
        ], row);
    }
    function after() { PM.reload(ldg); PM.reload(dg); PM.ping(); }
    function decide(row, title, url, okText, noText, info) {
        PM.form({title: title, width: 540, url: url, extra: {id: row.id}, data: {info: info},
            fields: [{name: 'info', label: '記錄', type: 'static'}, {name: 'note', label: '意見', type: 'textarea', rows: 3, hint: noText + '時必須填寫'}],
            buttons: [{text: okText, iconCls: 'icon-ok', extra: {agree: 1}}, {text: noText, iconCls: 'icon-no', extra: {agree: 0}}], onOk: after});
    }
    $(U + '_ltb').on('click', 'a[data-l]', function(){
        var a = $(this).data('l');
        if (a === 'reload') return PM.reload(ldg);
        if (a === 'export') return window.open(api + '?act=loan_export&' + $(U + '_ltb form').serialize());
        var row = selected(ldg);
        if (!row) return;
        var info = '#' + row.id + '　' + (row.equip_code ? row.equip_code + ' ' : '') + row.equip_name + ' × ' + row.qty + '　使用人：' + row.user_name;
        if (a === 'view') return viewLoan(row);
        if (a === 'approve') {
            if (!row.can_approve) return PM.alert('只能審批「待審批」的申請');
            return decide(row, '審批借用申請', api + '?act=approve', '同意借出', '拒絕', info + '　用途：' + row.purpose);
        }
        if (a === 'confirm') {
            if (!row.can_confirm) return PM.alert('只能確認「歸還待確認」的記錄');
            return decide(row, '確認歸還', api + '?act=confirm', '確認歸還', '退回（未收到設備）', info + (row.return_note ? '　歸還說明：' + row.return_note : ''));
        }
        if (a === 'return') {
            if (!row.can_return) return PM.alert('只能歸還自己「已借出」的設備');
            return PM.form({title: '歸還設備', width: 520, url: api + '?act=return', extra: {id: row.id}, data: {info: info}, okText: '歸還',
                fields: [{name: 'info', label: '記錄', type: 'static'}, {name: 'note', label: '歸還說明', type: 'textarea', rows: 3, hint: '提交後須設備管理人確認才完成歸還'}], onOk: after});
        }
        if (a === 'cancel') {
            if (!row.can_cancel) return PM.alert('只能取消自己「待審批」的申請');
            return $.messager.confirm('確認', '確定取消該借用申請？', function(y){ if (y) PM.post(api + '?act=cancel', {id: row.id}, after); });
        }
    });
});
</script>
