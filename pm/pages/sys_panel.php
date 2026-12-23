<?php
/** 控制面板：系統功能開關 */
$own = panel_get('cal_own_only');
$radio = function ($k, $on = '開啟', $off = '關閉') {
    $v = panel_get($k);
    return '<label class="pm-radio"><input type="radio" name="' . $k . '" value="1"' . ($v ? ' checked="checked"' : '') . '/>' . $on . '</label>'
        . '<label class="pm-radio"><input type="radio" name="' . $k . '" value="0"' . ($v ? '' : ' checked="checked"') . '/>' . $off . '</label>';
};
$menuGroups = array(
    '工程文件' => array('project', 'doc_mine', 'doc_todo', 'doc_done', 'doc_all'),
    '個人辦公' => array('office_remind', 'office_chat', 'office_mail', 'office_vote'),
    '工程實務' => array('note', 'todo', 'worklist', 'work_calendar', 'customer', 'material', 'purchase', 'sub', 'labor', 'ledger', 'bq', 'quote', 'plan', 'equip', 'quality', 'maint', 'drawing', 'ai'),
    '內部審批' => array('appr_inquiry', 'appr_expense', 'appr_matter'),
    '網盤資料' => array('disk_personal', 'disk_share', 'disk_company'),
    '工程輔助' => array('weather', 'split'),
    '安全管理' => array('safety', 'signin'),
    '工程論壇' => array('forum'),
);
$menuNames = panel_menu_defs();
$listed = array();
foreach ($menuGroups as $pages) $listed = array_merge($listed, $pages);
$rest = array_values(array_diff(array_keys($menuNames), $listed));
if ($rest) $menuGroups['其他'] = $rest;
?>
<div class="easyui-tabs" fit="true" border="false" id="<?php echo $uid; ?>_tabs">
<div title="系統開關" style="overflow:auto;">
<form class="pm-box pm-panel-form" onsubmit="return false;">
    <h4>工程日曆</h4>
    <table class="pm-detail" style="max-width:860px;">
        <tr><th>默認只顯示「自己創建的事件」</th><td><?php echo $radio('cal_own_only'); ?>
            <div class="pm-note" style="margin:4px 0 0 0;">開啟：用戶在「工程日曆」只能查看自己創建的事件；關閉：可查看所有用戶創建的事件。管理員始終可查看全部事件。</div></td></tr>
        <tr><th></th><td><a class="easyui-linkbutton pm-panel-save" icon="icon-ok">保存設置</a></td></tr>
    </table>
</form>
</div>
<div title="網站名稱" style="overflow:auto;">
<div class="pm-box" id="<?php echo $uid; ?>_site">
    <h4>網站名稱與首頁 logo <span class="pm-note" style="font-weight:normal;margin-left:10px;">顯示在登錄頁、注冊頁、系統左上角、瀏覽器標題和「加入主畫面」的名稱。</span></h4>
    <table class="pm-detail" style="max-width:860px;">
        <tr><th>網站名稱</th><td><input type="text" name="name" maxlength="50" style="width:420px;"/><div class="pm-note" style="margin:4px 0 0 0;">默認：<?php echo h(APP_NAME); ?>（最多 50 字）</div></td></tr>
        <tr><th>副標題</th><td><input type="text" name="sub" maxlength="100" style="width:420px;"/><div class="pm-note" style="margin:4px 0 0 0;">默認：<?php echo h(SITE_SUB_DEFAULT); ?>（顯示在登錄頁名稱下方，留空則不顯示；最多 100 字）</div></td></tr>
        <tr><th></th><td><a class="easyui-linkbutton" icon="icon-ok" data-site="save">保存名稱</a>
            <a class="easyui-linkbutton" icon="icon-undo" plain="true" data-site="reset">恢復默認名稱</a></td></tr>
        <tr><th>首頁 logo</th><td><div class="pm-site-logo" style="margin:0 0 6px 0;"></div>
            <a class="easyui-linkbutton" icon="icon-add" plain="true" data-site="up">上傳 / 更換 logo</a>
            <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-site="del">刪除 logo</a>
            <div class="pm-note" style="margin:4px 0 0 0;">JPG / PNG / GIF，不超過 2MB；建議透明背景 PNG，高度約 120 像素。顯示在登錄頁名稱上方和系統左上角名稱左側；刪除後只顯示文字。</div></td></tr>
    </table>
</div>
</div>
<div title="用戶權限" style="overflow:auto;">
<form class="pm-box pm-panel-form" onsubmit="return false;">
    <h4>普通用戶權限</h4>
    <table class="pm-detail" style="max-width:860px;">
        <tr><th>普通用戶刪除報審記錄</th><td><?php echo $radio('doc_user_del'); ?>
            <div class="pm-note" style="margin:4px 0 0 0;">關閉（默認）：普通用戶「我的文件」沒有「刪除」功能，只有 admin、xadmin 可刪除報審記錄；開啟：普通用戶可刪除自己創建的擬稿文件。</div></td></tr>
        <tr><th>審批文件編號釋放</th><td><?php echo $radio('doc_no_release'); ?>
            <div class="pm-note" style="margin:4px 0 0 0;">開啟（默認）：審批文件被刪除後，其「文件編號」釋放出來，新增審批文件時優先使用最小的空缺編號；關閉：已刪除文件的編號不再使用，新文件按流水號順延。</div></td></tr>
        <tr><th></th><td><a class="easyui-linkbutton pm-panel-save" icon="icon-ok">保存設置</a></td></tr>
    </table>
