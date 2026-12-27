<?php
/** 安全管理 - 當天簽到：建立簽到主題生成二維碼；非註冊人員掃碼簽到；主題創建人可修改簽到記錄 */
$today = date('Y-m-d');
?>
<div class="easyui-tabs" fit="true" border="false" id="<?php echo $uid; ?>_tabs">
<div title="簽到主題">
<div id="<?php echo $uid; ?>_tb" class="search-div">
    <form onsubmit="return datagridSearch(this,'<?php echo $uid; ?>_dg');">
        <div class="search-content">
            <span><label>範圍：</label><select name="scope" style="width:110px;"><option value="">全部</option><option value="mine">我創建的</option></select></span>
            <span><label>關聯工程：</label><select name="project_id" class="pm-si-proj" style="width:180px;"><option value="">全部工程</option></select></span>
            <span><label>關鍵字：</label><input type="text" name="keyword" style="width:150px;" placeholder="主題 / 地點"/></span>
        </div>
        <div class="search-toolbar">
            <span style="float:left;">
                <a class="easyui-linkbutton" icon="icon-add" plain="true" data-t="add">建立簽到主題</a>
                <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-t="edit">修改</a>
                <a class="easyui-linkbutton" icon="icon-search" plain="true" data-t="qr">二維碼</a>
                <a class="easyui-linkbutton" icon="icon-search" plain="true" data-t="recs">簽到記錄</a>
                <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-t="del">刪除</a>
                <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-t="reload">刷新</a>
                <a class="easyui-linkbutton pm-si-base" icon="icon-edit" plain="true" data-t="base" style="display:none;">二維碼網址</a>
            </span>
            <span style="float:right;"><button class="btn btn-primary btn-small" type="submit">查詢</button>&nbsp;<button class="btn btn-small clear" type="button">清空</button></span>
        </div>
    </form>
</div>
<table id="<?php echo $uid; ?>_dg" toolbar="#<?php echo $uid; ?>_tb"></table>
</div>
<div title="簽到記錄">
<div id="<?php echo $uid; ?>_rtb" class="search-div">
    <form onsubmit="return datagridSearch(this,'<?php echo $uid; ?>_rdg');">
        <div class="search-content">
            <span><label>簽到主題：</label><select name="topic_id" class="pm-si-topic" style="width:200px;"><option value="">全部主題</option></select></span>
            <span><label>簽到日期：</label><input type="date" name="date_from" value="<?php echo $today; ?>" style="width:135px;"/> -- <input type="date" name="date_to" value="<?php echo $today; ?>" style="width:135px;"/></span>
            <span><label>關鍵字：</label><input type="text" name="keyword" style="width:150px;" placeholder="姓名 / 電話 / 證件 / 公司"/></span>
        </div>
        <div class="search-toolbar">
            <span style="float:left;">
                <a class="easyui-linkbutton" icon="icon-add" plain="true" data-r="add">補登記</a>
                <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-r="edit">修改</a>
                <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-r="del">刪除</a>
                <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-r="day">會議內容 / 相片 / 文件</a>
                <a class="easyui-linkbutton" icon="icon-print" plain="true" data-r="print">打印 A4 簽到表</a>
                <a class="easyui-linkbutton" icon="icon-print" plain="true" data-r="export">導出 xls</a>
                <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-r="reload">刷新</a>
            </span>
            <span style="float:right;"><button class="btn btn-primary btn-small" type="submit">查詢</button>&nbsp;<button class="btn btn-small clear" type="button">清空</button></span>
        </div>
    </form>
