<?php
/** 設備管理：設備資料（設備管理人 / 管理員維護）；借用須設備管理人同意，歸還須設備管理人確認 */
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/files.php';
$act = param('act', 'list');
api_guard(false, !in_array($act, array('opts', 'list', 'loans', 'export', 'loan_export'), true));
$me = current_user();
$uid = (int)$me['id'];
menu_guard('equip');

define('EQ_PENDING', 0);
define('EQ_OUT', 1);
define('EQ_REJECTED', 2);
define('EQ_RETURNING', 3);
define('EQ_RETURNED', 4);
define('EQ_CANCELLED', 5);

function eq_status_text($s) {
    $m = array(EQ_PENDING => '待審批', EQ_OUT => '已借出', EQ_REJECTED => '已拒絕', EQ_RETURNING => '歸還待確認', EQ_RETURNED => '已歸還', EQ_CANCELLED => '已取消');
    return isset($m[(int)$s]) ? $m[(int)$s] : '';
}

/** 設備管理人或管理員可維護設備資料 */
function eq_can_edit() {
    return is_equip_mgr() || is_admin();
}

/** 已借出（含歸還待確認）的數量 */
function eq_out_qty($eid) {
    return (int)db_val('SELECT COALESCE(SUM(qty), 0) FROM pm_equip_loans WHERE equip_id = ? AND status IN (' . EQ_OUT . ',' . EQ_RETURNING . ')', array((int)$eid));
}

/** 證書狀態：expired / soon（30 天內到期）/ ok / ''（未填） */
function eq_cert_state($d) {
    if (!$d) return '';
    $today = date('Y-m-d');
    if ($d < $today) return 'expired';
    return $d <= date('Y-m-d', strtotime('+30 days')) ? 'soon' : 'ok';
}

function eq_name_sql($alias) {
    return "COALESCE(NULLIF($alias.real_name, ''), $alias.username)";
}

function eq_rows($where, $args, $limit = null, $offset = 0) {
    $sql = 'SELECT e.*, ' . eq_name_sql('lu') . ' AS last_user, l.out_at AS last_out_at, l.back_at AS last_back_at, l.status AS last_status,
                   (SELECT COALESCE(SUM(x.qty), 0) FROM pm_equip_loans x WHERE x.equip_id = e.id AND x.status IN (' . EQ_OUT . ',' . EQ_RETURNING . ')) AS out_qty,
                   (SELECT COUNT(*) FROM pm_equip_loans x WHERE x.equip_id = e.id AND x.status = ' . EQ_PENDING . ') AS pending_n
            FROM pm_equip e LEFT JOIN pm_equip_loans l ON l.id = e.last_loan_id LEFT JOIN pm_users lu ON lu.id = l.user_id
            WHERE ' . ($where ? implode(' AND ', $where) : '1=1') . ' ORDER BY e.code, e.id';
    if ($limit !== null) $sql .= ' LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset;
    $rows = db_rows($sql, $args);
    $fmap = files_map('equip', array_map('intval', array_column($rows, 'id')));
    foreach ($rows as &$r) {
        $id = (int)$r['id'];
        $r['qty'] = (int)$r['qty'];
        $r['out_qty'] = (int)$r['out_qty'];
        $r['avail'] = max(0, $r['qty'] - $r['out_qty']);
        $r['pending_n'] = (int)$r['pending_n'];
        $r['cert_state'] = eq_cert_state($r['cert_expiry']);
        $r['files_photo'] = isset($fmap[$id]['photo']) ? $fmap[$id]['photo'] : array();
        $r['files_cert'] = isset($fmap[$id]['cert']) ? $fmap[$id]['cert'] : array();
        if (!$r['last_loan_id']) $r['last_user'] = $r['last_out_at'] = $r['last_back_at'] = null;
    }
    unset($r);
    return $rows;
}

