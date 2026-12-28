<?php
/** 工程實務 - 材料采購：下單人建立采購單並指定采購人，采購人更新狀態（已訂 / 途中 / 到貨），預計到貨日 = 下單日期 + 采購周期 */
?>
<div id="<?php echo $uid; ?>_tb" class="search-div">
    <form onsubmit="return datagridSearch(this,'<?php echo $uid; ?>_dg');">
        <div class="search-content">
            <span><label>範圍：</label><select name="scope" style="width:110px;"><option value="">全部</option><option value="buy">我負責采購</option><option value="mine">我下單的</option></select></span>
            <span><label>項目：</label><select name="project_id" class="pm-po-proj" style="width:180px;"><option value="">全部項目</option></select></span>
            <span><label>狀態：</label><select name="status" style="width:120px;"><option value="">全部</option><option value="open">未到貨</option><option value="late">逾期未到貨</option><option value="0">已訂</option><option value="1">途中</option><option value="2">到貨</option></select></span>
            <span><label>采購人：</label><select name="buyer_id" class="pm-po-buyer" style="width:130px;"><option value="">全部</option></select></span>
            <span><label>關鍵字：</label><input type="text" name="keyword" style="width:150px;" placeholder="單號 / 材料 / 型號 / 網址 / 備註"/></span>
            <span><label>下單日期：</label><input type="date" name="date_from" style="width:135px;"/> -- <input type="date" name="date_to" style="width:135px;"/></span>
        </div>
        <div class="search-toolbar">
            <span style="float:left;">
                <a class="easyui-linkbutton" icon="icon-add" plain="true" data-s="add">新建采購單</a>
                <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-s="edit">修改</a>
                <a class="easyui-linkbutton" icon="icon-ok" plain="true" data-s="status">修改狀態</a>
                <a class="easyui-linkbutton" icon="icon-search" plain="true" data-s="view">查看</a>
                <a class="easyui-linkbutton" icon="icon-print" plain="true" data-s="export">導出 xls</a>
                <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-s="del">刪除</a>
                <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-s="reload">刷新</a>
            </span>
            <span style="float:right;"><button class="btn btn-primary btn-small" type="submit">查詢</button>&nbsp;<button class="btn btn-small clear" type="button">清空</button></span>
        </div>
    </form>
