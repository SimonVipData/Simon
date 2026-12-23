<?php
/** 個人中心 API：個人信息、修改密碼、登錄日志 */
require_once __DIR__ . '/../inc/config.php';
$act = param('act');

/** 各類待處理/未讀數量 */
function pm_counts($me) {
    $uid = (int)$me['id'];
    $c = array(
        'doc' => is_admin() ? 0 : (int)db_val('SELECT COUNT(*) FROM pm_docs d JOIN pm_doc_steps s ON s.doc_id = d.id AND s.round = d.round
                                               WHERE d.status = ? AND s.status = ? AND s.role_id = ? AND ' . project_scope_sql('d.project_id'), array(DOC_PENDING, STEP_CURRENT, $me['role_id'])),
        'appr' => (int)db_val('SELECT COUNT(*) FROM pm_apprs a JOIN pm_appr_steps s ON s.appr_id = a.id WHERE a.status = ? AND s.status = ? AND s.user_id = ?', array(DOC_PENDING, STEP_CURRENT, $uid)),
        'notice' => (int)db_val('SELECT COUNT(*) FROM pm_notices n WHERE NOT EXISTS (SELECT 1 FROM pm_notice_reads r WHERE r.notice_id = n.id AND r.user_id = ?)', array($uid)),
        'mail' => (int)db_val('SELECT COUNT(*) FROM pm_mail_to t JOIN pm_mails m ON m.id = t.mail_id AND m.status = 1 WHERE t.user_id = ? AND t.deleted = 0 AND t.is_read = 0', array($uid)),
        'chat' => (int)db_val('SELECT COUNT(*) FROM pm_chat_msgs WHERE to_id = ? AND is_read = 0', array($uid))
                + (int)db_val('SELECT COUNT(*) FROM pm_chat_msgs WHERE to_id = 0 AND from_id <> ? AND id > COALESCE((SELECT last_id FROM pm_chat_reads WHERE user_id = ?), 0)', array($uid, $uid)),
    );
    // 管理員：待審核的注冊申請
    $c['reg'] = is_admin() ? (int)db_val('SELECT COUNT(*) FROM pm_users WHERE reg_state = 1 AND status = 0') : 0;
    // 設備管理：設備管理人待審批 / 待確認歸還，使用人的審批結果
    $c['equip'] = 0;
    if (menu_on('equip')) {
        if (is_equip_mgr($uid)) $c['equip'] += (int)db_val('SELECT COUNT(*) FROM pm_equip_loans WHERE status IN (0, 3)');
        $c['equip'] += (int)db_val('SELECT COUNT(*) FROM pm_equip_loans WHERE user_id = ? AND notify = 1', array($uid));
    }
    // 安全整改：指定人員待整改 / 已確認完成的結果，安全管理員待確認
    $c['safety'] = 0;
    if (menu_on('safety')) {
        $c['safety'] += (int)db_val('SELECT COUNT(*) FROM pm_safety WHERE assignee_id = ? AND (status = 0 OR notify = 1)', array($uid));
        $sp = safety_officer_pids($uid);
        if ($sp) $c['safety'] += (int)db_val('SELECT COUNT(*) FROM pm_safety WHERE status = 1 AND project_id IN (' . implode(',', $sp) . ')');
    }
    // 質量整改：指定人員待整改 / 已確認完成的結果，創建人待確認
    $c['quality'] = 0;
    if (menu_on('quality')) {
        $c['quality'] = (int)db_val('SELECT COUNT(*) FROM pm_quality WHERE (assignee_id = ? AND (status = 0 OR notify = 1)) OR (issuer_id = ? AND status = 1)', array($uid, $uid));
    }
    // 維保合約：到期前提醒天數內（含到期當天）的合約
    $c['maint'] = 0;
    if (menu_on('maint')) {
        $c['maint'] = (int)db_val('SELECT COUNT(*) FROM pm_maint m WHERE m.end_date >= ? AND m.end_date <= ? AND ' . maint_scope_sql('m'),
            array(date('Y-m-d'), date('Y-m-d', strtotime('+' . maint_days() . ' days'))));
    }
    // 材料采購：采購人收到的新采購單、已過預計到貨日未到貨的采購單，下單人收到的狀態變更
    $c['purchase'] = 0;
    if (menu_on('purchase')) {
        $c['purchase'] = (int)db_val('SELECT COUNT(*) FROM pm_purchase WHERE (buyer_id = ? AND status < 2 AND (buyer_new = 1 OR eta < ?)) OR (user_id = ? AND notify = 1)', array($uid, date('Y-m-d'), $uid));
    }
    $c['total'] = array_sum($c);
    return $c;
}

if ($act === 'logs') {
    api_guard(false, false);
    $me = current_user();
    list($limit, $offset) = page_args();
    // 管理員可查看全部登錄日志，普通用戶僅查看自己的
    $w = is_admin() ? '1=1' : 'user_id = ' . (int)$me['id'];
    json_out(array(
        'total' => (int)db_val("SELECT COUNT(*) FROM pm_login_logs WHERE $w"),
        'rows' => db_rows("SELECT id, username, ip, user_agent, result, created_at FROM pm_login_logs WHERE $w ORDER BY id DESC LIMIT $limit OFFSET $offset"),
    ));
}

if ($act === 'qmenu_save') {
    // 快速菜單：要顯示的菜單（items 為空表示全部顯示）及進入系統的首頁（home 為空表示「首頁」）
    api_guard();
    require_once __DIR__ . '/../inc/menus.php';
    $me = current_user();
    if (param_int('reset') === 1) {
        db_q("DELETE FROM pm_user_pref WHERE user_id = ? AND k = 'qmenu'", array($me['id']));
        ok('已恢復默認設置');
    }
    $all = array_keys(qmenu_candidates());
    $items = array_values(array_intersect($all, array_filter(explode(',', param('items')))));
    if (!$items) fail('請至少選擇一個要顯示的菜單');
    $home = param('home');
    if ($home !== '' && !in_array($home, $all, true)) fail('進入系統的首頁無效');
    $cfg = array('items' => count($items) === count($all) ? array() : $items, 'home' => $home);
    db_q("REPLACE INTO pm_user_pref (user_id, k, v, updated_at) VALUES (?, 'qmenu', ?, ?)", array($me['id'], json_encode($cfg), now()));
    ok('保存成功');
}

if ($act === 'ping') {
    // 心跳：扣減積分（current_user 內完成）、更新在線時間、返回各類未讀數；鎖定時仍可調用
    $GLOBALS['pm_lock_ok'] = true;
    api_guard(false, false);
    $me = current_user();
    // 累計在線時間：按相鄰兩次心跳的間隔累加；間隔超過 3 分鐘視為離線不計，多個標籤頁同時在線只計一次
    $now = now();
    db_q('UPDATE pm_users SET online_sec = online_sec + IF(active_at IS NOT NULL AND active_at <= ? AND TIMESTAMPDIFF(SECOND, active_at, ?) <= 180, TIMESTAMPDIFF(SECOND, active_at, ?), 0), active_at = ? WHERE id = ?',
        array($now, $now, $now, $now, $me['id']));
    $me['online_sec'] = (int)db_val('SELECT online_sec FROM pm_users WHERE id = ?', array($me['id']));
    require_once __DIR__ . '/../inc/backup.php';
    autobk_tick();
    json_out(array('ok' => true, 'locked' => !empty($_SESSION['pm_locked']), 'limited' => $me['role_type'] === 'user', 'credits' => (int)$me['credits'], 'online_sec' => $me['online_sec']) + pm_counts($me));
}

/** 鎖定界面：鎖定狀態記在會話中，刷新頁面或新開標籤頁仍需輸入密碼 */
if ($act === 'lock' || $act === 'unlock') {
    $GLOBALS['pm_lock_ok'] = true;
    api_guard();
    $me = current_user();
    if ($act === 'lock') {
        $_SESSION['pm_locked'] = 1;
        $_SESSION['pm_unlock_fail'] = 0;
        ok('');
    }
    if (empty($_SESSION['pm_locked'])) ok('');
    $pw = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
    if ($pw === '') fail('請輸入登錄密碼');
    if (!password_verify($pw, (string)db_val('SELECT password FROM pm_users WHERE id = ?', array($me['id'])))) {
        $n = empty($_SESSION['pm_unlock_fail']) ? 1 : (int)$_SESSION['pm_unlock_fail'] + 1;
        if ($n >= UNLOCK_MAX_FAIL) {
            $_SESSION = array();
            session_destroy();
            json_out(array('ok' => false, 'timeout' => true, 'msg' => '密碼錯誤次數過多，已退出系統，請重新登錄'), 401);
        }
        $_SESSION['pm_unlock_fail'] = $n;
        fail('密碼不正確，還可嘗試 ' . (UNLOCK_MAX_FAIL - $n) . ' 次');
    }
    unset($_SESSION['pm_locked'], $_SESSION['pm_unlock_fail']);
    ok('解鎖成功');
}

api_guard();
$me = current_user();

if ($act === 'profile') {
    $email = param('email');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('郵箱格式不正確');
    db_update('pm_users', array(
        'real_name' => mb_substr(param('real_name'), 0, 50), 'company' => mb_substr(param('company'), 0, 100),
        'phone' => mb_substr(param('phone'), 0, 30), 'email' => $email,
    ), $me['id']);
    ok('保存成功');
}

if ($act === 'password') {
    $old = isset($_POST['old']) && is_string($_POST['old']) ? $_POST['old'] : '';
    $new = isset($_POST['new']) && is_string($_POST['new']) ? $_POST['new'] : '';
    $confirm = isset($_POST['confirm']) && is_string($_POST['confirm']) ? $_POST['confirm'] : '';
    if (!password_verify($old, (string)db_val('SELECT password FROM pm_users WHERE id = ?', array($me['id'])))) fail('原密碼不正確');
    if (strlen($new) < 6 || strlen($new) > 64) fail('新密碼長度須為 6-64 位');
    if ($new !== $confirm) fail('兩次輸入的新密碼不一致');
    db_update('pm_users', array('password' => password_hash($new, PASSWORD_DEFAULT)), $me['id']);
    ok('密碼修改成功');
}
fail('未知操作');