function eq_filter() {
    $where = array();
    $args = array();
    $kw = trim(param('keyword'));
    if ($kw !== '') {
        $where[] = '(e.code LIKE ? OR e.name LIKE ? OR e.model LIKE ? OR e.location LIKE ? OR e.cert_no LIKE ?)';
        $args = array_merge($args, array_fill(0, 5, like_kw($kw)));
    }
    $loc = trim(param('location'));
    if ($loc !== '') { $where[] = 'e.location LIKE ?'; $args[] = like_kw($loc); }
    $cert = param('cert');
    $today = date('Y-m-d');
    if ($cert === 'expired') { $where[] = 'e.cert_expiry < ?'; $args[] = $today; }
    elseif ($cert === 'soon') { $where[] = 'e.cert_expiry >= ? AND e.cert_expiry <= ?'; $args[] = $today; $args[] = date('Y-m-d', strtotime('+30 days')); }
    elseif ($cert === 'none') $where[] = 'e.cert_expiry IS NULL';
    if (param('state') === 'avail') $where[] = 'e.qty > (SELECT COALESCE(SUM(x.qty), 0) FROM pm_equip_loans x WHERE x.equip_id = e.id AND x.status IN (' . EQ_OUT . ',' . EQ_RETURNING . '))';
    if (param('state') === 'out') $where[] = 'EXISTS (SELECT 1 FROM pm_equip_loans x WHERE x.equip_id = e.id AND x.status IN (' . EQ_OUT . ',' . EQ_RETURNING . '))';
    return array($where, $args);
}

function eq_loan_filter($uid) {
    $where = array();
    $args = array();
    $eid = param_int('equip_id');
    if ($eid) { $where[] = 'l.equip_id = ?'; $args[] = $eid; }
    $st = param('status');
    if ($st !== '' && ctype_digit($st)) { $where[] = 'l.status = ?'; $args[] = (int)$st; }
    elseif ($st === 'open') $where[] = 'l.status IN (' . EQ_PENDING . ',' . EQ_OUT . ',' . EQ_RETURNING . ')';
    $scope = param('scope');
    if ($scope === 'mine') { $where[] = 'l.user_id = ?'; $args[] = $uid; }
    elseif ($scope === 'todo') $where[] = is_equip_mgr($uid) ? 'l.status IN (' . EQ_PENDING . ',' . EQ_RETURNING . ')' : '0';
    $kw = trim(param('keyword'));
    if ($kw !== '') {
        $where[] = '(e.code LIKE ? OR e.name LIKE ? OR e.model LIKE ? OR l.purpose LIKE ? OR u.username LIKE ? OR u.real_name LIKE ?)';
        $args = array_merge($args, array_fill(0, 6, like_kw($kw)));
    }
    foreach (array('from' => '>=', 'to' => '<=') as $k => $op) {
        $d = date_or_null(param('apply_' . $k));
        if ($d) { $where[] = "l.apply_at $op ?"; $args[] = $d . ($k === 'from' ? ' 00:00:00' : ' 23:59:59'); }
    }
    return array($where, $args);
}

function eq_loan_rows($where, $args, $limit = null, $offset = 0) {
    $sql = 'SELECT l.*, e.code AS equip_code, e.name AS equip_name, e.model AS equip_model, e.location AS equip_location,
                   ' . eq_name_sql('u') . ' AS user_name, ' . eq_name_sql('au') . ' AS approve_user, ' . eq_name_sql('cu') . ' AS confirm_user,
                   p.code AS project_code, p.name AS project_name
            FROM pm_equip_loans l JOIN pm_equip e ON e.id = l.equip_id LEFT JOIN pm_users u ON u.id = l.user_id
            LEFT JOIN pm_users au ON au.id = l.approve_user_id LEFT JOIN pm_users cu ON cu.id = l.confirm_user_id
            LEFT JOIN pm_projects p ON p.id = l.project_id
            WHERE ' . ($where ? implode(' AND ', $where) : '1=1') . ' ORDER BY l.id DESC';
    if ($limit !== null) $sql .= ' LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset;
    $rows = db_rows($sql, $args);
    foreach ($rows as &$r) {
        $r['status'] = (int)$r['status'];
        $r['status_text'] = eq_status_text($r['status']);
        if (!(int)$r['approve_user_id']) $r['approve_user'] = '';
        if (!(int)$r['confirm_user_id']) $r['confirm_user'] = '';
        if (!(int)$r['project_id']) $r['project_code'] = $r['project_name'] = '';
    }
    unset($r);
    return $rows;
}

function eq_loan($id) {
    $l = db_row('SELECT * FROM pm_equip_loans WHERE id = ?', array((int)$id));
    if (!$l) throw new PmError('借用記錄不存在');
    return $l;
}

function eq_xls($name, $heads, $lines) {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header("Content-Disposition: attachment; filename=\"equip.xls\"; filename*=UTF-8''" . rawurlencode($name . '_' . date('YmdHi') . '.xls'));
    echo "\xEF\xBB\xBF<html><head><meta http-equiv=\"Content-Type\" content=\"text/html; charset=utf-8\"/></head><body><table border=\"1\"><tr>";
    foreach ($heads as $x) echo '<th>' . h($x) . '</th>';
    echo '</tr>';
    foreach ($lines as $line) {
        echo '<tr>';
        foreach ($line as $x) echo '<td style="mso-number-format:\'\\@\';">' . h($x) . '</td>';
        echo '</tr>';
    }
    echo '</table></body></html>';
    exit;
}

