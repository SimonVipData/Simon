<?php
/** 項目帳本：項目總覽與預算、收入帳、支出帳、供應商 / 分包商 / 業主臺帳 */
$lgTabs = array('in' => '收入帳', 'out' => '支出帳');
$ptTabs = array('supplier' => '供應商臺帳', 'sub' => '分包商臺帳', 'oo' => '業主 / 其他單位');
?>
<div class="easyui-layout" fit="true" border="false">
<div region="north" border="false" style="height:36px;overflow:hidden;">
    <div class="search-div" style="padding:5px 8px;">
        <label style="display:inline;">項目：</label><select id="<?php echo $uid; ?>_proj" style="width:280px;"><option value="">全部項目</option></select>
        <span style="color:#888;margin-left:12px;">選擇項目後，各帳頁只顯示該項目的記錄；臺帳中的合同額、已付、已收按所選項目統計（未選則為全部可見項目合計）</span>
    </div>
</div>
<div region="center" border="false">
<div class="easyui-tabs" fit="true" border="false" id="<?php echo $uid; ?>_tabs">
<div title="項目總覽">
    <div id="<?php echo $uid; ?>_ov_tb" class="search-div"><div class="search-toolbar"><span style="float:left;">
        <?php if (is_admin()): ?><a class="easyui-linkbutton" icon="icon-edit" plain="true" data-ov="budget">設置總預算</a><?php endif; ?>
        <a class="easyui-linkbutton" icon="icon-search" plain="true" data-ov="in">查看收入帳</a>
        <a class="easyui-linkbutton" icon="icon-search" plain="true" data-ov="out">查看支出帳</a>
        <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-ov="reload">刷新</a>
    </span><span style="float:right;color:#888;line-height:28px;padding-right:8px;">結餘 = 收入 - 支出；預算餘額 = 總預算 - 支出；預算使用率 = 支出 / 總預算<?php echo is_admin() ? '' : '；總預算由管理員設置'; ?></span></div></div>
    <table id="<?php echo $uid; ?>_ov_dg" toolbar="#<?php echo $uid; ?>_ov_tb"></table>
</div>
<?php foreach ($lgTabs as $k => $t): ?>
<div title="<?php echo $t; ?>">
    <div id="<?php echo $uid . '_' . $k; ?>_tb" class="search-div">
        <form onsubmit="return datagridSearch(this,'<?php echo $uid . '_' . $k; ?>_dg');">
            <div class="search-content">
                <span><label>關鍵字：</label><input type="text" name="keyword" style="width:150px;" placeholder="摘要 / 分類 / 經手人 / 單位"/></span>
                <span><label>往來單位：</label><select name="party_id" class="pm-lg-party" style="width:170px;"><option value="">全部</option></select></span>
                <span><label>方式：</label><select name="method" style="width:100px;"><option value="">全部</option><option value="account">帳戶轉帳</option><option value="cash">現金</option><option value="cheque">支票</option></select></span>
                <span><label>日期：</label><input type="date" name="date_from" style="width:135px;"/> -- <input type="date" name="date_to" style="width:135px;"/></span>
            </div>
            <div class="search-toolbar">
                <span style="float:left;">
                    <a class="easyui-linkbutton" icon="icon-add" plain="true" data-lg="add" data-k="<?php echo $k; ?>">新增<?php echo $k === 'in' ? '收入' : '支出'; ?></a>
                    <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-lg="edit" data-k="<?php echo $k; ?>">修改</a>
                    <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-lg="del" data-k="<?php echo $k; ?>">刪除</a>
                    <a class="easyui-linkbutton" icon="icon-save" plain="true" data-lg="xls" data-k="<?php echo $k; ?>">導出xls</a>
                    <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-lg="reload" data-k="<?php echo $k; ?>">刷新</a>
                </span>
                <span style="float:right;"><button class="btn btn-primary btn-small" type="submit">查詢</button>&nbsp;<button class="btn btn-small clear" type="button">清空</button></span>
            </div>
        </form>
    </div>
    <table id="<?php echo $uid . '_' . $k; ?>_dg" toolbar="#<?php echo $uid . '_' . $k; ?>_tb"></table>