</div>
<table id="<?php echo $uid; ?>_rdg" toolbar="#<?php echo $uid; ?>_rtb"></table>
</div>
</div>
<script type="text/javascript">
$(function(){
    var U = '#<?php echo $uid; ?>', dg = U + '_dg', rdg = U + '_rdg', api = 'api/signin.php', O = {projects: [], topics: []}, today = <?php echo js_json($today); ?>;
    var stColor = {'簽到中': '#1a7f37', '未開始': '#1565c0', '已結束': '#888', '已停用': '#d93025'};
    function projText(p) { return (p.code ? p.code + ' ' : '') + p.name; }
    function loadQr(cb) {
        if (window.qrcode) return cb();
        $.ajax({url: 'resource/js/qrcode.js', dataType: 'script', cache: true, success: cb});
    }
    PM.grid(dg, {
        url: api + '?act=list',
        columns: [[
            {field: 'title', title: '簽到主題', width: 200},
            {field: 'project_name', title: '關聯工程', width: 160, formatter: function(v, r){ return v ? PM.esc(projText({code: r.project_code, name: v})) : ''; }},
            {field: 'location', title: '地點', width: 120},
            {field: 'date_from', title: '有效日期', width: 170, align: 'center', formatter: function(v, r){ return v || r.date_to ? PM.esc((v || '') + ' ~ ' + (r.date_to || '')) : '不限'; }},
            {field: 'state', title: '狀態', width: 70, align: 'center', formatter: function(v){ return '<span style="color:' + (stColor[v] || '#000') + ';font-weight:bold;">' + PM.esc(v) + '</span>'; }},
            {field: 'today_n', title: '今日簽到', width: 70, align: 'center'},
            {field: 'total_n', title: '累計簽到', width: 70, align: 'center'},
            {field: 'user_name', title: '創建人', width: 80, align: 'center'},
            {field: 'created_at', title: '創建時間', width: 130, align: 'center'}
        ]],
        onDblClickRow: function(i, r){ showQr(r); }
    });
    PM.grid(rdg, {
        url: api + '?act=recs', queryParams: {date_from: today, date_to: today},
        columns: [[
            {field: 'sign_date', title: '簽到日期', width: 90, align: 'center'},
            {field: 'created_at', title: '時間', width: 50, align: 'center', formatter: function(v){ return PM.esc((v || '').substr(11, 5)); }},
            {field: 'topic_title', title: '簽到主題', width: 150},
            {field: 'name', title: '姓名', width: 90},
            {field: 'phone', title: '電話', width: 100},
            {field: 'id_no', title: '證件編號', width: 120},
            {field: 'safety_card_no', title: '職安卡編號', width: 120},
            {field: 'company_name', title: '所屬公司', width: 140},
            {field: 'has_sign', title: '手寫簽名', width: 130, align: 'center', formatter: function(v, r){
                return v ? '<a href="' + api + '?act=sign&id=' + r.id + '" target="_blank"><img src="' + api + '?act=sign&id=' + r.id + '" style="height:36px;max-width:120px;"/></a>' : '';
            }},
            {field: 'src', title: '方式', width: 60, align: 'center', formatter: function(v){ return v ? '<span style="color:#b26a00">補登記</span>' : '掃碼'; }},
            {field: 'remark', title: '備註', width: 120},
            {field: 'edit_user', title: '修改人', width: 80, align: 'center', formatter: function(v, r){ return v ? PM.esc(v) + '<br/><span style="color:#888">' + PM.esc((r.updated_at || '').substr(0, 16)) + '</span>' : ''; }}
        ]],
        onDblClickRow: function(i, r){ if (r.can_edit) editRec(r); }
    });
    function loadOpts() {
        $.getJSON(api, {act: 'opts'}, function(o){
            if (!o || !o.ok) return PM.alert(o && o.msg ? o.msg : '讀取失敗');
            O = o;
            var $p = $(U + '_tb .pm-si-proj'), kp = $p.val(), $t = $(U + '_rtb .pm-si-topic'), kt = $t.val();
            $p.find('option:gt(0)').remove();
            $.each(o.projects, function(i, p){ $('<option/>').val(p.id).text(projText(p)).appendTo($p); });
            $p.val(kp);
            $t.find('option:gt(0)').remove();
            $.each(o.topics, function(i, t){ $('<option/>').val(t.id).text(t.title).appendTo($t); });
            $t.val(kt);
            $(U + '_tb .pm-si-base').toggle(!!o.is_admin);
        });
    }
    loadOpts();
    function editTopic(row) {
        row = row || {active: 1, project_id: O.projects.length === 1 ? O.projects[0].id : ''};
        PM.form({title: row.id ? '修改簽到主題' : '建立簽到主題', width: 600, url: api + '?act=topic_save', extra: {id: row.id || 0}, data: row,
            fields: [
                {name: 'title', label: '簽到主題', required: true, placeholder: '例如：每日安全早會、新工人入職安全講解'},
                {name: 'project_id', label: '關聯工程', type: 'select', options: [{value: '', text: '不關聯工程'}].concat($.map(O.projects, function(p){ return {value: p.id, text: projText(p)}; }))},
                {name: 'location', label: '地點', placeholder: '例如：地盤入口、B座 1/F'},
                {name: 'date_from', label: '開始日期', type: 'date', hint: '留空表示不限'},
                {name: 'date_to', label: '結束日期', type: 'date', hint: '留空表示不限；過期後掃碼不能簽到'},
                {name: 'active', label: '狀態', type: 'select', options: [{value: 1, text: '啟用（可以簽到）'}, {value: 0, text: '停用'}]},
                {name: 'remark', label: '說明', type: 'textarea', rows: 3, hint: '會顯示在簽到頁面上'}
            ], okText: row.id ? '保存' : '建立',
            onOk: function(res){
                loadOpts();
                $(dg).datagrid('reload');
                if (!row.id && res && res.id) setTimeout(function(){
                    $.getJSON(api, {act: 'list', page: 1, rows: 50}, function(l){ $.each(l.rows || [], function(i, r){ if (r.id == res.id) showQr(r); }); });
                }, 200);
            }});
    }
    function showQr(r) {
        loadQr(function(){
            var q = qrcode(0, 'M');
            q.addData(r.url); q.make();
            var src = q.createDataURL(8, 16);
            var $d = $('<div style="padding:15px;text-align:center;"/>')
                .append($('<div style="font-size:16px;font-weight:bold;margin-bottom:6px;"/>').text(r.title))
                .append($('<img style="width:260px;height:260px;border:1px solid #ddd;"/>').attr('src', src))
                .append($('<div style="margin:8px 0;word-break:break-all;"/>').append($('<a target="_blank"/>').attr('href', r.url).text(r.url)))
                .append('<div style="color:#888;">手機掃描二維碼即可簽到，不需要登入' + (r.state !== '簽到中' ? '；<span style="color:#d93025">目前狀態：' + PM.esc(r.state) + '，不能簽到</span>' : '') + '</div>')
                .appendTo('body');
            $d.dialog({title: '簽到二維碼', width: 460, height: 'auto', modal: true, buttons: [
                {text: '複製鏈接', iconCls: 'icon-ok', handler: function(){
                    var t = $('<textarea/>').val(r.url).appendTo('body').select();
                    try { document.execCommand('copy'); PM.alert('鏈接已複製'); } catch (e) { window.prompt('請複製鏈接', r.url); }
                    t.remove();
                }},
                {text: '下載圖片', iconCls: 'icon-save', handler: function(){ var a = $('<a/>').attr({href: src, download: '簽到二維碼_' + r.title + '.gif'}).appendTo('body'); a[0].click(); a.remove(); }},
                {text: '打印 A4', iconCls: 'icon-print', handler: function(){ window.open(api + '?act=qr&topic_id=' + r.id); }},
                {text: '關閉', iconCls: 'icon-cancel', handler: function(){ $d.dialog('close'); }}
            ], onClose: function(){ $d.dialog('destroy'); }});
        });
    }
    function recForm(row, topics) {
        var fields = [];
        if (row.id) fields.push({name: 'topic_title', label: '簽到主題', type: 'static'});
        else fields.push({name: 'topic_id', label: '簽到主題', type: 'select', required: true, options: $.map(topics, function(t){ return {value: t.id, text: t.title}; })});
        fields.push(
            {name: 'sign_date', label: '簽到日期', type: 'date', required: true},
            {name: 'name', label: '姓名', required: true, hint: '輸入姓名後會根據勞工管理資料自動填寫電話、證件編號、職安卡編號'},
            {name: 'phone', label: '電話'},
            {name: 'id_no', label: '證件編號'}, {name: 'safety_card_no', label: '職安卡編號'}, {name: 'company_name', label: '所屬公司'},
            {name: 'remark', label: '備註', type: 'textarea', rows: 2}
        );
        var $d = PM.form({title: row.id ? '修改簽到記錄' : '補登記', width: 560, url: api + '?act=rec_save', extra: {id: row.id || 0}, data: row, fields: fields,
            onOk: function(){ PM.reload(rdg); PM.reload(dg); }});
        $d.find('input[name=name]').on('change', function(){
            var $f = $d.find('form');
            $.getJSON(api, {act: 'match', name: this.value}, function(res){
                var l = res && res.rows && res.rows[0];
                if (!l) return;
                $f.find('[name=phone]').val(l.phone); $f.find('[name=id_no]').val(l.id_no); $f.find('[name=safety_card_no]').val(l.safety_card_no); $f.find('[name=company_name]').val(l.company_name);
            });
        });
    }
    function dayForm(tid, date) {
        $.getJSON(api, {act: 'day_get', topic_id: tid, sign_date: date}, function(res){
            if (!res || !res.ok) return PM.alert(res && res.msg ? res.msg : '讀取失敗');
            var d = res.row, pics = $.map(d.files_photo, function(x){
                return '<a href="api/file.php?id=' + x.id + '" target="_blank"><img src="api/file.php?id=' + x.id + '" style="height:90px;max-width:180px;margin:2px;border:1px solid #ddd;"/></a>';
            }).join('');
            if (!d.can_edit) {
                return PM.detail('簽到資料 ' + d.topic_title + ' ' + d.sign_date, [
                    {name: 'content', label: '會議內容'},
                    {name: 'files_photo', label: '簽到相片', html: function(){ return pics || '無'; }},
                    {name: 'files_doc', label: '文件', html: function(x){ return PM.fileLinks(x.files_doc) || '無'; }}
                ], d, {width: 680});
            }
            var $d = PM.form({title: '會議內容 / 簽到相片 / 文件', width: 640, url: api + '?act=day_save', extra: {topic_id: tid}, data: $.extend({}, d, {t: d.topic_title}),
                fields: [
                    {name: 't', label: '簽到主題', type: 'static'},
                    {name: 'sign_date', label: '日期', type: 'date', required: true, hint: d.dates.length ? '已有資料的日期：' + d.dates.slice(0, 10).join('、') : ''},
                    {name: 'content', label: '會議內容', type: 'textarea', rows: 6, placeholder: '例如：講解內容、注意事項、參加人員要求'},
                    {name: 'photo', label: '簽到相片', type: 'files', files: d.files_photo, hint: 'JPG / PNG / GIF，可多張'},
                    {name: 'doc', label: '文件', type: 'files', files: d.files_doc, hint: 'PDF、Word、Excel 等，可多個'}
                ], onOk: function(){ PM.reload(rdg); }});
            $d.find('input[name=sign_date]').on('change', function(){
                if (this.value && this.value !== d.sign_date) { $d.dialog('close'); dayForm(tid, this.value); }
            });
        });
    }
    function editRec(r) { recForm($.extend({}, r), []); }
    $(U + '_tb').on('click', 'a[data-t]', function(){
        var a = $(this).data('t');
        if (a === 'reload') { loadOpts(); return PM.reload(dg); }
        if (a === 'add') return editTopic(null);
        if (a === 'base') {
            return PM.form({title: '簽到二維碼網址', width: 560, url: api + '?act=base_save', data: {base: O.base_set, cur: O.base},
                fields: [{name: 'cur', label: '目前使用', type: 'static'},
                    {name: 'base', label: '公開網址', placeholder: '例如：https://smopro.net/bwe/', hint: '手機要能打開的系統網址；留空自動判斷（內網訪問時默認為 https://smopro.net/bwe/）'}],
                onOk: function(){ loadOpts(); PM.reload(dg); }});
        }
        var r = PM.selected(dg);
        if (!r) return;
        if (a === 'qr') return showQr(r);
        if (a === 'recs') {
            var $f = $(U + '_rtb form');
            $f.find('.pm-si-topic').val(r.id);
            $(U + '_tabs').tabs('select', 1);
            return $f.submit();
        }
        if (a === 'edit') return r.can_edit ? editTopic(r) : PM.alert('只有主題創建人可以修改');
        if (a === 'del') {
            if (!r.can_edit) return PM.alert('只有主題創建人可以刪除');
            return PM.confirm('確定刪除簽到主題「' + r.title + '」嗎？' + (r.total_n ? '它的 ' + r.total_n + ' 條簽到記錄會一併刪除，' : '') + '已張貼的二維碼將失效。', function(){
                PM.post(api + '?act=topic_delete', {id: r.id}, function(){ loadOpts(); PM.reload(dg); PM.reload(rdg); });
            });
        }
    });
    $(U + '_rtb').on('click', 'a[data-r]', function(){
        var a = $(this).data('r'), $f = $(U + '_rtb form');
        if (a === 'reload') { loadOpts(); return PM.reload(rdg); }
        if (a === 'export') return window.open(api + '?act=export&' + $f.serialize());
        if (a === 'print') {
            if (!$f.find('.pm-si-topic').val()) return PM.alert('請先在「簽到主題」中選擇要打印的主題');
            return window.open(api + '?act=print&' + $f.serialize());
        }
        if (a === 'day') {
            var tid = $f.find('.pm-si-topic').val(), sel = $(rdg).datagrid('getSelected');
            if (!tid && sel) tid = sel.topic_id;
            if (!tid) return PM.alert('請先在「簽到主題」中選擇主題，或選中一條簽到記錄');
            return dayForm(tid, sel && sel.topic_id == tid ? sel.sign_date : ($f.find('[name=date_from]').val() || today));
        }
        if (a === 'add') {
            var mine = $.grep(O.topics, function(t){ return O.is_admin || t.user_id == '<?php echo (int)$user['id']; ?>'; });
            if (!mine.length) return PM.alert('您還沒有建立簽到主題');
            var cur = $f.find('.pm-si-topic').val();
            return recForm({topic_id: cur || mine[0].id, sign_date: today}, mine);
        }
        var r = PM.selected(rdg);
        if (!r) return;
        if (a === 'edit') return r.can_edit ? editRec(r) : PM.alert('只有主題創建人可以修改簽到記錄');
        if (a === 'del') {
            if (!r.can_edit) return PM.alert('只有主題創建人可以刪除簽到記錄');
            return PM.confirm('確定刪除 ' + r.name + ' 的簽到記錄嗎？', function(){ PM.post(api + '?act=rec_delete', {ids: r.id}, function(){ PM.reload(rdg); PM.reload(dg); }); });
        }
    });
});
</script>