if ($act === 'opts') {
    $mgrs = equip_managers();
    $names = array();
    if ($mgrs) {
        foreach (db_rows('SELECT ' . eq_name_sql('u') . ' AS n FROM pm_users u WHERE u.status = 1 AND u.id IN (' . implode(',', $mgrs) . ') ORDER BY u.id') as $r) $names[] = $r['n'];
    }
    json_out(array('ok' => true, 'is_mgr' => is_equip_mgr(), 'can_edit' => eq_can_edit(), 'managers' => $names,
        'projects' => db_rows('SELECT p.id, p.code, p.name FROM pm_projects p WHERE ' . project_scope_sql('p.id') . ' ORDER BY p.id'),
        'locations' => array_column(db_rows("SELECT DISTINCT location FROM pm_equip WHERE location <> '' ORDER BY location LIMIT 200"), 'location')));
}

if ($act === 'list') {
    list($limit, $offset) = page_args();
    list($where, $args) = eq_filter();
    $total = (int)db_val('SELECT COUNT(*) FROM pm_equip e WHERE ' . ($where ? implode(' AND ', $where) : '1=1'), $args);
    json_out(array('total' => $total, 'rows' => eq_rows($where, $args, $limit, $offset)));
}

if ($act === 'export') {
    list($where, $args) = eq_filter();
    $cs = array('expired' => '已過期', 'soon' => '30 天內到期', 'ok' => '有效', '' => '');
    $lines = array();
    foreach (eq_rows($where, $args) as $r) {
        $lines[] = array($r['code'], $r['name'], $r['model'], $r['qty'], $r['avail'], $r['location'], $r['cert_no'], (string)$r['cert_expiry'], $cs[$r['cert_state']],
            (string)$r['last_user'], (string)$r['last_out_at'], (string)$r['last_back_at'], (string)$r['remark']);
    }
    eq_xls('設備清單', array('設備編號', '設備名稱', '型號', '數量', '可借數量', '存放位置', '校驗證書號', '證書有效期', '證書狀態', '最後使用人', '借出時間', '歸還時間', '備註'), $lines);
}

if ($act === 'save') {
    if (!eq_can_edit()) fail('只有設備管理人或管理員可以維護設備資料');
    $id = param_int('id');
    $name = trim(param('name'));
    if ($name === '') fail('請填寫設備名稱');
    $qty = trim(param('qty'));
    if (!preg_match('/^\d{1,6}$/', $qty) || (int)$qty < 1) fail('數量須為正整數');
    $qty = (int)$qty;
    $exp = trim(param('cert_expiry'));
    if ($exp !== '' && !date_or_null($exp)) fail('證書有效期格式不正確');
    $data = array('code' => mb_substr(trim(param('code')), 0, 50), 'name' => mb_substr($name, 0, 100), 'model' => mb_substr(trim(param('model')), 0, 100),
        'qty' => $qty, 'location' => mb_substr(trim(param('location')), 0, 200), 'cert_no' => mb_substr(trim(param('cert_no')), 0, 100),
        'cert_expiry' => $exp === '' ? null : $exp, 'remark' => mb_substr(param('remark'), 0, 2000));
    if ($data['code'] !== '' && db_val('SELECT id FROM pm_equip WHERE code = ? AND id <> ?', array($data['code'], $id))) fail('設備編號已存在');
    $photos = files_collect('f_photo');
    foreach ($photos as $f) if (!file_is_image($f['name'])) fail('實物圖片只能是 JPG、PNG 或 GIF');
    $certs = files_collect('f_cert');
    db_tx(function () use (&$id, $data, $qty, $photos, $certs, $uid) {
        if ($id) {
            $row = db_row('SELECT id FROM pm_equip WHERE id = ? FOR UPDATE', array($id));
            if (!$row) throw new PmError('設備不存在');
            $out = eq_out_qty($id);
            if ($qty < $out) throw new PmError('數量不能少於已借出的 ' . $out . ' 件');
            $sets = array();
            $vals = array();
            foreach ($data as $k => $v) { $sets[] = "`$k` = ?"; $vals[] = $v; }
            $vals[] = now();
            $vals[] = $id;
            db_q('UPDATE pm_equip SET ' . implode(', ', $sets) . ', updated_at = ? WHERE id = ?', $vals);
            $del = files_del_param();
            if ($del) files_delete('equip', $id, $del);
        } else {
            $id = db_insert('pm_equip', $data + array('user_id' => $uid, 'created_at' => now()));
        }
        files_store($photos, 'equip', $id, 'photo', $uid);
        files_store($certs, 'equip', $id, 'cert', $uid);
    });
    ok('保存成功', array('id' => (int)$id));
}

