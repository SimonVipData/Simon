<?php
/** 用戶管理 */
$roles = db_rows('SELECT id, name, type FROM pm_roles' . (is_super() ? '' : " WHERE type <> 'super'") . ' ORDER BY sort, id');
$positions = db_rows('SELECT id, name FROM pm_positions ORDER BY sort, id');
$projects = db_rows('SELECT id, code, name, name_en FROM pm_projects ORDER BY id');
?>
<div id="<?php echo $uid; ?>_tb" class="search-div">
    <form onsubmit="return datagridSearch(this,'<?php echo $uid; ?>_dg');">
        <div class="search-content">
            <span><label>關鍵字：</label><input type="text" name="keyword" style="width:160px;" placeholder="帳號 / 姓名 / 單位"/></span>
            <span><label>角色：</label>
                <select name="role_id" style="width:140px;">
                    <option value="">全部角色</option>
                    <?php foreach ($roles as $r): ?><option value="<?php echo (int)$r['id']; ?>"><?php echo h($r['name']); ?></option><?php endforeach; ?>
                </select>
            </span>
            <span><label>職位：</label>
                <select name="position_id" style="width:120px;">
                    <option value="">全部職位</option>
                    <?php foreach ($positions as $p): ?><option value="<?php echo (int)$p['id']; ?>"><?php echo h($p['name']); ?></option><?php endforeach; ?>
                </select>
            </span>
        </div>
        <div class="search-toolbar">
            <span style="float:left;">
                <a class="easyui-linkbutton" icon="icon-add" plain="true" id="<?php echo $uid; ?>_add">新增用戶</a>
                <a class="easyui-linkbutton" icon="icon-edit" plain="true" id="<?php echo $uid; ?>_edit">修改</a>
                <a class="easyui-linkbutton" icon="icon-remove" plain="true" id="<?php echo $uid; ?>_del">刪除</a>
            </span>
            <span style="float:right;"><button class="btn btn-primary btn-small" type="submit">查詢</button>&nbsp;<button class="btn btn-small clear" type="button">清空</button></span>
        </div>
    </form>
</div>
<table id="<?php echo $uid; ?>_dg" toolbar="#<?php echo $uid; ?>_tb"></table>
<script type="text/javascript">
$(function(){
    var U = '#<?php echo $uid; ?>', dg = U + '_dg';
    var roles = <?php echo json_encode(array_map(function ($r) {
        return array('value' => (string)$r['id'], 'text' => $r['name'] . ($r['type'] === 'admin' ? '（管理員）' : ''));
    }, $roles), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var positions = [{value: '0', text: '（無）'}].concat(<?php echo js_json(array_map(function ($p) {
        return array('value' => (string)$p['id'], 'text' => $p['name']);
    }, $positions)); ?>);
    PM.grid(dg, {
        url: 'api/user.php?act=list',
        columns: [[
            {field: 'username', title: '帳號', width: 110, align: 'center'},
            {field: 'real_name', title: '姓名', width: 110, align: 'center'},
            {field: 'role_name', title: '角色', width: 110, align: 'center'},
            {field: 'role_type', title: '類別', width: 80, align: 'center', formatter: function(v){ return v === 'super' ? '<span style="color:#d93025">超級管理員</span>' : (v === 'admin' ? '<span style="color:#d93025">管理員</span>' : '普通用戶'); }},
            {field: 'position_name', title: '職位', width: 100, align: 'center'},
            {field: 'project_names', title: '所屬工程', width: 150, formatter: function(v, row){ return row.role_type !== 'user' ? '全部' : (v ? PM.esc(v) : '<span style="color:#d93025">未指定</span>'); }},
            {field: 'credit_min', title: '積分(分鐘)', width: 80, align: 'center', formatter: function(v, row){ return row.role_type === 'user' ? PM.esc(v) : '不限'; }},
            {field: 'online_sec', title: '在線時間', width: 100, align: 'center', formatter: function(v){ return PM.esc(PM.durText(v)); }},
            {field: 'company', title: '單位', width: 160},
            {field: 'phone', title: '電話', width: 110, align: 'center'},
            {field: 'email', title: '郵箱', width: 160},
            {field: 'status', title: '狀態', width: 60, align: 'center', formatter: function(v){ return v == 1 ? '<span style="color:#2e8b57">啟用</span>' : '<span style="color:#d93025">停用</span>'; }},
            {field: 'last_login', title: '最後登錄', width: 150, align: 'center'},
            {field: 'created_at', title: '創建時間', width: 150, align: 'center'}
        ]]
    });
    var projects = <?php echo js_json(array_map(function ($p) {
        return array('value' => (string)$p['id'], 'text' => $p['name_en'] . ' ' . $p['name']);
    }, $projects)); ?>;
    function edit(row) {
        var pick = PM.checkGroup(projects, row && row.project_ids ? String(row.project_ids).split(',') : []);
        PM.form({
            title: row ? '修改用戶' : '新增用戶', width: 560, data: row ? $.extend({}, row, {online_h: Math.floor((+row.online_sec || 0) / 3600), online_m: Math.floor((+row.online_sec || 0) % 3600 / 60)}) : {status: 1},
            url: 'api/user.php?act=save', extra: {id: row ? row.id : 0},
            fields: [
                {name: 'username', label: '帳號', required: true, hint: row ? '可修改用戶的登錄帳號' : '新用戶初始積分 30 分鐘'},
                {name: 'password', label: '密碼', type: 'password', required: !row, hint: row ? '留空表示不修改密碼；填寫即重設該用戶密碼' : '至少 6 位'},
                {name: 'real_name', label: '姓名'},
                {name: 'role_id', label: '角色', type: 'select', options: roles, required: true},
                {name: 'position_id', label: '職位', type: 'select', options: positions},
                {name: 'project_ids', label: '所屬工程', type: 'custom', render: function($el){ pick.render($el); $('<div class="pm-form-hint"/>').text('可選多個工程；沒有所屬工程的用戶不能查閱工程文件及相關信息。管理員不受限制。').appendTo($el); }, getValue: function(){ return pick.getValue(); }},
                {name: 'company', label: '單位'},
                {name: 'phone', label: '電話'},
                {name: 'email', label: '郵箱'},
                {name: 'status', label: '狀態', type: 'select', options: [{value: '1', text: '啟用'}, {value: '0', text: '停用'}]},
                {name: 'online_h', label: '在線時間(小時)', hint: '累計在線時間，用戶在線時自動累加；可手動修改'},
                {name: 'online_m', label: '在線時間(分鐘)', hint: '0-59'}
            ],
            onOk: function(){ PM.reload(dg); }
        });
    }
    $(U + '_add').click(function(){ edit(null); });
    $(U + '_edit').click(function(){ var r = PM.selected(dg); if (r) edit(r); });
    $(U + '_del').click(function(){
        var r = PM.selected(dg);
        if (r) PM.confirm('確定刪除用戶「' + r.username + '」嗎？', function(){
            PM.post('api/user.php?act=delete', {id: r.id}, function(){ PM.reload(dg); });
        });
    });
});
</script>