</form>
</div>
<div title="用戶菜單顯示" style="overflow:auto;">
<form class="pm-box pm-panel-form" onsubmit="return false;">
    <h4>普通用戶菜單訪問權限 <span class="pm-note" style="font-weight:normal;margin-left:10px;">關閉後普通用戶看不到對應菜單項，也不能訪問該功能；管理員不受影響。</span></h4>
    <table class="pm-detail" style="max-width:860px;">
        <?php foreach ($menuGroups as $g => $pages): ?>
        <tr><th><?php echo h($g); ?></th><td>
            <?php foreach ($pages as $pg): $k = 'menu_' . $pg; $v = panel_get($k); ?>
            <span style="display:inline-block;min-width:200px;margin:2px 0;"><b style="display:inline-block;width:70px;font-weight:normal;"><?php echo h($menuNames[$pg]); ?></b>
                <label class="pm-radio"><input type="radio" name="<?php echo $k; ?>" value="1"<?php echo $v ? ' checked="checked"' : ''; ?>/>開啟</label>
                <label class="pm-radio"><input type="radio" name="<?php echo $k; ?>" value="0"<?php echo $v ? '' : ' checked="checked"'; ?>/>關閉</label></span>
            <?php endforeach; ?>
        </td></tr>
        <?php endforeach; ?>
        <tr><th></th><td><a class="easyui-linkbutton pm-panel-save" icon="icon-ok">保存設置</a>
            <a class="easyui-linkbutton pm-panel-all" icon="icon-redo" plain="true" data-v="1">全部開啟</a></td></tr>
    </table>
</form>
<form class="pm-box" id="<?php echo $uid; ?>_um" onsubmit="return false;">
    <h4>按用戶設置 <span class="pm-note" style="font-weight:normal;margin-left:10px;">可為每個普通用戶單獨開啟或關閉每個菜單項，優先於上面的全局設置；「跟隨默認」即按全局設置。</span></h4>
    <table class="pm-detail" style="max-width:960px;">
        <tr><th>用戶</th><td><select name="user_id" style="width:300px;"><option value="">請選擇用戶</option></select>
            <span class="pm-note pm-um-info" style="margin-left:10px;"></span></td></tr>
        <?php foreach ($menuGroups as $g => $pages): ?>
        <tr><th><?php echo h($g); ?></th><td>
            <?php foreach ($pages as $pg): $k = 'menu_' . $pg; ?>
            <span style="display:inline-block;min-width:300px;margin:2px 0;"><b style="display:inline-block;width:70px;font-weight:normal;"><?php echo h($menuNames[$pg]); ?></b>
                <label class="pm-radio"><input type="radio" name="<?php echo $k; ?>" value=""/>跟隨默認<span class="pm-um-def" data-k="<?php echo $pg; ?>"></span></label>
                <label class="pm-radio"><input type="radio" name="<?php echo $k; ?>" value="1"/>開啟</label>
                <label class="pm-radio"><input type="radio" name="<?php echo $k; ?>" value="0"/>關閉</label></span>
            <?php endforeach; ?>
        </td></tr>
        <?php endforeach; ?>
        <tr><th></th><td><a class="easyui-linkbutton pm-um-save" icon="icon-ok">保存該用戶設置</a>
            <a class="easyui-linkbutton pm-um-all" icon="icon-redo" plain="true">全部跟隨默認</a></td></tr>
    </table>
</form>
</div>
<div title="系統語言" style="overflow:auto;">
<form class="pm-box pm-panel-form" onsubmit="return false;">
    <h4>系統語言</h4>
    <table class="pm-detail" style="max-width:860px;">
        <?php foreach (panel_lang_defs() as $lk => $lt): ?>
        <tr><th><?php echo h($lt); ?></th><td><?php echo $radio('lang_' . $lk); ?></td></tr>
        <?php endforeach; ?>
        <tr><th></th><td><div class="pm-note" style="margin:0 0 6px 0;">開啟的語言會顯示在登錄頁和系統右上角供用戶切換，至少須開啟一種；英文、葡文目前翻譯菜單、按鈕和常用欄目，內容數據保持原文。</div>
            <a class="easyui-linkbutton pm-panel-save" icon="icon-ok">保存設置</a></td></tr>
    </table>
</form>
</div>
<div title="附件限制">
    <div id="<?php echo $uid; ?>_up_tb" class="search-div"><div class="search-toolbar"><span style="float:left;">
        <span style="margin:0 6px 0 4px;">默認上傳附件大小：</span><input type="text" class="pm-up-def" style="width:70px;" value="<?php echo upload_default_mb(); ?>"/> MB
        <a class="easyui-linkbutton" icon="icon-ok" plain="true" data-u="def">保存默認</a>
        <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-u="set">設置所選用戶</a>
        <a class="easyui-linkbutton" icon="icon-undo" plain="true" data-u="reset">所選用戶跟隨默認</a>
        <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-u="reload">刷新</a>
    </span><span style="float:right;color:#888;line-height:28px;padding-right:8px;">每個附件的最大大小，0 MB 為無限制（仍受服務器上傳上限 <?php echo h(ini_get('upload_max_filesize')); ?> 限制）；可按住 Ctrl 多選用戶</span></div></div>
    <table id="<?php echo $uid; ?>_up_dg" toolbar="#<?php echo $uid; ?>_up_tb"></table>