if ($act === 'delete') {
    if (!eq_can_edit()) fail('只有設備管理人或管理員可以刪除設備');
    $ids = array_values(array_filter(array_map('intval', explode(',', param('ids')))));
    if (!$ids) fail('請選擇設備');
    $in = implode(',', $ids);
    if (db_val("SELECT COUNT(*) FROM pm_equip_loans WHERE equip_id IN ($in) AND status IN (" . EQ_PENDING . ',' . EQ_OUT . ',' . EQ_RETURNING . ')')) fail('所選設備有未閉合的借用申請或借出記錄，不能刪除');
    db_tx(function () use ($ids, $in) {
        db_q("DELETE FROM pm_equip_loans WHERE equip_id IN ($in)");
        foreach ($ids as $id) {
            files_delete('equip', $id);
            db_q('DELETE FROM pm_equip WHERE id = ?', array($id));
        }
    });
    ok('刪除成功');
}

if ($act === 'loans') {
    list($limit, $offset) = page_args();
    list($where, $args) = eq_loan_filter($uid);
    $total = (int)db_val('SELECT COUNT(*) FROM pm_equip_loans l JOIN pm_equip e ON e.id = l.equip_id LEFT JOIN pm_users u ON u.id = l.user_id WHERE '
        . ($where ? implode(' AND ', $where) : '1=1'), $args);
    $rows = eq_loan_rows($where, $args, $limit, $offset);
    $mgr = is_equip_mgr();
    foreach ($rows as &$r) {
        $own = (int)$r['user_id'] === $uid;
        $r['can_cancel'] = $own && $r['status'] === EQ_PENDING;
        $r['can_return'] = $own && $r['status'] === EQ_OUT;
        $r['can_approve'] = $mgr && $r['status'] === EQ_PENDING;
        $r['can_confirm'] = $mgr && $r['status'] === EQ_RETURNING;
    }
    unset($r);
    json_out(array('total' => $total, 'rows' => $rows));
}

if ($act === 'loan_export') {
    list($where, $args) = eq_loan_filter($uid);
    $lines = array();
    foreach (eq_loan_rows($where, $args) as $r) {
        $lines[] = array($r['id'], $r['equip_code'], $r['equip_name'], $r['equip_model'], $r['qty'], $r['user_name'], trim($r['project_code'] . ' ' . $r['project_name']),
            $r['purpose'], (string)$r['plan_back'], $r['apply_at'], $r['status_text'], $r['approve_user'], (string)$r['approve_at'], $r['approve_note'],
            (string)$r['out_at'], (string)$r['return_at'], $r['return_note'], $r['confirm_user'], (string)$r['back_at'], $r['confirm_note']);
    }
    eq_xls('設備借用記錄', array('申請號', '設備編號', '設備名稱', '型號', '數量', '申請人', '關聯工程', '用途', '預計歸還', '申請時間', '狀態', '審批人', '審批時間',
        '審批意見', '借出時間', '申請歸還時間', '歸還說明', '確認人', '歸還時間', '確認意見'), $lines);
}

if ($act === 'apply') {
    if (!equip_managers()) fail('系統尚未設定設備管理人，請聯繫管理員到「控制面板 → 設備管理人」設定');
    $eid = param_int('equip_id');
    $qty = trim(param('qty'));
    if (!preg_match('/^\d{1,6}$/', $qty) || (int)$qty < 1) fail('借用數量須為正整數');
    $qty = (int)$qty;
    $purpose = trim(param('purpose'));
    if ($purpose === '') fail('請填寫用途');
    $pid = param_int('project_id');
    if ($pid && !can_see_project($pid)) fail('項目不存在');
    $back = trim(param('plan_back'));
    if ($back !== '' && (!date_or_null($back) || $back < date('Y-m-d'))) fail('預計歸還日期不正確');
    $e = db_row('SELECT id, qty FROM pm_equip WHERE id = ?', array($eid));
    if (!$e) fail('設備不存在');
    $avail = (int)$e['qty'] - eq_out_qty($eid);
    if ($qty > $avail) fail('可借數量不足（目前可借 ' . max(0, $avail) . ' 件）');
    db_insert('pm_equip_loans', array('equip_id' => $eid, 'user_id' => $uid, 'qty' => $qty, 'project_id' => $pid, 'purpose' => mb_substr($purpose, 0, 500),
        'plan_back' => $back === '' ? null : $back, 'status' => EQ_PENDING, 'apply_at' => now()));
    ok('已提交申請，請等待設備管理人審批');
}