</div>
<table id="<?php echo $uid; ?>_dg" toolbar="#<?php echo $uid; ?>_tb"></table>
<style>
.pm-po-auto{position:relative;max-width:380px;}
.pm-po-auto>input{width:100%;box-sizing:border-box;}
.pm-po-auto-list{display:none;position:absolute;z-index:10001;left:0;right:0;top:30px;max-height:220px;overflow:auto;background:#fff;border:1px solid #95B8E7;box-shadow:0 3px 10px rgba(0,0,0,.18);}
.pm-po-auto-item{padding:5px 8px;line-height:20px;cursor:pointer;border-bottom:1px solid #eee;word-break:break-all;}
.pm-po-auto-item:hover,.pm-po-auto-item.active{background:#E8F2FF;color:#1565c0;}
.pm-po-auto-empty{padding:8px;color:#999;line-height:20px;}
</style>
<script type="text/javascript">
$(function(){
    var U = '#<?php echo $uid; ?>', dg = U + '_dg', api = 'api/purchase.php', O = {projects: [], users: [], members: {}, materials: [], mat_docs: [], status: {}};
    var stColor = {0: '#b26a00', 1: '#1565c0', 2: '#1a7f37'};
    function projText(p) { return (p.code ? p.code + ' ' : '') + (p.name || ''); }
    function uName(u) { return (u.real_name || u.username) + (u.role_name ? '（' + u.role_name + '）' : ''); }
    function today() { return new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().substr(0, 10); }
    function eta(d, n) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(d || '') || !/^\d+$/.test(String(n)) || +n > 3650) return '';
        var t = new Date(d + 'T00:00:00Z');
        if (isNaN(t)) return '';
        t.setUTCDate(t.getUTCDate() + parseInt(n, 10));
        return t.toISOString().substr(0, 10);
    }
    function stFmt(v, r) { return '<span style="color:' + stColor[v] + ';font-weight:bold;">' + PM.esc(r.status_text) + '</span>'; }
    function etaFmt(v, r) {
        if (!v) return '';
        if (r.late) return '<span style="color:#fff;background:#d93025;padding:1px 4px;" title="已過預計到貨日仍未到貨">' + PM.esc(v) + '</span>';
        return PM.esc(v);
    }
    function urlLink(v) {
        return v ? '<a href="' + PM.esc(v) + '" target="_blank" rel="noopener noreferrer" title="' + PM.esc(v) + '">' + PM.esc(v.length > 40 ? v.substr(0, 40) + '…' : v) + '</a>' : '';
    }
    function refFmt(v, r) {
        var a = urlLink(r.ref_url), b = PM.fileLinks(r.files_ref);
        return a + (a && b ? '<br/>' : '') + b;
    }
    function matDocFmt(v, r) {
        if (!v) return '';
        return '<a href="javascript:void(0)" onclick="PM.viewDoc(' + parseInt(r.mat_doc_id, 10) + ')" title="查看 MAT 材料報審">' + PM.esc(v) + '</a>';
    }
    function matStatusFmt(v, r) {
        return r.mat_doc_no ? PM.docStatus(r.mat_status, {status_text: v}) : '';
    }
    function priceFmt(v) { return v === '' || v === null ? '' : PM.esc(v); }
    PM.grid(dg, {
        url: api + '?act=list', rownumbers: true, nowrap: false,
        rowStyler: function(i, r){ if (r.late) return 'color:#d93025;font-weight:bold;'; },
        columns: [[
            {field: 'sn', title: '采購單號', width: 120, formatter: function(v){ return '<span style="white-space:nowrap">' + PM.esc(v) + '</span>'; }},
            {field: 'project_name', title: '項目', width: 130, formatter: function(v, r){ return PM.esc(projText({code: r.project_code, name: v})); }},
            {field: 'name', title: '材料名稱', width: 130, formatter: function(v){ return PM.esc(v); }},
            {field: 'model', title: '型號', width: 100, formatter: function(v){ return PM.esc(v); }},
            {field: 'qty', title: '數量', width: 70, align: 'right', formatter: function(v, r){ return PM.esc(v + (r.unit ? ' ' + r.unit : '')); }},
            {field: 'ref_price', title: '參考價（MOP）', width: 105, align: 'right', formatter: priceFmt},
            {field: 'mat_doc_no', title: 'MAT 報審編號', width: 150, formatter: matDocFmt},
            {field: 'mat_doc_title', title: 'MAT 文件標題', width: 160, formatter: matDocFmt},
            {field: 'mat_status_text', title: '報審狀態', width: 80, align: 'center', formatter: matStatusFmt},
            {field: 'ref_url', title: '參考（網址、附件）', width: 180, formatter: refFmt},
            {field: 'user_name', title: '下單人', width: 75, align: 'center'},
            {field: 'buyer_name', title: '采購人', width: 75, align: 'center'},
            {field: 'status', title: '狀態', width: 70, align: 'center', formatter: function(v, r){
                return stFmt(v, r) + (r.status === 2 && r.arrived_date ? '<br/><span style="color:#888">' + PM.esc(r.arrived_date) + '</span>' : '');
            }},
            {field: 'status_at', title: '最後更新日期時間', width: 150, align: 'center', formatter: function(v){ return PM.esc(v || ''); }},
            {field: 'order_date', title: '下單日期', width: 88, align: 'center'},
            {field: 'lead_days', title: '采購周期', width: 70, align: 'center', formatter: function(v){ return v + ' 天'; }},
            {field: 'eta', title: '預計到貨日', width: 92, align: 'center', formatter: etaFmt},
            {field: 'remark', title: '備註', width: 140, formatter: function(v){ return PM.esc(v || '').replace(/\n/g, '<br/>'); }}
        ]],
        onDblClickRow: function(i, r){ view(r); }
    });
    function loadOpts() {
        $.getJSON(api, {act: 'opts'}, function(o){
            if (!o || !o.ok) return PM.alert(o && o.msg ? o.msg : '讀取失敗');
            O = o;
            var $p = $(U + '_tb .pm-po-proj'), keep = $p.val(), $b = $(U + '_tb .pm-po-buyer'), kb = $b.val();
            $p.find('option:gt(0)').remove();
            $.each(o.projects, function(i, p){ $('<option/>').val(p.id).text(projText(p)).appendTo($p); });
            $p.val(keep);
            $b.find('option:gt(0)').remove();
            $.each(o.users, function(i, u){ $('<option/>').val(u.id).text(u.real_name || u.username).appendTo($b); });
            $b.val(kb);
        });
    }
    loadOpts();
    PM.post(api + '?act=seen', {}, function(){ PM.ping(); });
    function autoBox($el, opt) {
        var value = opt.value ? String(opt.value) : '', matches = [], active = -1;
        var $box = $('<div class="pm-po-auto"/>').appendTo($el);
        var $in = $('<input type="text" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false"/>').attr('placeholder', opt.placeholder || '').val(opt.initialText || '').appendTo($box);
        var $list = $('<div class="pm-po-auto-list" role="listbox"/>').appendTo($box);
        function all() { return opt.items() || []; }
        function find(v) {
            var found = null;
            $.each(all(), function(i, x){ if (String(x.value) === String(v)) { found = x; return false; } });
            return found;
        }
        function hide() { $list.hide(); $in.attr('aria-expanded', 'false'); active = -1; }
        function choose(x) {
            if (!x) return;
            value = String(x.value);
            $in.val(x.text);
            hide();
            if (opt.onSelect) opt.onSelect(x);
        }
        function draw() {
            var q = $.trim($in.val()).toLowerCase();
            matches = $.grep(all(), function(x){ return !q || String(x.keywords || x.text).toLowerCase().indexOf(q) >= 0; }).slice(0, 30);
            $list.empty(); active = -1;
            if (!matches.length) $('<div class="pm-po-auto-empty"/>').text('沒有匹配內容').appendTo($list);
            $.each(matches, function(i, x){ $('<div class="pm-po-auto-item" role="option"/>').attr('data-i', i).text(x.label || x.text).appendTo($list); });
            $list.show(); $in.attr('aria-expanded', 'true');
        }
        function move(step) {
            if (!matches.length) return;
            active = (active + step + matches.length) % matches.length;
            var $a = $list.find('.pm-po-auto-item').removeClass('active').eq(active).addClass('active');
            if ($a.length) {
                var top = $a.position().top, h = $a.outerHeight();
                if (top < 0) $list.scrollTop($list.scrollTop() + top);
                else if (top + h > $list.innerHeight()) $list.scrollTop($list.scrollTop() + top + h - $list.innerHeight());
            }
        }
        $in.on('input', function(){ if (!opt.allowFree) value = ''; draw(); });
        $in.on('focus', draw);
        $in.on('blur', function(){ setTimeout(hide, 150); });
        $in.on('keydown', function(e){
            if (e.keyCode === 38 || e.keyCode === 40) { e.preventDefault(); if ($list.is(':hidden')) draw(); move(e.keyCode === 38 ? -1 : 1); }
            else if (e.keyCode === 13 && $list.is(':visible') && matches.length) { e.preventDefault(); choose(matches[active >= 0 ? active : (matches.length === 1 ? 0 : -1)]); }
            else if (e.keyCode === 27) hide();
        });
        $list.on('mousedown', '.pm-po-auto-item', function(e){ e.preventDefault(); choose(matches[parseInt($(this).attr('data-i'), 10)]); });
        function refresh() {
            var found = find(value);
            if (found) $in.val(found.text);
            else if (!opt.allowFree) { value = ''; $in.val(''); }
            hide();
        }
        refresh();
        return {refresh: refresh, getValue: function(){
            if (opt.allowFree) return $.trim($in.val());
            if (value && find(value)) return value;
            return $.trim($in.val()) ? '-1' : '';
        }};
    }
    function materialPicker(row) {
        var box;
        return {
            render: function($el){
                box = autoBox($el, {allowFree: true, value: row.name || '', initialText: row.name || '', placeholder: '輸入材料名稱，自動列出匹配內容',
                    items: function(){ return $.map(O.materials || [], function(m){ return {value: m.name, text: m.name, label: m.name + (m.model ? '｜' + m.model : '') + (m.unit ? '｜' + m.unit : ''), keywords: [m.name, m.model, m.unit].join(' '), data: m}; }); },
                    onSelect: function(x){
                        var $f = $el.closest('form'), m = x.data || {};
                        if (!$.trim($f.find('[name=model]').val())) $f.find('[name=model]').val(m.model || '');
                        if (!$.trim($f.find('[name=unit]').val())) $f.find('[name=unit]').val(m.unit || '');
                    }});
            },
            getValue: function(){ return box.getValue(); }
        };
    }
    function buyerPicker(row) {
        var box;
        return {
            render: function($el){
                var $p = $el.closest('form').find('select[name=project_id]');
                box = autoBox($el, {value: row.buyer_id || '', placeholder: '輸入姓名、帳號或角色，自動匹配', items: function(){
                    var mem = O.members[$p.val()] || [], a = [], b = [];
                    $.each(O.users || [], function(i, u){
                        var member = $.inArray(parseInt(u.id, 10), mem) >= 0, text = uName(u);
                        (member ? a : b).push({value: u.id, text: text, label: text + (member ? '｜項目成員' : ''), keywords: [u.real_name, u.username, u.role_name, text].join(' ')});
                    });
                    return a.concat(b);
                }});
                $p.change(function(){ box.refresh(); });
            },
            getValue: function(){ return box.getValue(); }
        };
    }
    function matText(d) { return d.doc_no + '｜' + (d.title || '（無文件標題）') + '｜' + (d.status_text || ''); }
    function matPicker(row) {
        var box;
        return {
            render: function($el){
                var $p = $el.closest('form').find('select[name=project_id]');
                box = autoBox($el, {value: row.mat_doc_id || '', placeholder: '輸入 MAT 編號或文件標題，自動匹配', items: function(){
                    var pid = String($p.val() || ''), found = false, rows = $.grep(O.mat_docs || [], function(d){
                        var yes = String(d.project_id) === pid;
                        if (yes && String(d.id) === String(row.mat_doc_id || '')) found = true;
                        return yes;
                    });
                    if (!found && row.mat_doc_id && String(row.project_id) === pid) rows.unshift({id: row.mat_doc_id, doc_no: row.mat_doc_no, title: row.mat_doc_title || '', status_text: row.mat_status_text || ''});
                    return $.map(rows, function(d){ var text = matText(d); return {value: d.id, text: text, keywords: [d.doc_no, d.title, d.status_text, text].join(' ')}; });
                }});
                $p.change(function(){ box.refresh(); });
            },
            getValue: function(){ return box.getValue(); }
        };
    }
    function edit(row) {
        if (!row && !O.projects.length) return PM.alert('您還沒有所屬的工程');
        row = row || {project_id: O.projects.length === 1 ? O.projects[0].id : '', order_date: today(), lead_days: ''};
        var np = materialPicker(row), bp = buyerPicker(row), mp = matPicker(row);
        var $f = PM.form({title: row.id ? '修改采購單 ' + row.sn : '新建采購單', width: 680, url: api + '?act=save', extra: {id: row.id || 0}, data: row,
            fields: [
                {name: 'project_id', label: '項目', type: 'select', required: true, options: [{value: '', text: '請選擇項目'}].concat($.map(O.projects, function(p){ return {value: p.id, text: projText(p)}; }))},
                {name: 'name', label: '材料名稱', type: 'custom', required: true, render: np.render, getValue: np.getValue, hint: '輸入關鍵字即時匹配；可直接輸入新材料，選擇已有材料會帶出型號及單位'},
                {name: 'model', label: '型號'},
                {name: 'qty', label: '數量', type: 'number', required: true},
                {name: 'unit', label: '單位', placeholder: '例如：噸、m³、件、箱'},
                {name: 'ref_price', label: '參考價（MOP）', type: 'number', placeholder: '可留空'},
                {name: 'mat_doc_id', label: 'MAT 材料報審', type: 'custom', render: mp.render, getValue: mp.getValue, hint: '顯示所選項目的 MAT 編號、文件標題及報審狀態；請從匹配項選擇，清空則不關聯'},
                {name: 'ref_url', label: '參考網址', type: 'url', placeholder: 'https://…'},
                {name: 'ref', label: '參考附件', type: 'files', files: row.files_ref, hint: '圖片、PDF、規格書等，可多個'},
                {name: 'buyer_id', label: '采購人', type: 'custom', required: true, render: bp.render, getValue: bp.getValue, hint: '輸入關鍵字即時匹配；項目成員優先顯示'},
                {name: 'order_date', label: '下單日期', type: 'date', required: true},
                {name: 'lead_days', label: '采購周期（天）', type: 'number', required: true, placeholder: '例如：14'},
                {name: 'eta', label: '預計到貨日', type: 'custom', render: function($el){
                    var $f = $el.closest('form'), $v = $('<span class="pm-form-static" style="font-weight:bold;"/>').appendTo($el);
                    function upd() { var e = eta($f.find('[name=order_date]').val(), $.trim($f.find('[name=lead_days]').val())); $v.text(e || '（填寫下單日期和采購周期後自動計算）'); }
                    $f.find('[name=order_date],[name=lead_days]').on('input change', upd);
                    upd();
                }, getValue: function(){ return ''; }},
                {name: 'remark', label: '備註', type: 'textarea', rows: 2}
            ],
            onOk: function(){ PM.reload(dg); PM.ping(); }});
        $f.find('[name=qty]').attr({min: 0, step: 'any'});
        $f.find('[name=ref_price]').attr({min: 0, max: 999999999999.99, step: 0.01});
        $f.find('[name=lead_days]').attr({min: 0, max: 3650, step: 1});
    }
    function setStatus(r) {
        var $d = PM.form({title: '修改狀態 ' + r.sn, width: 520, url: api + '?act=status', extra: {id: r.id},
            data: {info: r.name + (r.model ? ' ' + r.model : '') + '　' + r.qty + (r.unit ? ' ' + r.unit : ''), status: r.status, status_at: r.status_at || '尚未更新', arrived_date: r.arrived_date || today()},
            fields: [
                {name: 'info', label: '材料', type: 'static'},
                {name: 'status_at', label: '最後更新日期時間', type: 'static'},
                {name: 'status', label: '狀態', type: 'select', required: true, options: [{value: 0, text: '已訂'}, {value: 1, text: '途中'}, {value: 2, text: '到貨'}]},
                {name: 'arrived_date', label: '到貨日期', type: 'date', hint: '狀態為「到貨」時填寫，默認今天'}
            ], okText: '保存', onOk: function(){ PM.reload(dg); PM.ping(); }});
        var $s = $d.find('[name=status]'), $a = $d.find('[name=arrived_date]').closest('tr');
        function tog() { $a.toggle($s.val() === '2'); }
        $s.change(tog);
        tog();
    }
    function view(r) {
        PM.detail('采購單 ' + r.sn, [
            {name: 'sn', label: '采購單號'},
            {name: 'project_name', label: '項目', html: function(x){ return PM.esc(projText({code: x.project_code, name: x.project_name})); }},
            {name: 'name', label: '材料名稱'}, {name: 'model', label: '型號'},
            {name: 'qty', label: '數量', html: function(x){ return PM.esc(x.qty + (x.unit ? ' ' + x.unit : '')); }},
            {name: 'ref_price', label: '參考價（MOP）', html: function(x){ return priceFmt(x.ref_price) || '未填寫'; }},
            {name: 'mat_doc_no', label: 'MAT 報審編號', html: function(x){ return matDocFmt(x.mat_doc_no, x) || '未關聯'; }},
            {name: 'mat_doc_title', label: 'MAT 文件標題', html: function(x){ return x.mat_doc_no ? matDocFmt(x.mat_doc_title || '（無文件標題）', x) : '—'; }},
            {name: 'mat_status_text', label: '報審狀態', html: function(x){ return x.mat_doc_no ? matStatusFmt(x.mat_status_text, x) : '—'; }},
            {name: 'ref_url', label: '參考網址', html: function(x){ return urlLink(x.ref_url) || '無'; }},
            {name: 'files_ref', label: '參考附件', html: function(x){ return PM.fileLinks(x.files_ref) || '無'; }},
            {name: 'user_name', label: '下單人', html: function(x){ return PM.esc(x.user_name + '　' + x.created_at); }},
            {name: 'buyer_name', label: '采購人'},
            {name: 'status', label: '狀態', html: function(x){
                return stFmt(x.status, x) + (x.late ? ' <span style="color:#d93025">（已過預計到貨日）</span>' : '')
                    + (x.status === 2 && x.arrived_date ? '　到貨日期：' + PM.esc(x.arrived_date) : '');
            }},
            {name: 'status_at', label: '最後更新日期時間', html: function(x){
                return x.status_at ? PM.esc(x.status_at + (x.status_name ? '（' + x.status_name + '）' : '')) : '尚未更新';
            }},
            {name: 'order_date', label: '下單日期'},
            {name: 'lead_days', label: '采購周期', html: function(x){ return x.lead_days + ' 天'; }},
            {name: 'eta', label: '預計到貨日', html: function(x){ return etaFmt(x.eta, x); }},
            {name: 'remark', label: '備註'}
        ], r, {width: 680});
    }
    function selected() {
        var r = $(dg).datagrid('getSelected');
        if (!r) PM.alert('請先選擇一張采購單');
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
        if (a === 'edit') return r.can_edit ? edit(r) : PM.alert('只有下單人在到貨前，或管理員可以修改');
        if (a === 'status') return r.can_status ? setStatus(r) : PM.alert('只有采購人（' + r.buyer_name + '）或管理員可以修改狀態');
        if (a === 'del') {
            if (!r.can_edit) return PM.alert('只有下單人在到貨前，或管理員可以刪除');
            return PM.confirm('確定刪除采購單 ' + r.sn + '（' + r.name + '）嗎？參考附件會一併刪除。', function(){ PM.post(api + '?act=delete', {ids: r.id}, function(){ PM.reload(dg); PM.ping(); }); });
        }
    });
});
</script>