</div>
<div title="AI識庫" style="overflow:auto;">
<?php require_once __DIR__ . '/../inc/ai.php'; $aic = ai_cfg(); $aiDef = ai_defaults(); ?>
<form class="pm-box" id="<?php echo $uid; ?>_ai" onsubmit="return false;" autocomplete="off">
    <h4>AI識庫 API 設置 <span class="pm-note" style="font-weight:normal;margin-left:10px;">用戶在「工程實務 → AI識庫」根據「網盤資料 → 公司文件」與 AI 對話。支持 DeepSeek 等 OpenAI 兼容接口。</span></h4>
    <table class="pm-detail" style="max-width:860px;">
        <tr><th>API 地址</th><td><input type="text" name="url" style="width:360px;" value="<?php echo h($aic['url']); ?>" placeholder="<?php echo h($aiDef['url']); ?>"/></td></tr>
        <tr><th>模型</th><td><input type="text" name="model" style="width:200px;" value="<?php echo h($aic['model']); ?>" placeholder="<?php echo h($aiDef['model']); ?>"/>
            <span class="pm-note">DeepSeek 可填 deepseek-flash（快、便宜）或 deepseek-v4-pro</span></td></tr>
        <tr><th>API Key</th><td><input type="password" name="key" style="width:360px;" value="" autocomplete="new-password" placeholder="<?php echo $aic['key'] !== '' ? '已設置，不修改請留空' : '尚未設置'; ?>"/>
            <span class="pm-ai-km" style="color:#555;margin-left:6px;"><?php echo h(ai_mask($aic['key'])); ?></span>
            <div class="pm-note" style="margin:4px 0 0 0;">Key 只保存在服務器數據庫中，不會發送到用戶瀏覽器；頁面只顯示前後幾位。</div></td></tr>
        <tr><th>Tracking ID</th><td><input type="text" name="track" style="width:360px;" value="<?php echo h($aic['track']); ?>"/>
            <div class="pm-note" style="margin:4px 0 0 0;">可選；填寫後作為請求的用戶標識（user）發送給 AI 服務，便於在服務商後台區分用量。</div></td></tr>
        <tr><th></th><td><a class="easyui-linkbutton" icon="icon-ok" data-ai="save">保存設置</a> <a class="easyui-linkbutton" icon="icon-search" data-ai="test">測試連接</a>
            <span class="pm-ai-res" style="margin-left:8px;color:#2e7d32;"></span></td></tr>
    </table>
</form>
</div>
<div title="維保合約" style="overflow:auto;">
<form class="pm-box" id="<?php echo $uid; ?>_mt" onsubmit="return false;">
    <h4>維保合約到期提醒</h4>
    <table class="pm-detail" style="max-width:860px;">
        <tr><th>提醒天數</th><td>合約到期前 <input type="text" name="days" style="width:70px;" value="<?php echo maint_days(); ?>"/> 天開始提醒
            <div class="pm-note" style="margin:4px 0 0 0;">默認 30 天（約 1 個月）。到期前該天數內的合約在「工程實務 → 維保合約」以紅色字體高亮顯示，並計入底部待辦數和「消息提醒」；填 0 表示只在到期當天提醒。已過期的合約始終以紅色顯示。</div></td></tr>
        <tr><th></th><td><a class="easyui-linkbutton" icon="icon-ok" data-mt="save">保存設置</a></td></tr>
    </table>
</form>
</div>
<div title="設備管理人">
    <div id="<?php echo $uid; ?>_em_tb" class="search-div"><div class="search-toolbar"><span style="float:left;">
        <a class="easyui-linkbutton" icon="icon-ok" plain="true" data-em="on">設為設備管理人</a>
        <a class="easyui-linkbutton" icon="icon-cancel" plain="true" data-em="off">取消設備管理人</a>
        <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-em="reload">刷新</a>
    </span><span style="float:right;color:#888;line-height:28px;padding-right:8px;">設備管理人負責維護「工程實務 → 設備管理」的設備資料，審批借用申請並確認歸還；可指定多人，可按住 Ctrl 多選用戶</span></div></div>
    <table id="<?php echo $uid; ?>_em_dg" toolbar="#<?php echo $uid; ?>_em_tb"></table>
</div>
<div title="論壇分享">
    <div id="<?php echo $uid; ?>_fs_tb" class="search-div"><div class="search-toolbar"><span style="float:left;">
        <a class="easyui-linkbutton" icon="icon-ok" plain="true" data-fs="on">開啟貼子分享</a>
        <a class="easyui-linkbutton" icon="icon-cancel" plain="true" data-fs="off">關閉貼子分享</a>
        <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-fs="reload">刷新</a>
    </span><span style="float:right;color:#888;line-height:28px;padding-right:8px;">開啟後，該用戶在「工程論壇」貼子頁可按「分享」複製貼子鏈接；打開鏈接的人須登錄並有論壇權限才能查看。默認關閉，管理員始終可分享；可按住 Ctrl 多選用戶</span></div></div>
    <table id="<?php echo $uid; ?>_fs_dg" toolbar="#<?php echo $uid; ?>_fs_tb"></table>
</div>
<div title="安全管理員">
    <div id="<?php echo $uid; ?>_so_tb" class="search-div"><div class="search-toolbar"><span style="float:left;">
        <span style="margin:0 4px;">項目：</span><select class="pm-so-proj" style="width:220px;"><option value="">全部項目</option></select>
        <a class="easyui-linkbutton" icon="icon-add" plain="true" data-so="add">指定安全管理員</a>
        <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-so="role">修改角色</a>
        <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-so="del">取消</a>
        <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-so="reload">刷新</a>
    </span><span style="float:right;color:#888;line-height:28px;padding-right:8px;">安全主任、安全督導員可在「安全管理 → 安全整改」對所負責的項目發出整改單並確認整改結果；每個項目可指定多人</span></div></div>
    <table id="<?php echo $uid; ?>_so_dg" toolbar="#<?php echo $uid; ?>_so_tb"></table>