</div>
<?php endforeach; ?>
<?php foreach ($ptTabs as $k => $t): ?>
<div title="<?php echo $t; ?>">
    <div id="<?php echo $uid . '_p' . $k; ?>_tb" class="search-div">
        <form onsubmit="return datagridSearch(this,'<?php echo $uid . '_p' . $k; ?>_dg');">
            <div class="search-content">
                <span><label>關鍵字：</label><input type="text" name="keyword" style="width:160px;" placeholder="名稱 / 聯繫人 / 電話"/></span>
                <span><label><input type="checkbox" name="used" value="1" style="margin:0 4px 0 0;"/>只顯示所選項目有往來的單位</label></span>
            </div>
            <div class="search-toolbar">
                <span style="float:left;">
                    <a class="easyui-linkbutton" icon="icon-add" plain="true" data-pt="add" data-k="<?php echo $k; ?>">新增單位</a>
                    <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-pt="edit" data-k="<?php echo $k; ?>">修改</a>
                    <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-pt="del" data-k="<?php echo $k; ?>">刪除</a>
                    <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-pt="contract" data-k="<?php echo $k; ?>">設置項目合同額</a>
                    <a class="easyui-linkbutton" icon="icon-search" plain="true" data-pt="out" data-k="<?php echo $k; ?>">查看支出記錄</a>
                    <a class="easyui-linkbutton" icon="icon-search" plain="true" data-pt="in" data-k="<?php echo $k; ?>">查看收入記錄</a>
                    <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-pt="reload" data-k="<?php echo $k; ?>">刷新</a>
                </span>
                <span style="float:right;"><button class="btn btn-primary btn-small" type="submit">查詢</button>&nbsp;<button class="btn btn-small clear" type="button">清空</button></span>
            </div>
        </form>
    </div>
    <table id="<?php echo $uid . '_p' . $k; ?>_dg" toolbar="#<?php echo $uid . '_p' . $k; ?>_tb"></table>