if ($act === 'cancel') {
    $l = eq_loan(param_int('id'));
    if ((int)$l['user_id'] !== $uid || (int)$l['status'] !== EQ_PENDING) fail('只能取消自己待審批的申請');
    db_q('UPDATE pm_equip_loans SET status = ? WHERE id = ? AND status = ?', array(EQ_CANCELLED, $l['id'], EQ_PENDING));
    ok('已取消申請');
}

if ($act === 'approve') {
    if (!is_equip_mgr()) fail('只有設備管理人可以審批借用申請');
    $id = param_int('id');
    $agree = param('agree') === '1';
    $note = mb_substr(trim(param('note')), 0, 500);
    if (!$agree && $note === '') fail('拒絕時請填寫意見');
    db_tx(function () use ($id, $agree, $note, $uid) {
        $l = db_row('SELECT * FROM pm_equip_loans WHERE id = ? FOR UPDATE', array($id));
        if (!$l || (int)$l['status'] !== EQ_PENDING) throw new PmError('該申請已處理，請刷新');
        $now = now();
        if (!$agree) {
            db_q('UPDATE pm_equip_loans SET status = ?, approve_user_id = ?, approve_at = ?, approve_note = ?, notify = 1 WHERE id = ?', array(EQ_REJECTED, $uid, $now, $note, $id));
            return;
        }
        $e = db_row('SELECT id, qty FROM pm_equip WHERE id = ? FOR UPDATE', array($l['equip_id']));
        if (!$e) throw new PmError('設備不存在');
        $avail = (int)$e['qty'] - eq_out_qty($e['id']);
        if ((int)$l['qty'] > $avail) throw new PmError('可借數量不足（目前可借 ' . max(0, $avail) . ' 件），不能同意');
        db_q('UPDATE pm_equip_loans SET status = ?, approve_user_id = ?, approve_at = ?, approve_note = ?, out_at = ?, notify = 1 WHERE id = ?',
            array(EQ_OUT, $uid, $now, $note, $now, $id));
        db_q('UPDATE pm_equip SET last_loan_id = ? WHERE id = ?', array($id, $e['id']));
    });
    ok($agree ? '已同意，設備已借出' : '已拒絕申請');
}

if ($act === 'return') {
    $id = param_int('id');
    $l = eq_loan($id);
    if ((int)$l['user_id'] !== $uid || (int)$l['status'] !== EQ_OUT) fail('只能歸還自己已借出的設備');
    db_q('UPDATE pm_equip_loans SET status = ?, return_at = ?, return_note = ?, notify = 0 WHERE id = ? AND status = ?',
        array(EQ_RETURNING, now(), mb_substr(trim(param('note')), 0, 500), $id, EQ_OUT));
    ok('已提交歸還，請等待設備管理人確認');
}

if ($act === 'confirm') {
    if (!is_equip_mgr()) fail('只有設備管理人可以確認歸還');
    $id = param_int('id');
    $agree = param('agree') === '1';
    $note = mb_substr(trim(param('note')), 0, 500);
    if (!$agree && $note === '') fail('退回時請填寫原因');
    db_tx(function () use ($id, $agree, $note, $uid) {
        $l = db_row('SELECT * FROM pm_equip_loans WHERE id = ? FOR UPDATE', array($id));
        if (!$l || (int)$l['status'] !== EQ_RETURNING) throw new PmError('該記錄已處理，請刷新');
        if ($agree) {
            db_q('UPDATE pm_equip_loans SET status = ?, confirm_user_id = ?, back_at = ?, confirm_note = ?, notify = 1 WHERE id = ?', array(EQ_RETURNED, $uid, now(), $note, $id));
        } else {
            // 未收到設備：退回為「已借出」，由使用人重新歸還
            db_q('UPDATE pm_equip_loans SET status = ?, return_at = NULL, confirm_note = ?, notify = 1 WHERE id = ?', array(EQ_OUT, $note, $id));
        }
    });
    ok($agree ? '已確認歸還，流程已閉合' : '已退回，使用人需重新歸還');
}

if ($act === 'seen') {
    db_q('UPDATE pm_equip_loans SET notify = 0 WHERE user_id = ? AND notify = 1', array($uid));
    ok('');
}
fail('未知操作');