</div>
<div title="自定義封面">
    <div id="<?php echo $uid; ?>_ct_tb" class="search-div"><div class="search-toolbar"><span style="float:left;">
        <a class="easyui-linkbutton" icon="icon-add" plain="true" data-ct="add">新增模板</a>
        <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-ct="edit">修改模板</a>
        <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-ct="del">刪除</a>
        <a class="easyui-linkbutton" icon="icon-print" plain="true" data-ct="print">預覽 / 打印 A4</a>
        <a class="easyui-linkbutton" icon="icon-undo" plain="true" data-ct="reset">恢復默認</a>
        <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-ct="reload">刷新</a>
    </span><span style="float:right;color:#888;line-height:28px;padding-right:8px;">按審批類型代碼對應文件；該類型文件的「編輯封面」與「打印封面」使用此模板。工程、編號、致/由、事由、內容、簽署、審批意見與結論為固定欄位</span></div></div>
    <table id="<?php echo $uid; ?>_ct_dg" toolbar="#<?php echo $uid; ?>_ct_tb"></table>
</div>
<div title="項目文件頁眉">
    <div id="<?php echo $uid; ?>_hd_tb" class="search-div"><div class="search-toolbar"><span style="float:left;">
        <a class="easyui-linkbutton" icon="icon-add" plain="true" data-h="up">上傳 / 更換頁眉圖片</a>
        <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-h="del">刪除頁眉圖片</a>
        <a class="easyui-linkbutton" icon="icon-reload" plain="true" data-h="reload">刷新</a>
    </span><span style="float:right;color:#888;line-height:28px;padding-right:8px;">打印審批文件封面（A4）時，頁眉圖片顯示在頂部並鋪滿頁寬；項目未設置時使用默認頁眉，都沒有則不顯示頁眉</span></div></div>
    <table id="<?php echo $uid; ?>_hd_dg" toolbar="#<?php echo $uid; ?>_hd_tb"></table>
</div>
<?php foreach (array('type' => '審批類型', 'disc' => '專業分類') as $k => $t): ?>
<div title="工程設置 - 文件分類：<?php echo $t; ?>">
    <div id="<?php echo $uid . '_' . $k; ?>_tb" class="search-div"><div class="search-toolbar"><span style="float:left;">
        <a class="easyui-linkbutton" icon="icon-add" plain="true" data-k="<?php echo $k; ?>" data-a="add">新增<?php echo $t; ?></a>
        <a class="easyui-linkbutton" icon="icon-edit" plain="true" data-k="<?php echo $k; ?>" data-a="edit">修改</a>
        <a class="easyui-linkbutton" icon="icon-remove" plain="true" data-k="<?php echo $k; ?>" data-a="del">刪除</a>
        <a class="easyui-linkbutton" icon="icon-up" plain="true" data-k="<?php echo $k; ?>" data-a="up">上移</a>
        <a class="easyui-linkbutton" icon="icon-down" plain="true" data-k="<?php echo $k; ?>" data-a="down">下移</a>
    </span><span style="float:right;color:#888;line-height:28px;padding-right:8px;">代碼用於文件編號（工程英文名-審批類型代碼-流水號）；已被文件使用的分類不能刪除</span></div></div>
    <table id="<?php echo $uid . '_' . $k; ?>_dg" toolbar="#<?php echo $uid . '_' . $k; ?>_tb"></table>