</div>
<?php endforeach; ?>
</div>
</div>
</div>
<script type="text/javascript">
$(function(){
    var U = '#<?php echo $uid; ?>', api = 'api/ledger.php', O = null, $proj = $(U + '_proj');
    var kindNames = {supplier: '供應商', sub: '分包商', owner: '業主', other: '其他'}, methodNames = {account: '帳戶轉帳', cash: '現金', cheque: '支票'};
    function money(v){
        if (v === null || v === undefined || v === '') return '';
        var n = parseFloat(v); if (isNaN(n)) return PM.esc(v);
        var s = Math.abs(n).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        return (n < 0 ? '<span style="color:#d93025">-' + s + '</span>' : s);
    }
    function today(){ var d = new Date(), z = function(n){ return (n < 10 ? '0' : '') + n; }; return d.getFullYear() + '-' + z(d.getMonth() + 1) + '-' + z(d.getDate()); }
    function projText(p){ return (p.code ? p.code + ' ' : '') + p.name; }
    function pid(){ return $proj.val() || ''; }
    function opts(cb) {
        $.getJSON(api, {act: 'opts'}, function(o){ if (o && o.ok) { O = o; cb(o); } else PM.alert(o && o.msg ? o.msg : '讀取失敗'); });
    }
    function fillParties() {
        $(U + '_tabs .pm-lg-party').each(function(){
            var $s = $(this), v = $s.val();
            $s.find('option:gt(0)').remove();
            $.each(O.parties, function(i, p){ $('<option/>').val(p.id).text('[' + kindNames[p.kind] + '] ' + p.name).appendTo($s); });
            $s.val(v || '');
        });
    }
    opts(function(o){
        $.each(o.projects, function(i, p){ $('<option/>').val(p.id).text(projText(p)).appendTo($proj); });
        fillParties();
    });
    // 項目總覽
    var ov = U + '_ov_dg';
    PM.grid(ov, {url: api + '?act=projects', pagination: false, showFooter: true, columns: [[
        {field: 'code', title: '項目編號', width: 150},
        {field: 'name', title: '項目名稱', width: 200},
        {field: 'budget', title: '總預算(MOP)', width: 120, align: 'right', formatter: money},
        {field: 'income', title: '收入合計', width: 120, align: 'right', formatter: money},
        {field: 'expense', title: '支出合計', width: 120, align: 'right', formatter: money},
        {field: 'balance', title: '結餘', width: 120, align: 'right', formatter: money},
        {field: 'remain', title: '預算餘額', width: 120, align: 'right', formatter: money},
        {field: 'used', title: '預算使用率', width: 90, align: 'center', formatter: function(v){
            if (v === null || v === undefined) return '';
            return '<span style="color:' + (v > 100 ? '#d93025' : (v > 80 ? '#e37400' : '#188038')) + '">' + v + '%</span>';
        }},
        {field: 'cnt', title: '記錄數', width: 60, align: 'center'},
        {field: 'budget_remark', title: '預算備註', width: 180}
    ]], onDblClickRow: function(i, r){ go(r.id, 'out'); }});
    function go(id, k) {
        if (id) $proj.val(String(id)).change();
        $(U + '_tabs').tabs('select', k === 'in' ? 1 : 2);
    }
    $(U + '_tabs').on('click', 'a[data-ov]', function(){
        var a = $(this).data('ov');
        if (a === 'reload') return PM.reload(ov);
        var r = PM.selected(ov);
        if (!r) return;
        if (a === 'budget') {
            PM.form({title: '設置總預算 - ' + projText(r), width: 480, url: api + '?act=budget_save', extra: {project_id: r.id}, data: {budget: r.budget, remark: r.budget_remark},
                fields: [{name: 'budget', label: '總預算(MOP)', required: true}, {name: 'remark', label: '預算備註'}], onOk: function(){ PM.reload(ov); }});
        } else go(r.id, a);
    });
    // 收入帳 / 支出帳
    function lgGrid(k) {
        PM.grid(U + '_' + k + '_dg', {url: api + '?act=list', queryParams: {kind: k, project_id: pid()}, mustParamNames: 'kind,project_id', showFooter: true, columns: [[
            {field: 'tx_date', title: '日期', width: 90, align: 'center'},
            {field: 'project_name', title: '項目', width: 150, formatter: function(v, r){ return r.project_id ? PM.esc((r.project_code ? r.project_code + ' ' : '') + v) : ''; }},
            {field: 'amount', title: (k === 'in' ? '收入' : '支出') + '金額(MOP)', width: 120, align: 'right', formatter: money},
            {field: 'party_name', title: k === 'in' ? '付款單位' : '收款單位', width: 150, formatter: function(v, r){ return v ? PM.esc('[' + (kindNames[r.party_kind] || '') + '] ' + v) : ''; }},
            {field: 'category', title: '分類', width: 90, align: 'center'},
            {field: 'handler', title: '經手人', width: 80, align: 'center'},
            {field: 'method', title: '方式', width: 80, align: 'center', formatter: function(v, r){ return r.id ? PM.esc(methodNames[v] || v) : ''; }},
            {field: 'ref_no', title: '帳戶 / 支票號', width: 120},
            {field: 'summary', title: '摘要', width: 220},
            {field: 'files', title: '附件', width: 150, formatter: function(v, r){ return r.id ? PM.fileLinks(v) : ''; }},
            {field: 'creator_name', title: '登記人', width: 80, align: 'center'}
        ]], onDblClickRow: function(i, r){ edit(k, r); }});
    }
    lgGrid('in'); lgGrid('out');
    function edit(k, row) {
        if (row && !row.can_edit) return PM.alert('只有登記人或管理員可以修改');
        opts(function(o){
            fillParties();
            if (!o.projects.length) return PM.alert('您沒有所屬項目，不能登記收支');
            var data = row ? $.extend({}, row) : {project_id: pid() || o.projects[0].id, tx_date: today(), method: 'account', handler: o.me};
            var parties = [{value: '0', text: '（無）'}].concat($.map(o.parties, function(p){ return {value: String(p.id), text: '[' + kindNames[p.kind] + '] ' + p.name}; }));
            var list = function(id, vals){ return $('<datalist/>').attr('id', id).append($.map(vals, function(v){ return $('<option/>').val(v); })); };
            var did = 'dl' + (new Date().getTime());
            PM.form({title: (row ? '修改' : '新增') + (k === 'in' ? '收入' : '支出'), width: 620, url: api + '?act=save', extra: {id: row ? row.id : 0, kind: k}, data: data,
                fields: [
                    {name: 'project_id', label: '項目', type: 'select', required: true, options: $.map(o.projects, function(p){ return {value: String(p.id), text: projText(p)}; })},
                    {name: 'tx_date', label: '日期', type: 'date', required: true},
                    {name: 'amount', label: '金額(MOP)', required: true},
                    {name: 'party_id', label: k === 'in' ? '付款單位' : '收款單位', type: 'select', options: parties, hint: '供應商、分包商、業主等，在「臺帳」頁新增單位'},
                    {name: 'category', label: '分類', placeholder: k === 'in' ? '例如：工程進度款' : '例如：材料費、分包費、人工費'},
                    {name: 'handler', label: '經手人', required: true},
                    {name: 'method', label: '方式', type: 'select', required: true, options: [{value: 'account', text: '帳戶轉帳'}, {value: 'cash', text: '現金'}, {value: 'cheque', text: '支票'}]},
                    {name: 'ref_no', label: '帳戶 / 支票號', hint: '帳戶轉帳填帳戶號碼，支票須填支票號碼'},
                    {name: 'summary', label: '摘要', type: 'textarea', rows: 3},
                    {name: 'att', label: '附件', type: 'files', files: row ? row.files : []}
                ],
                onOk: function(){ PM.reload(U + '_' + k + '_dg'); PM.reload(ov); reloadParties(); }
            }).find('form').each(function(){
                var $f = $(this);
                $f.append(list(did + 'c', o.cats)).append(list(did + 'h', o.handlers));
                $f.find('[name=category]').attr('list', did + 'c');
                $f.find('[name=handler]').attr('list', did + 'h');
            });
        });
    }
    $(U + '_tabs').on('click', 'a[data-lg]', function(){
        var a = $(this).data('lg'), k = $(this).data('k'), dg = U + '_' + k + '_dg';
        if (a === 'reload') return PM.reload(dg);
        if (a === 'add') return edit(k, null);
        if (a === 'xls') {
            var p = $.extend({}, $(dg).datagrid('options').queryParams, {act: 'export', kind: k, project_id: pid()});
            return window.open(api + '?' + $.param(p));
        }
        var r = PM.selected(dg);
        if (!r) return;
        if (a === 'edit') return edit(k, r);
        if (a === 'del') {
            if (!r.can_edit) return PM.alert('只有登記人或管理員可以刪除');
            PM.confirm('確定刪除這條記錄嗎？', function(){ PM.post(api + '?act=delete', {id: r.id}, function(){ PM.reload(dg); PM.reload(ov); reloadParties(); }); });
        }
    });
    // 往來單位臺帳
    var ptKinds = ['supplier', 'sub', 'oo'];
    function ptGrid(k) {
        PM.grid(U + '_p' + k + '_dg', {url: api + '?act=parties', queryParams: {kind: k, project_id: pid()}, mustParamNames: 'kind,project_id', showFooter: true, columns: [[
            {field: 'name', title: '單位名稱', width: 180},
            {field: 'kind', title: '類別', width: 60, align: 'center', formatter: function(v){ return PM.esc(kindNames[v] || ''); }},
            {field: 'contact', title: '聯繫人', width: 80},
            {field: 'phone', title: '電話', width: 100},
            {field: 'bank', title: '銀行帳戶', width: 140},
            {field: 'contract', title: '合同額', width: 110, align: 'right', formatter: money},
            {field: 'paid', title: '已付(支出)', width: 110, align: 'right', formatter: money},
            {field: 'unpaid', title: '未付', width: 110, align: 'right', formatter: money},
            {field: 'received', title: '已收(收入)', width: 110, align: 'right', formatter: money},
            {field: 'cnt', title: '記錄數', width: 60, align: 'center'},
            {field: 'remarks', title: '備註', width: 160}
        ]], onDblClickRow: function(i, r){ partyEdit(k, r); }});
    }
    $.each(ptKinds, function(i, k){ ptGrid(k); });
    function reloadParties(){ $.each(ptKinds, function(i, k){ PM.reload(U + '_p' + k + '_dg'); }); }
    function partyEdit(k, row) {
        if (row && !row.can_edit) return PM.alert('只有創建人或管理員可以修改');
        var kinds = k === 'oo' ? [{value: 'owner', text: '業主'}, {value: 'other', text: '其他'}] : [{value: k, text: kindNames[k]}];
        PM.form({title: (row ? '修改' : '新增') + '單位', width: 560, url: api + '?act=party_save', extra: {id: row ? row.id : 0}, data: row || {kind: kinds[0].value},
            fields: [
                {name: 'kind', label: '類別', type: 'select', options: kinds, required: true},
                {name: 'name', label: '單位名稱', required: true},
                {name: 'contact', label: '聯繫人'}, {name: 'phone', label: '電話'},
                {name: 'bank', label: '銀行帳戶'},
                {name: 'remarks', label: '備註', type: 'textarea', rows: 3}
            ],
            onOk: function(){ reloadParties(); opts(fillParties); }});
    }
    $(U + '_tabs').on('click', 'a[data-pt]', function(){
        var a = $(this).data('pt'), k = $(this).data('k'), dg = U + '_p' + k + '_dg';
        if (a === 'reload') return PM.reload(dg);
        if (a === 'add') return partyEdit(k, null);
        var r = PM.selected(dg);
        if (!r) return;
        if (a === 'edit') return partyEdit(k, r);
        if (a === 'del') {
            if (!r.can_edit) return PM.alert('只有創建人或管理員可以刪除');
            return PM.confirm('確定刪除「' + r.name + '」嗎？', function(){ PM.post(api + '?act=party_delete', {id: r.id}, function(){ reloadParties(); opts(fillParties); }); });
        }
        if (a === 'contract') {
            if (!pid()) return PM.alert('請先在頂部選擇項目');
            return PM.form({title: '設置項目合同額 - ' + r.name, width: 520, url: api + '?act=contract_save', extra: {project_id: pid(), party_id: r.id},
                data: {contract: r.contract, remark: r.contract_remark},
                fields: [{name: 'proj', label: '項目', type: 'static', value: $proj.find('option:selected').text()},
                    {name: 'contract', label: '合同額(MOP)', required: true}, {name: 'remark', label: '備註'}],
                onOk: function(){ PM.reload(dg); }});
        }
        if (a === 'in' || a === 'out') {
            var $f = $(U + '_' + a + '_tb form');
            $f.find('[name=party_id]').val(String(r.id));
            $(U + '_tabs').tabs('select', a === 'in' ? 1 : 2);
            datagridSearch($f[0], '<?php echo $uid; ?>_' + a + '_dg');
        }
    });
    $proj.change(function(){
        var p = pid();
        $.each(['in', 'out'].concat($.map(ptKinds, function(k){ return 'p' + k; })), function(i, k){
            var dg = U + '_' + k + '_dg';
            $(dg).datagrid('options').queryParams.project_id = p;
            $(dg).datagrid('load');
        });
    });
});
</script>
