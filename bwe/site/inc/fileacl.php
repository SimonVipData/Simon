<?php
/** pm_files 附件訪問權限（按所屬模塊校驗），供附件下載與「查看圖紙」共用 */
require_once __DIR__ . '/modules.php';

function pm_file_allowed($f, $me) {
    if (!$f) return false;
    $allow = false;
    $m = $f['module'];
    $rid = (int)$f['ref_id'];
    $mod = pm_module($m);
    if ($mod) {
        $allow = $mod['scope'] !== 'own' || (int)db_val("SELECT user_id FROM `{$mod['table']}` WHERE id = ?", array($rid)) === (int)$me['id'];
    } elseif ($m === 'mail') {
        $allow = (bool)db_val('SELECT 1 FROM pm_mails m WHERE m.id = ? AND (m.user_id = ? OR EXISTS (SELECT 1 FROM pm_mail_to t WHERE t.mail_id = m.id AND t.user_id = ? AND m.status = 1))',
            array($rid, $me['id'], $me['id']));
    } elseif ($m === 'appr') {
        $allow = is_admin() || db_val('SELECT 1 FROM pm_apprs a WHERE a.id = ? AND (a.user_id = ? OR EXISTS (SELECT 1 FROM pm_appr_steps s WHERE s.appr_id = a.id AND s.user_id = ?))',
            array($rid, $me['id'], $me['id']));
    } elseif ($m === 'disk') {
        $d = db_row('SELECT space, user_id FROM pm_disk WHERE id = ?', array($rid));
        $allow = $d && ($d['space'] !== 'personal' || (int)$d['user_id'] === (int)$me['id']);
    } elseif ($m === 'forum') {
        // 付費貼：需已支付（或為發貼人、管理員）才能下載附件
        require_once __DIR__ . '/forum.php';
        $t = db_row('SELECT id, user_id, pay_view, pay_file FROM pm_forum_threads WHERE id = ?', array($rid));
        if ($t) {
            $acc = forum_access($t, $me);
            $allow = $acc['file'];
        }
    } elseif ($m === 'worklist') {
        $wp = db_val('SELECT project_id FROM pm_worklist WHERE id = ?', array($rid));
        $allow = menu_on('worklist') && $wp !== null && ((int)$wp === 0 || can_see_project($wp));
    } elseif ($m === 'ledger') {
        $lp = db_val('SELECT project_id FROM pm_ledger WHERE id = ?', array($rid));
        $allow = menu_on('ledger') && $lp !== null && can_see_project($lp);
    } elseif ($m === 'quote') {
        $q = db_row('SELECT project_id, user_id FROM pm_quote WHERE id = ?', array($rid));
        $allow = menu_on('quote') && $q && ((int)$q['project_id'] ? can_see_project($q['project_id']) : ((int)$q['user_id'] === (int)$me['id'] || is_admin()));
    } elseif ($m === 'inq_vendor') {
        $ip = db_val('SELECT i.project_id FROM pm_inq_vendor v JOIN pm_inq_ver r ON r.id = v.ver_id JOIN pm_inq i ON i.id = r.inq_id WHERE v.id = ?', array($rid));
        $allow = menu_on('quote') && $ip !== null && can_see_project($ip);
    } elseif ($m === 'equip') {
        $allow = menu_on('equip') && (bool)db_val('SELECT 1 FROM pm_equip WHERE id = ?', array($rid));
    } elseif ($m === 'safety') {
        $sp = db_row('SELECT project_id, assignee_id FROM pm_safety WHERE id = ?', array($rid));
        $allow = menu_on('safety') && $sp && (can_see_project($sp['project_id']) || is_safety_officer($sp['project_id']) || (int)$sp['assignee_id'] === (int)$me['id']);
    } elseif ($m === 'quality') {
        $qp = db_row('SELECT project_id, assignee_id, issuer_id FROM pm_quality WHERE id = ?', array($rid));
        $allow = menu_on('quality') && $qp && (can_see_project($qp['project_id']) || in_array((int)$me['id'], array((int)$qp['assignee_id'], (int)$qp['issuer_id']), true));
    } elseif ($m === 'purchase') {
        $allow = menu_on('purchase') && (bool)db_val('SELECT 1 FROM pm_purchase m WHERE m.id = ? AND ' . purchase_scope_sql('m'), array($rid));
    } elseif ($m === 'maint') {
        $allow = menu_on('maint') && (bool)db_val('SELECT 1 FROM pm_maint m WHERE m.id = ? AND ' . maint_scope_sql('m'), array($rid));
    } elseif ($m === 'signin_day') {
        $allow = menu_on('signin') && (bool)db_val('SELECT 1 FROM pm_signin_days d JOIN pm_signin_topics t ON t.id = d.topic_id WHERE d.id = ? AND ' . signin_scope_sql('t'), array($rid));
    } elseif ($m === 'face_profile') {
        // 登記人像：管理員或本人；其他人不能讀取生物特徵相片
        $allow = menu_on('face') && (is_admin() || $rid === (int)$me['id']);
    } elseif ($m === 'face_log') {
        // 現場抓拍：管理員查看全部，普通用戶只能查看自己的記錄
        $allow = menu_on('face') && (is_admin() || (int)db_val('SELECT user_id FROM pm_face_logs WHERE id = ?', array($rid)) === (int)$me['id']);
    } elseif ($m === 'site_logo') {
        $allow = true;
    } elseif ($m === 'cover_header') {
        // 項目文件封面頁眉圖片：ref_id 為工程 ID，0 為默認頁眉
        $allow = $rid === 0 || can_see_project($rid);
    } elseif ($m === 'event') {
        require_once __DIR__ . '/panel.php';
        $allow = !cal_own_only() || (int)db_val('SELECT user_id FROM pm_events WHERE id = ?', array($rid)) === (int)$me['id'];
    }
    return (bool)$allow;
}