</div>
<?php endforeach; ?>
</div>
<script type="text/javascript">
$(function(){
    var U = '#<?php echo $uid; ?>';
    var names = {type: '審批類型', disc: '專業分類'};
    $.each(['type', 'disc'], function(i, k){
        var cols = [{field: 'code', title: '代碼', width: 90, align: 'center'}, {field: 'name', title: '名稱', width: 160}];
        if (k === 'type') cols.push({field: 'name_en', title: '英文名稱（封面標題）', width: 220});
        cols.push({field: 'remark', title: '說明', width: 220}, {field: 'doc_count', title: '已用文件數', width: 80, align: 'center'});
        PM.grid(U + '_' + k + '_dg', {url: 'api/dict.php?act=list&kind=' + k, pagination: false, columns: [cols]});
    });
    var up = U + '_up_dg', mbText = function(v){ return v === 0 || v === '0' ? '無限制' : v + ' MB'; };
    PM.grid(up, {url: 'api/panel.php?act=upload_list', pagination: false, singleSelect: false, columns: [[
        {field: 'ck', checkbox: true},
        {field: 'username', title: '用戶名', width: 120},
        {field: 'real_name', title: '姓名', width: 120},
        {field: 'role_name', title: '角色', width: 120},
        {field: 'upload_mb', title: '單獨設置', width: 110, align: 'center', formatter: function(v){ return v === null || v === undefined ? '<span style="color:#999">跟隨默認</span>' : mbText(v); }},
        {field: 'limit_mb', title: '實際限制', width: 110, align: 'center', formatter: function(v){ return mbText(v); }}
    ]], onLoadSuccess: function(d){ if (d && d.default_mb !== undefined) $(U + '_up_tb .pm-up-def').val(d.default_mb); }});
    $(U + '_tabs').on('click', 'a[data-u]', function(){
        var a = $(this).data('u');
        if (a === 'reload') return PM.reload(up);
        if (a === 'def') return PM.post('api/panel.php?act=upload_default', {mb: $.trim($(U + '_up_tb .pm-up-def').val())}, function(){ PM.reload(up); });
        var rows = $(up).datagrid('getSelections');
        if (!rows.length) return PM.alert('請先勾選用戶');
        var ids = $.map(rows, function(r){ return r.id; }).join(',');
        if (a === 'reset') return PM.post('api/panel.php?act=upload_user', {ids: ids, mb: ''}, function(){ PM.reload(up); });
        PM.form({title: '設置上傳附件大小（' + rows.length + ' 個用戶）', width: 460, url: 'api/panel.php?act=upload_user', extra: {ids: ids},
            data: {mb: rows.length === 1 && rows[0].upload_mb !== null ? rows[0].upload_mb : ''},
            fields: [{name: 'mb', label: '附件大小(MB)', hint: '0 為無限制；留空則跟隨默認'}], onOk: function(){ PM.reload(up); }});
    });
    var em = U + '_em_dg';
    PM.grid(em, {url: 'api/panel.php?act=equip_mgr_list', pagination: false, singleSelect: false, columns: [[
        {field: 'ck', checkbox: true},
        {field: 'username', title: '用戶名', width: 120},
        {field: 'real_name', title: '姓名', width: 120},
        {field: 'role_name', title: '角色', width: 120},
        {field: 'status', title: '帳號狀態', width: 80, align: 'center', formatter: function(v){ return v == 1 ? '啟用' : '<span style="color:#999">停用</span>'; }},
        {field: 'is_mgr', title: '設備管理人', width: 100, align: 'center', formatter: function(v){ return v == 1 ? '<b style="color:#1a7f37">是</b>' : '<span style="color:#999">否</span>'; }}
    ]]});
    $(U + '_tabs').on('click', 'a[data-em]', function(){
        var a = $(this).data('em');
        if (a === 'reload') return PM.reload(em);
        var rows = $(em).datagrid('getSelections');
        if (!rows.length) return PM.alert('請先勾選用戶');
        PM.post('api/panel.php?act=equip_mgr_set', {ids: $.map(rows, function(r){ return r.id; }).join(','), on: a === 'on' ? 1 : 0}, function(){ PM.reload(em); });
    });
    var site = $(U + '_site');
    function siteShow(d) {
        site.find('input[name=name]').val(d.name);
        site.find('input[name=sub]').val(d.sub);
        site.find('.pm-site-logo').html(d.logo ? '<img src="' + PM.esc(d.logo) + '" style="max-height:90px;max-width:300px;border:1px solid #ddd;padding:4px;background:#fff;"/> <span style="color:#888;">' + PM.esc(d.logo_name) + '</span>' : '<span style="color:#999">未上傳（只顯示文字）</span>');
        var $top = $(window.top.document).find('.pm-logo');
        if ($top.length) {
            $top.find('.pm-logo-name').text(d.name);
            $top.find('img').remove();
            if (d.logo) $top.prepend($('<img alt=""/>').attr('src', d.logo));
            window.top.document.title = d.name;
        }
    }
    PM.post('api/panel.php?act=site_get', {}, siteShow);
    site.on('click', 'a[data-site]', function(){
        var a = $(this).data('site');
        if (a === 'save') return PM.post('api/panel.php?act=site_save', {name: $.trim(site.find('input[name=name]').val()), sub: $.trim(site.find('input[name=sub]').val())}, siteShow);
        if (a === 'reset') return PM.confirm('確定把網站名稱和副標題恢復為默認嗎？', function(){ PM.post('api/panel.php?act=site_reset', {}, siteShow); });
        if (a === 'del') return PM.confirm('確定刪除首頁 logo 嗎？', function(){ PM.post('api/panel.php?act=site_logo_delete', {}, siteShow); });
        PM.form({title: '上傳首頁 logo', width: 560, url: 'api/panel.php?act=site_logo_upload',
            fields: [{name: 'logo', label: 'logo 圖片', type: 'custom', render: function($el){
                $('<input type="file" name="f_logo[]" accept=".jpg,.jpeg,.png,.gif"/>').appendTo($el);
            }, getValue: function(){ return ''; }, hint: 'JPG / PNG / GIF，不超過 2MB，上傳後替換原有 logo'}],
            onOk: function(res){ siteShow(res); }});
    });
    var fs = U + '_fs_dg';
    PM.grid(fs, {url: 'api/panel.php?act=fshare_list', pagination: false, singleSelect: false, columns: [[
        {field: 'ck', checkbox: true},
        {field: 'username', title: '用戶名', width: 120},
        {field: 'real_name', title: '姓名', width: 120},
        {field: 'role_name', title: '角色', width: 120},
        {field: 'status', title: '帳號狀態', width: 80, align: 'center', formatter: function(v){ return v == 1 ? '啟用' : '<span style="color:#999">停用</span>'; }},
        {field: 'share', title: '貼子分享', width: 100, align: 'center', formatter: function(v){ return v == 1 ? '<b style="color:#1a7f37">開</b>' : '<span style="color:#999">關</span>'; }}
    ]]});
    $(U + '_tabs').on('click', 'a[data-fs]', function(){
        var a = $(this).data('fs');
        if (a === 'reload') return PM.reload(fs);
        var rows = $(fs).datagrid('getSelections');
        if (!rows.length) return PM.alert('請先勾選用戶');
        PM.post('api/panel.php?act=fshare_set', {ids: $.map(rows, function(r){ return r.id; }).join(','), on: a === 'on' ? 1 : 0}, function(){ PM.reload(fs); });
    });
    var so = U + '_so_dg', SO = {roles: {}, projects: [], users: []}, soProj = $(U + '_so_tb .pm-so-proj');
    function soPText(p) { return (p.code ? p.code + ' ' : '') + p.name; }
    PM.grid(so, {url: 'api/panel.php?act=so_list', pagination: false, singleSelect: false, columns: [[
        {field: 'ck', checkbox: true},
        {field: 'project_name', title: '項目', width: 240, formatter: function(v, r){ return PM.esc(soPText({code: r.project_code, name: v})); }},
        {field: 'role_text', title: '安全管理員角色', width: 110, align: 'center', formatter: function(v, r){ return '<b style="color:' + (r.role == 1 ? '#1565c0' : '#b26a00') + '">' + PM.esc(v) + '</b>'; }},
        {field: 'username', title: '用戶名', width: 110},
        {field: 'real_name', title: '姓名', width: 110},
        {field: 'role_name', title: '系統角色', width: 110},
        {field: 'status', title: '帳號狀態', width: 80, align: 'center', formatter: function(v){ return v == 1 ? '啟用' : '<span style="color:#999">停用</span>'; }},
        {field: 'created_at', title: '指定時間', width: 140, align: 'center'}
    ]], loadFilter: function(d){
        if (d && d.roles) {
            SO = d;
            if (soProj.find('option').length === 1) $.each(d.projects, function(i, p){ $('<option/>').val(p.id).text(soPText(p)).appendTo(soProj); });
        }
        return d;
    }});
    soProj.change(function(){ $(so).datagrid('load', {project_id: this.value}); });
    function soRoleOpts() { return $.map(SO.roles, function(t, k){ return {value: k, text: t}; }); }
    $(U + '_tabs').on('click', 'a[data-so]', function(){
        var a = $(this).data('so');
        if (a === 'reload') return PM.reload(so);
        if (a === 'add') {
            if (!SO.projects.length) return PM.alert('請先在「工程信息」建立項目');
            var up = PM.userPicker(SO.users, []);
            return PM.form({title: '指定安全管理員', width: 680, url: 'api/panel.php?act=so_save', data: {project_id: soProj.val() || '', role: '1'},
                fields: [
                    {name: 'project_id', label: '項目', type: 'select', required: true, options: [{value: '', text: '請選擇項目'}].concat($.map(SO.projects, function(p){ return {value: p.id, text: soPText(p)}; }))},
                    {name: 'role', label: '角色', type: 'select', options: soRoleOpts()},
                    {name: 'user_ids', label: '用戶', type: 'custom', render: up.render, getValue: up.getValue, hint: '可多選；已是該項目安全管理員的用戶會改為所選角色'}
                ], onOk: function(){ PM.reload(so); }});
        }
        var rows = $(so).datagrid('getSelections');
        if (!rows.length) return PM.alert('請先勾選安全管理員');
        if (a === 'del') return PM.confirm('確定取消所選 ' + rows.length + ' 名安全管理員嗎？已發出的整改單保留。', function(){
            PM.post('api/panel.php?act=so_delete', {keys: $.map(rows, function(r){ return r.project_id + '-' + r.user_id; }).join(',')}, function(){ PM.reload(so); });
        });
        if (a === 'role') {
            if (rows.length !== 1) return PM.alert('請選擇一名安全管理員');
            var r = rows[0];
            PM.form({title: '修改角色 - ' + (r.real_name || r.username), width: 480, url: 'api/panel.php?act=so_save', extra: {project_id: r.project_id, user_ids: r.user_id},
                data: {role: String(r.role), p: soPText({code: r.project_code, name: r.project_name})},
                fields: [{name: 'p', label: '項目', type: 'static'}, {name: 'role', label: '角色', type: 'select', options: soRoleOpts()}], onOk: function(){ PM.reload(so); }});
        }
    });
    var ct = U + '_ct_dg', CT = {types: {}, field_types: {}};
    PM.grid(ct, {url: 'api/panel.php?act=tpl_list', pagination: false, columns: [[
        {field: 'type_code', title: '審批類型代碼', width: 90, align: 'center'},
        {field: 'type_name', title: '對應審批類型', width: 110, formatter: function(v){ return v ? PM.esc(v) : '<span style="color:#d93025">未建立該類型</span>'; }},
        {field: 'title_en', title: '英文標題', width: 240},
        {field: 'title_cn', title: '中文標題', width: 160},
        {field: 'field_count', title: '專屬欄位數', width: 80, align: 'center'},
        {field: 'status', title: '狀態', width: 60, align: 'center', formatter: function(v){ return parseInt(v, 10) ? '啟用' : '<span style="color:#999">停用</span>'; }},
        {field: 'updated_at', title: '更新時間', width: 140, align: 'center'}
    ]], loadFilter: function(d){ if (d && d.types) { CT.types = d.types; CT.field_types = d.field_types; } return d; },
        onDblClickRow: function(i, r){ tplEdit(r); }});
    function fieldEditor(list) {
        var $box, rows = $.map(list || [], function(f){ return $.extend({}, f); });
        function draw() {
            $box.empty();
            var $t = $('<table class="pm-detail" style="width:100%;"/>').appendTo($box);
            $t.append('<tr><th style="width:24%">欄位名稱</th><th style="width:15%">類型</th><th>勾選項選項（用 | 分隔）</th><th style="width:7%">整行</th><th style="width:96px">操作</th></tr>');
            $.each(rows, function(i, f){
                var $tr = $('<tr/>').appendTo($t);
                $('<td/>').append($('<input type="text" style="width:95%"/>').val(f.label).on('input', function(){ f.label = this.value; })).appendTo($tr);
                var $s = $('<select style="width:95%"/>');
                $.each(CT.field_types, function(k, t){ $('<option/>').val(k).text(t).appendTo($s); });
                $s.val(f.type || 'text').change(function(){ f.type = this.value; draw(); });
                $('<td/>').append($s).appendTo($tr);
                $('<td/>').append(f.type === 'check' ? $('<input type="text" style="width:97%"/>').val((f.options || []).join(' | ')).on('input', function(){
                    f.options = $.map(this.value.split('|'), function(x){ x = $.trim(x); return x ? x : null; });
                }) : '<span style="color:#999">—</span>').appendTo($tr);
                $('<td style="text-align:center"/>').append(f.type === 'check' || f.type === 'textarea' ? '是' : $('<input type="checkbox"/>').prop('checked', !!parseInt(f.wide, 10)).change(function(){ f.wide = this.checked ? 1 : 0; })).appendTo($tr);
                var $op = $('<td style="white-space:nowrap"/>').appendTo($tr);
                $('<a href="javascript:;" title="上移">↑</a>').click(function(){ if (i > 0) { rows.splice(i - 1, 0, rows.splice(i, 1)[0]); draw(); } }).appendTo($op);
                $op.append(' ');
                $('<a href="javascript:;" title="下移">↓</a>').click(function(){ if (i < rows.length - 1) { rows.splice(i + 1, 0, rows.splice(i, 1)[0]); draw(); } }).appendTo($op);
                $op.append(' ');
                $('<a href="javascript:;" style="color:#d93025">刪除</a>').click(function(){ rows.splice(i, 1); draw(); }).appendTo($op);
            });
            $('<a href="javascript:;" class="btn btn-small" style="margin-top:6px;">+ 新增欄位</a>').click(function(){ rows.push({label: '', type: 'text', wide: 0, options: []}); draw(); }).appendTo($box);
        }
        return {render: function($el){ $box = $el; draw(); }, getValue: function(){ return JSON.stringify(rows); }};
    }
    function tplEdit(row) {
        var fe = fieldEditor(row ? row.fields : [{key: 'category', label: '專業 Category', type: 'check', wide: 1, options: ['土木 Civil', '建築 Architectural', '機電 E&M', '屋宇設備 BS', '一般 General', '其它 Others']}]);
        var types = $.map(CT.types, function(n, c){ return c + ' ' + n; }).join('、');
        PM.form({title: (row ? '修改' : '新增') + '封面模板', width: 900, url: 'api/panel.php?act=tpl_save', extra: {id: row ? row.id : 0},
            data: row ? $.extend({}, row, {status: String(row.status)}) : {status: '1'},
            fields: [
                {name: 'type_code', label: '審批類型代碼', required: true, hint: '現有審批類型：' + (types || '無')},
                {name: 'title_en', label: '英文標題', placeholder: '例如：Method Statement'},
                {name: 'title_cn', label: '中文標題', placeholder: '例如：施工方案呈交表'},
                {name: 'fields', label: '專屬欄位', type: 'custom', render: fe.render, getValue: fe.getValue},
                {name: 'statement', label: '申報聲明', type: 'textarea', rows: 2, hint: '封面未填寫申報聲明時顯示此文字'},
                {name: 'status', label: '狀態', type: 'select', options: [{value: '1', text: '啟用'}, {value: '0', text: '停用（該類型使用原通用封面）'}]}
            ],
            onOk: function(){ PM.reload(ct); }});
    }
    $(U + '_tabs').on('click', 'a[data-ct]', function(){
        var a = $(this).data('ct');
        if (a === 'reload') return PM.reload(ct);
        if (a === 'add') return tplEdit(null);
        var r = PM.selected(ct);
        if (!r) return;
        if (a === 'edit') return tplEdit(r);
        if (a === 'print') return window.open('cover.php?tpl=' + parseInt(r.id, 10));
        if (a === 'del') return PM.confirm('確定刪除「' + r.type_code + '」封面模板嗎？刪除後該類型文件使用原通用封面，已填寫的封面內容保留。', function(){ PM.post('api/panel.php?act=tpl_delete', {id: r.id}, function(){ PM.reload(ct); }); });
        if (a === 'reset') {
            if (!r.has_default) return PM.alert('該模板沒有默認設置');
            PM.confirm('確定把「' + r.type_code + '」恢復為默認模板嗎？', function(){ PM.post('api/panel.php?act=tpl_reset', {id: r.id}, function(){ PM.reload(ct); }); });
        }
    });
    var hd = U + '_hd_dg';
    PM.grid(hd, {url: 'api/panel.php?act=header_list', pagination: false, nowrap: false, columns: [[
        {field: 'code', title: '工程編號', width: 150},
        {field: 'name', title: '工程名稱', width: 220},
        {field: 'file_id', title: '頁眉圖片', width: 460, formatter: function(v){
            return v ? '<a href="api/file.php?id=' + v + '&inline=1" target="_blank"><img src="api/file.php?id=' + v + '&inline=1" style="max-width:440px;max-height:60px;margin:3px 0;border:1px solid #ddd;"/></a>' : '<span style="color:#999">未設置</span>';
        }},
        {field: 'file_name', title: '圖片文件', width: 160},
        {field: 'user_name', title: '上傳人', width: 80, align: 'center'},
        {field: 'uploaded_at', title: '上傳時間', width: 140, align: 'center'}
    ]]});
    $(U + '_tabs').on('click', 'a[data-h]', function(){
        var a = $(this).data('h');
        if (a === 'reload') return PM.reload(hd);
        var r = PM.selected(hd);
        if (!r) return;
        var title = r.id ? (r.code + ' ' + r.name) : '默認頁眉';
        if (a === 'up') {
            PM.form({title: '上傳頁眉圖片 - ' + title, width: 560, url: 'api/panel.php?act=header_upload', extra: {project_id: r.id},
                fields: [{name: 'img', label: '頁眉圖片', type: 'custom', render: function($el){
                    $('<input type="file" name="f_img[]" accept=".jpg,.jpeg,.png,.gif"/>').appendTo($el);
                }, getValue: function(){ return ''; }, hint: 'JPG / PNG / GIF，不超過 5MB；建議寬高比約 6:1（例如 1800×300 像素），上傳後替換原有圖片'}],
                onOk: function(){ PM.reload(hd); }});
        } else if (a === 'del') {
            if (!r.file_id) return PM.alert('該項目未設置頁眉圖片');
            PM.confirm('確定刪除「' + title + '」的頁眉圖片嗎？', function(){ PM.post('api/panel.php?act=header_delete', {project_id: r.id}, function(){ PM.reload(hd); }); });
        }
    });
    function dictEdit(k, row) {
        var fields = [{name: 'code', label: '代碼', required: true, placeholder: k === 'type' ? '例如：MAT' : '例如：FS'}, {name: 'name', label: '名稱', required: true}];
        if (k === 'type') fields.push({name: 'name_en', label: '英文名稱', placeholder: '例如：Materials Approval Form', hint: '用於文件封面標題'});
        fields.push({name: 'remark', label: '說明', type: 'textarea', rows: 2});
        PM.form({title: (row ? '修改' : '新增') + names[k], width: 520, data: row || {}, url: 'api/dict.php?act=save&kind=' + k, extra: {id: row ? row.id : 0},
            fields: fields, onOk: function(){ PM.reload(U + '_' + k + '_dg'); }});
    }
    $(U + '_tabs').on('click', 'a[data-a]', function(){
        var k = $(this).data('k'), a = $(this).data('a'), dg = U + '_' + k + '_dg';
        if (a === 'add') return dictEdit(k, null);
        var r = PM.selected(dg);
        if (!r) return;
        if (a === 'edit') dictEdit(k, r);
        else if (a === 'del') PM.confirm('確定刪除「' + r.code + ' ' + r.name + '」嗎？', function(){ PM.post('api/dict.php?act=delete&kind=' + k, {id: r.id}, function(){ PM.reload(dg); }); });
        else PM.post('api/dict.php?act=move&kind=' + k, {id: r.id, dir: a}, function(){ $(dg).datagrid('reload'); });
    });
    var um = $(U + '_um'), umSel = um.find('select[name=user_id]');
    function umUsers(keep) {
        PM.post('api/panel.php?act=umenu_users', {}, function(res){
            umSel.find('option:gt(0)').remove();
            $.each(res.rows, function(i, u){
                var t = (u.real_name ? u.real_name + '（' + u.username + '）' : u.username) + (u.role_name ? ' - ' + u.role_name : '')
                    + (u.status == 1 ? '' : ' [停用]') + (u.custom ? ' ★ 已單獨設置 ' + u.custom + ' 項' : '');
                $('<option/>').val(u.id).text(t).appendTo(umSel);
            });
            umSel.val(keep || '');
        });
    }
    function umLoad() {
        var id = umSel.val();
        um.find('input[type=radio]').prop('checked', false).prop('disabled', !id);
        um.find('.pm-um-def').text(''); um.find('.pm-um-info').text('');
        if (!id) return;
        PM.post('api/panel.php?act=umenu_get', {user_id: id}, function(res){
            var n = 0;
            $.each(res.global, function(k, v){
                um.find('.pm-um-def[data-k=' + k + ']').text('（' + (v ? '開' : '關') + '）');
                var o = res.own.hasOwnProperty(k) ? String(res.own[k]) : '';
                if (o !== '') n++;
                um.find('input[name=menu_' + k + '][value="' + o + '"]').prop('checked', true);
            });
            um.find('.pm-um-info').text(n ? '已單獨設置 ' + n + ' 項' : '全部跟隨默認');
        });
    }
    umSel.change(umLoad);
    um.find('input[type=radio]').prop('disabled', true);
    umUsers();
    um.on('click', '.pm-um-all', function(){ if (umSel.val()) um.find('input[type=radio][value=""]').prop('checked', true); });
    um.on('click', '.pm-um-save', function(){
        var id = umSel.val();
        if (!id) return PM.alert('請先選擇用戶');
        PM.post('api/panel.php?act=umenu_save', um.serialize(), function(){ umUsers(id); umLoad(); });
    });
    $(U + '_ai').on('click', 'a[data-ai]', function(){
        var f = $(U + '_ai'), res = f.find('.pm-ai-res');
        if ($(this).data('ai') === 'save') {
            PM.post('api/panel.php?act=ai_save', f.serialize(), function(r){ f.find('input[name=key]').val('').attr('placeholder', r.key_mask ? '已設置，不修改請留空' : '尚未設置'); f.find('.pm-ai-km').text(r.key_mask || ''); });
        } else {
            res.css('color', '#888').text('正在測試…');
            $.ajax({url: 'api/panel.php?act=ai_test', type: 'POST', dataType: 'json', timeout: 120000}).done(function(r){
                res.css('color', r && r.ok ? '#2e7d32' : '#d93025').text(r && r.msg ? r.msg : '測試失敗');
            }).fail(function(x){ res.css('color', '#d93025').text(x.responseJSON && x.responseJSON.msg ? x.responseJSON.msg : '測試失敗（' + x.status + '）'); });
        }
    });
    $(U + '_mt').on('click', 'a[data-mt]', function(){ PM.post('api/panel.php?act=maint_days', {days: $.trim($(U + '_mt input[name=days]').val())}); });
    $(U + '_tabs').on('click', '.pm-panel-save', function(){ PM.post('api/panel.php?act=save', $(this).closest('form').serialize(), function(){ if (umSel.val()) umLoad(); }); });
    $(U + '_tabs').on('click', '.pm-panel-all', function(){ $(this).closest('form').find('input[type=radio][value=1]').prop('checked', true); });
});
</script>
