<?php
/** 消息提醒：待審批文件、待審批內部審批、系統消息 */
$docs = $admin ? array() : db_rows(
    "SELECT d.id, d.doc_no, d.title, d.submitted_at, COALESCE(NULLIF(u.real_name, ''), u.username) AS creator_name
     FROM pm_docs d JOIN pm_doc_steps s ON s.doc_id = d.id AND s.round = d.round LEFT JOIN pm_users u ON u.id = d.creator_id
     WHERE d.status = ? AND s.status = ? AND s.role_id = ? AND " . project_scope_sql('d.project_id') . " ORDER BY d.id DESC LIMIT 50", array(DOC_PENDING, STEP_CURRENT, $user['role_id']));
$apprs = db_rows(
    "SELECT a.id, a.type, a.appr_no, a.title, a.submitted_at, COALESCE(NULLIF(u.real_name, ''), u.username) AS creator_name
     FROM pm_apprs a JOIN pm_appr_steps s ON s.appr_id = a.id LEFT JOIN pm_users u ON u.id = a.user_id
     WHERE a.status = ? AND s.status = ? AND s.user_id = ? ORDER BY a.id DESC LIMIT 50", array(DOC_PENDING, STEP_CURRENT, $user['id']));
$types = array('inquiry' => '詢價審批', 'expense' => '費用審批', 'matter' => '事項審批');
// 設備管理：設備管理人待處理的申請 / 歸還，使用人收到的處理結果
$equips = array();
if (menu_on('equip')) {
    $eqMgr = is_equip_mgr($user['id']);
    $equips = db_rows("SELECT l.id, l.status, l.qty, l.apply_at, l.approve_note, l.confirm_note, e.code, e.name, COALESCE(NULLIF(u.real_name, ''), u.username) AS user_name
        FROM pm_equip_loans l JOIN pm_equip e ON e.id = l.equip_id LEFT JOIN pm_users u ON u.id = l.user_id
        WHERE " . ($eqMgr ? 'l.status IN (0, 3) OR ' : '') . "(l.user_id = ? AND l.notify = 1) ORDER BY l.id DESC LIMIT 50", array($user['id']));
}
$eqText = array(0 => '借用申請待審批', 1 => '已同意借出', 2 => '申請被拒絕', 3 => '歸還待確認', 4 => '已確認歸還');
// 質量整改：指定給我的待整改 / 已確認完成，我創建的待確認
$quality = array();
if (menu_on('quality')) {
    $quality = db_rows("SELECT s.id, s.sn, s.title, s.status, s.return_n, s.deadline, p.name AS project_name, COALESCE(NULLIF(u.real_name, ''), u.username) AS assignee_name
        FROM pm_quality s JOIN pm_projects p ON p.id = s.project_id LEFT JOIN pm_users u ON u.id = s.assignee_id
        WHERE (s.assignee_id = ? AND (s.status = 0 OR s.notify = 1)) OR (s.issuer_id = ? AND s.status = 1) ORDER BY s.id DESC LIMIT 50", array($user['id'], $user['id']));
}
// 維保合約：提醒天數內即將到期，以及最近 30 天內已到期的合約
$purchase = array();
if (menu_on('purchase')) {
    $purchase = db_rows("SELECT m.id, m.sn, m.name, m.model, m.status, m.eta, m.user_id, m.buyer_id, m.buyer_new, m.notify, p.name AS project_name,
        COALESCE(NULLIF(b.real_name, ''), b.username) AS buyer_name FROM pm_purchase m LEFT JOIN pm_projects p ON p.id = m.project_id LEFT JOIN pm_users b ON b.id = m.buyer_id
        WHERE (m.buyer_id = ? AND m.status < 2 AND (m.buyer_new = 1 OR m.eta < ?)) OR (m.user_id = ? AND m.notify = 1) ORDER BY m.id DESC LIMIT 50", array($user['id'], date('Y-m-d'), $user['id']));
}
$poText = array(0 => '已訂', 1 => '途中', 2 => '到貨');
$maint = array();
if (menu_on('maint')) {
    $maint = db_rows("SELECT m.id, m.title, m.contract_no, m.party, m.end_date, p.name AS project_name FROM pm_maint m LEFT JOIN pm_projects p ON p.id = m.project_id
        WHERE m.end_date >= ? AND m.end_date <= ? AND " . maint_scope_sql('m') . " ORDER BY m.end_date, m.id LIMIT 50",
        array(date('Y-m-d', strtotime('-30 days')), date('Y-m-d', strtotime('+' . maint_days() . ' days'))));
}
// 安全整改：指定給我的待整改 / 已確認完成，我負責項目的待確認
$safety = array();
if (menu_on('safety')) {
    $sp = safety_officer_pids($user['id']);
    $safety = db_rows("SELECT s.id, s.sn, s.title, s.status, s.return_n, s.deadline, s.confirm_note, p.name AS project_name, COALESCE(NULLIF(u.real_name, ''), u.username) AS assignee_name
        FROM pm_safety s JOIN pm_projects p ON p.id = s.project_id LEFT JOIN pm_users u ON u.id = s.assignee_id
        WHERE (s.assignee_id = ? AND (s.status = 0 OR s.notify = 1))" . ($sp ? ' OR (s.status = 1 AND s.project_id IN (' . implode(',', $sp) . '))' : '') . " ORDER BY s.id DESC LIMIT 50", array($user['id']));
}
?>
<div class="easyui-layout" fit="true" border="false">
    <div region="north" border="false" style="height:230px;padding:6px;overflow:auto;" split="true">
        <?php if (!$admin): ?>
        <div class="pm-box" style="padding:0 0 6px 0;"><h4>待審批文件（<?php echo count($docs); ?>）</h4>
        <table class="table table-bordered table-condensed table-striped" style="margin:0;">
            <thead><tr><th width="150">文件編號</th><th>文件標題</th><th width="120">提交人</th><th width="160">提交時間</th><th width="60">操作</th></tr></thead>
            <tbody>
            <?php foreach ($docs as $d): ?>
            <tr><td><?php echo h($d['doc_no']); ?></td><td><?php echo h($d['title']); ?></td><td><?php echo h($d['creator_name']); ?></td><td><?php echo h($d['submitted_at']); ?></td>
                <td><a href="javascript:void(0)" onclick="PM.viewDoc(<?php echo (int)$d['id']; ?>)">審批</a></td></tr>
            <?php endforeach; ?>
            <?php if (!$docs): ?><tr><td colspan="5" style="text-align:center;color:#999;">暫無待審批文件</td></tr><?php endif; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
        <?php if ($admin && ($regN = (int)db_val('SELECT COUNT(*) FROM pm_users WHERE reg_state = 1 AND status = 0'))): ?>
        <div class="pm-box" style="padding:0 0 6px 0;"><h4>待審核的用戶注冊（<?php echo $regN; ?>）</h4>
        <div style="padding:2px 10px;">有 <?php echo $regN; ?> 個用戶注冊申請等待審核，請到「系統管理 → 注冊管理」處理。</div></div>
        <?php endif; ?>
        <?php if ($equips): ?>
        <div class="pm-box" style="padding:0 0 6px 0;"><h4>設備借用（<?php echo count($equips); ?>）</h4>
        <table class="table table-bordered table-condensed table-striped" style="margin:0;">
            <thead><tr><th width="150">設備</th><th width="70">數量</th><th width="120">申請人</th><th width="130">事項</th><th>意見</th><th width="160">申請時間</th><th width="60">操作</th></tr></thead>
            <tbody>
            <?php foreach ($equips as $q): $qs = (int)$q['status']; ?>
            <tr><td><?php echo h(trim($q['code'] . ' ' . $q['name'])); ?></td><td><?php echo (int)$q['qty']; ?></td><td><?php echo h($q['user_name']); ?></td>
                <td><?php echo h(isset($eqText[$qs]) ? $eqText[$qs] : ''); ?></td><td><?php echo h($qs === 4 || $qs === 1 && $q['confirm_note'] !== '' ? $q['confirm_note'] : $q['approve_note']); ?></td><td><?php echo h($q['apply_at']); ?></td>
                <td><a href="javascript:void(0)" onclick="navTab.addTab('設備管理', 'page.php?name=equip', 'equip', false);">查看</a></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
        <?php if ($quality): ?>
        <div class="pm-box" style="padding:0 0 6px 0;"><h4>質量整改（<?php echo count($quality); ?>）</h4>
        <table class="table table-bordered table-condensed table-striped" style="margin:0;">
            <thead><tr><th width="130">整改編號</th><th width="150">項目</th><th>質量缺陷描述</th><th width="110">整改人員</th><th width="130">事項</th><th width="100">整改期限</th><th width="60">操作</th></tr></thead>
            <tbody>
            <?php foreach ($quality as $q): $qs = (int)$q['status']; $late = $qs < 2 && $q['deadline'] && $q['deadline'] < date('Y-m-d'); ?>
            <tr><td><?php echo h($q['sn']); ?></td><td><?php echo h($q['project_name']); ?></td><td><?php echo h(mb_substr((string)$q['title'], 0, 80)); ?></td><td><?php echo h($q['assignee_name']); ?></td>
                <td><?php echo $qs === 1 ? '整改已提交，待您確認' : ($qs === 2 ? '已確認完成' : ((int)$q['return_n'] ? '被退回，請重新整改' : '請整改並提交')); ?></td>
                <td<?php echo $late ? ' style="color:#d93025;font-weight:bold;"' : ''; ?>><?php echo h((string)$q['deadline']); ?></td>
                <td><a href="javascript:void(0)" onclick="navTab.addTab('質量整改', 'page.php?name=quality', 'quality', false);">查看</a></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
        <?php if ($purchase): ?>
        <div class="pm-box" style="padding:0 0 6px 0;"><h4>材料采購（<?php echo count($purchase); ?>）</h4>
        <table class="table table-bordered table-condensed table-striped" style="margin:0;">
            <thead><tr><th width="130">采購單號</th><th width="150">項目</th><th>材料</th><th width="100">采購人</th><th width="170">事項</th><th width="100">預計到貨日</th><th width="60">操作</th></tr></thead>
            <tbody>
            <?php foreach ($purchase as $q): $qs = (int)$q['status']; $late = $qs < 2 && $q['eta'] && $q['eta'] < date('Y-m-d'); $isBuyer = (int)$q['buyer_id'] === (int)$user['id']; ?>
            <tr><td><?php echo h($q['sn']); ?></td><td><?php echo h((string)$q['project_name']); ?></td><td><?php echo h(trim($q['name'] . ' ' . $q['model'])); ?></td><td><?php echo h((string)$q['buyer_name']); ?></td>
                <td><?php echo $isBuyer && $qs < 2 && ($late || (int)$q['buyer_new']) ? ($late ? '已過預計到貨日，請更新狀態' : '新采購單，請安排采購') : '采購狀態已更新為「' . h($poText[$qs]) . '」'; ?></td>
                <td<?php echo $late ? ' style="color:#d93025;font-weight:bold;"' : ''; ?>><?php echo h((string)$q['eta']); ?></td>
                <td><a href="javascript:void(0)" onclick="navTab.addTab('材料采購', 'page.php?name=purchase', 'purchase', false);">查看</a></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
        <?php if ($maint): ?>
        <div class="pm-box" style="padding:0 0 6px 0;"><h4>維保合約到期提醒（<?php echo count($maint); ?>）</h4>
        <table class="table table-bordered table-condensed table-striped" style="margin:0;">
            <thead><tr><th width="150">合約編號</th><th>合約名稱</th><th width="150">項目</th><th width="160">對方單位</th><th width="100">結束日期</th><th width="110">狀態</th><th width="60">操作</th></tr></thead>
            <tbody>
            <?php foreach ($maint as $q): $left = (int)floor((strtotime($q['end_date']) - strtotime(date('Y-m-d'))) / 86400); ?>
            <tr style="color:#d93025;"><td><?php echo h($q['contract_no']); ?></td><td><?php echo h($q['title']); ?></td><td><?php echo h((string)$q['project_name']); ?></td><td><?php echo h($q['party']); ?></td>
                <td><?php echo h($q['end_date']); ?></td><td><?php echo $left < 0 ? '已過期 ' . (-$left) . ' 天' : ($left === 0 ? '今天到期' : '還有 ' . $left . ' 天到期'); ?></td>
                <td><a href="javascript:void(0)" onclick="navTab.addTab('維保合約', 'page.php?name=maint', 'maint', false);">查看</a></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
        <?php if ($safety): ?>
        <div class="pm-box" style="padding:0 0 6px 0;"><h4>安全整改（<?php echo count($safety); ?>）</h4>
        <table class="table table-bordered table-condensed table-striped" style="margin:0;">
            <thead><tr><th width="130">整改編號</th><th width="150">項目</th><th>整改事項</th><th width="110">整改人員</th><th width="130">事項</th><th width="100">回覆期限</th><th width="60">操作</th></tr></thead>
            <tbody>
            <?php foreach ($safety as $q): $qs = (int)$q['status']; $late = $qs < 2 && $q['deadline'] && $q['deadline'] < date('Y-m-d'); ?>
            <tr><td><?php echo h($q['sn']); ?></td><td><?php echo h($q['project_name']); ?></td><td><?php echo h($q['title']); ?></td><td><?php echo h($q['assignee_name']); ?></td>
                <td><?php echo $qs === 1 ? '整改已提交，待確認' : ($qs === 2 ? '已確認完成' : ((int)$q['return_n'] ? '被退回，請重新整改' : '請整改並提交')); ?></td>
                <td<?php echo $late ? ' style="color:#d93025;font-weight:bold;"' : ''; ?>><?php echo h((string)$q['deadline']); ?></td>
                <td><a href="javascript:void(0)" onclick="navTab.addTab('安全整改', 'page.php?name=safety', 'safety', false);">查看</a></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
        <div class="pm-box" style="padding:0;"><h4>待審批內部審批（<?php echo count($apprs); ?>）</h4>
        <table class="table table-bordered table-condensed table-striped" style="margin:0;">
            <thead><tr><th width="150">審批編號</th><th width="90">類別</th><th>標題</th><th width="120">申請人</th><th width="160">提交時間</th><th width="60">操作</th></tr></thead>
            <tbody>
            <?php foreach ($apprs as $a): ?>
            <tr><td><?php echo h($a['appr_no']); ?></td><td><?php echo h($types[$a['type']]); ?></td><td><?php echo h($a['title']); ?></td><td><?php echo h($a['creator_name']); ?></td><td><?php echo h($a['submitted_at']); ?></td>
                <td><a href="javascript:void(0)" onclick="PM.viewAppr(<?php echo (int)$a['id']; ?>)">審批</a></td></tr>
            <?php endforeach; ?>
            <?php if (!$apprs): ?><tr><td colspan="6" style="text-align:center;color:#999;">暫無待審批事項</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </div>
    <div region="center" border="false" title="系統消息">
        <div id="<?php echo $uid; ?>_tb" class="search-div"><div class="search-toolbar"><span style="float:left;">
            <a class="easyui-linkbutton" icon="icon-search" plain="true" id="<?php echo $uid; ?>_view">查看</a>
            <a class="easyui-linkbutton" icon="icon-ok" plain="true" id="<?php echo $uid; ?>_all">全部標為已讀</a>
            <a class="easyui-linkbutton" icon="icon-reload" plain="true" id="<?php echo $uid; ?>_reload">刷新</a>
        </span></div></div>
        <table id="<?php echo $uid; ?>_dg" toolbar="#<?php echo $uid; ?>_tb"></table>
    </div>
</div>
<script type="text/javascript">
$(function(){
    var U = '#<?php echo $uid; ?>', dg = U + '_dg';
    function bold(v, row){ return row.is_read == 1 ? PM.esc(v) : '<b>' + PM.esc(v) + '</b>'; }
    PM.grid(dg, {
        url: 'api/notice.php?act=list',
        columns: [[
            {field: 'is_read', title: '狀態', width: 60, align: 'center', formatter: function(v){ return v == 1 ? '已讀' : '<b style="color:#d93025">未讀</b>'; }},
            {field: 'title', title: '標題', width: 320, formatter: bold},
            {field: 'creator_name', title: '發布人', width: 110, align: 'center'},
            {field: 'created_at', title: '發布時間', width: 150, align: 'center'},
            {field: 'files_att', title: '附件', width: 200, formatter: PM.fileLinks}
        ]],
        onDblClickRow: function(i, row){ view(row); }
    });
    function view(row) {
        PM.detail('系統消息', [{name: 'title', label: '標題'}, {name: 'creator_name', label: '發布人'}, {name: 'created_at', label: '發布時間'},
            {name: 'content', label: '內容'}, {name: 'att', label: '附件', type: 'files', files: row.files_att}], row);
        if (row.is_read != 1) PM.post('api/notice.php?act=read', {id: row.id}, function(){ PM.reload(dg); PM.ping(); });
    }
    $(U + '_view').click(function(){ var r = PM.selected(dg); if (r) view(r); });
    $(U + '_all').click(function(){ PM.post('api/notice.php?act=read', {}, function(){ PM.reload(dg); PM.ping(); }); });
    $(U + '_reload').click(function(){ PM.reload(dg); });
});
</script>
