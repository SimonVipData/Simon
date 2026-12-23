<?php
/** 工程實務 - 材料采購：下單人建立采購單並指定采購人，采購人更新狀態（已訂 / 途中 / 到貨），按下單日期 + 采購周期計算預計到貨日 */
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/files.php';
$act = param('act', 'list');
api_guard(false, !in_array($act, array('opts', 'list', 'export'), true));
$me = current_user();
$uid = (int)$me['id'];
menu_guard('purchase');

function po_status_defs() { return array(0 => '已訂', 1 => '途中', 2 => '到貨'); }

function po_get($id) {
    $r = db_row('SELECT m.* FROM pm_purchase m WHERE m.id = ? AND ' . purchase_scope_sql('m'), array((int)$id));
    if (!$r) throw new PmError('采購單不存在');
    return $r;
}

function po_next_no() {
    $max = 0;
    foreach (db_rows('SELECT sn FROM pm_purchase WHERE sn LIKE ? FOR UPDATE', array('PO-' . date('Y') . '%')) as $r) {
        if (preg_match('/-(\d+)$/', $r['sn'], $m)) $max = max($max, (int)$m[1]);
    }
    return 'PO-' . date('Ym') . '-' . str_pad($max + 1, 3, '0', STR_PAD_LEFT);
}

function po_eta($date, $days) {
    return date('Y-m-d', strtotime($date . ' +' . (int)$days . ' days'));
}

function po_name_sql($a) { return "COALESCE(NULLIF($a.real_name, ''), $a.username)"; }

function po_filter() {
    $uid = (int)current_user()['id'];
    $where = array(purchase_scope_sql('m'));
    $args = array();
    if (($pid = param_int('project_id')) > 0) { $where[] = 'm.project_id = ?'; $args[] = $pid; }
    $st = param('status');
    if ($st !== '' && ctype_digit($st)) { $where[] = 'm.status = ?'; $args[] = (int)$st; }
    elseif ($st === 'open') $where[] = 'm.status < 2';
    elseif ($st === 'late') { $where[] = 'm.status < 2 AND m.eta < ?'; $args[] = date('Y-m-d'); }
    $scope = param('scope');
    if ($scope === 'buy') { $where[] = 'm.buyer_id = ?'; $args[] = $uid; }
    elseif ($scope === 'mine') { $where[] = 'm.user_id = ?'; $args[] = $uid; }
    if (($bid = param_int('buyer_id')) > 0) { $where[] = 'm.buyer_id = ?'; $args[] = $bid; }
    if ($d = date_or_null(param('date_from'))) { $where[] = 'm.order_date >= ?'; $args[] = $d; }
    if ($d = date_or_null(param('date_to'))) { $where[] = 'm.order_date <= ?'; $args[] = $d; }
    $kw = trim(param('keyword'));
    if ($kw !== '') {
        $where[] = '(m.sn LIKE ? OR m.name LIKE ? OR m.model LIKE ? OR m.ref_url LIKE ? OR m.remark LIKE ?)';
        $args = array_merge($args, array_fill(0, 5, like_kw($kw)));
    }
    return array($where, $args);
}

function po_rows($where, $args, $limit = null, $offset = 0) {
    $sql = 'SELECT m.*, p.code AS project_code, p.name AS project_name, ' . po_name_sql('u') . ' AS user_name, ' . po_name_sql('b') . ' AS buyer_name, ' . po_name_sql('s') . ' AS status_name
            FROM pm_purchase m LEFT JOIN pm_projects p ON p.id = m.project_id LEFT JOIN pm_users u ON u.id = m.user_id LEFT JOIN pm_users b ON b.id = m.buyer_id LEFT JOIN pm_users s ON s.id = m.status_by
            WHERE ' . implode(' AND ', $where) . ' ORDER BY m.id DESC';
    if ($limit !== null) $sql .= ' LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset;
    $rows = db_rows($sql, $args);
    $fmap = files_map('purchase', array_map('intval', array_column($rows, 'id')));
    $uid = (int)current_user()['id'];
    $defs = po_status_defs();
    $today = date('Y-m-d');
    foreach ($rows as &$r) {
        $id = (int)$r['id'];
        foreach (array('id', 'project_id', 'user_id', 'buyer_id', 'status', 'lead_days') as $k) $r[$k] = (int)$r[$k];
        $r['qty'] = $r['qty'] === null ? '' : rtrim(rtrim($r['qty'], '0'), '.');
        $r['status_text'] = isset($defs[$r['status']]) ? $defs[$r['status']] : '';
        $r['late'] = $r['status'] < 2 && $r['eta'] && $r['eta'] < $today ? 1 : 0;
        $r['files_ref'] = isset($fmap[$id]['ref']) ? $fmap[$id]['ref'] : array();
        $r['can_edit'] = is_admin() || ($r['user_id'] === $uid && $r['status'] < 2);
        $r['can_status'] = is_admin() || $r['buyer_id'] === $uid;
    }
    unset($r);
    return $rows;
}

if ($act === 'opts') {
    $members = array();
    foreach (db_rows('SELECT user_id, project_id FROM pm_user_projects') as $r) $members[(int)$r['project_id']][] = (int)$r['user_id'];
    json_out(array('ok' => true, 'is_admin' => is_admin(), 'status' => po_status_defs(),
        'projects' => db_rows('SELECT p.id, p.code, p.name FROM pm_projects p WHERE ' . project_scope_sql('p.id') . ' ORDER BY p.id'),
        'users' => user_options(), 'members' => (object)$members,
        'materials' => db_rows("SELECT DISTINCT name, model, unit FROM pm_materials WHERE name <> '' ORDER BY name, model LIMIT 1000")));
}

if ($act === 'list') {
    list($limit, $offset) = page_args();
    list($where, $args) = po_filter();
    $total = (int)db_val('SELECT COUNT(*) FROM pm_purchase m WHERE ' . implode(' AND ', $where), $args);
    json_out(array('total' => $total, 'rows' => po_rows($where, $args, $limit, $offset)));
}

if ($act === 'seen') {
    db_q('UPDATE pm_purchase SET notify = 0 WHERE user_id = ? AND notify = 1', array($uid));
    db_q('UPDATE pm_purchase SET buyer_new = 0 WHERE buyer_id = ? AND buyer_new = 1', array($uid));
    ok('');
}

if ($act === 'save') {
    $id = param_int('id');
    $name = trim(param('name'));
    if ($name === '') fail('請填寫材料名稱');
    $qty = trim(param('qty'));
    if ($qty === '' || !is_numeric($qty) || (float)$qty <= 0) fail('數量必須大於 0');
    $date = trim(param('order_date'));
    if (!date_or_null($date)) fail('請填寫下單日期');
    $days = trim(param('lead_days'));
    if ($days === '' || !ctype_digit($days) || (int)$days > 3650) fail('采購周期請填寫 0–3650 的天數');
    $url = trim(param('ref_url'));
    if ($url !== '' && !preg_match('#^https?://\S+$#i', $url)) fail('參考網址須以 http:// 或 https:// 開頭');
    $buyer = param_int('buyer_id');
    if (!$buyer || !db_val('SELECT 1 FROM pm_users WHERE id = ? AND status = 1', array($buyer))) fail('請選擇采購人');
    $pid = param_int('project_id');
    $data = array('name' => mb_substr($name, 0, 200), 'model' => mb_substr(trim(param('model')), 0, 200), 'qty' => round((float)$qty, 3),
        'unit' => mb_substr(trim(param('unit')), 0, 20), 'ref_url' => mb_substr($url, 0, 500), 'buyer_id' => $buyer, 'order_date' => $date,
        'lead_days' => (int)$days, 'eta' => po_eta($date, $days), 'remark' => mb_substr(param('remark'), 0, 5000), 'updated_at' => now());
    $files = files_collect('f_ref');
    if ($id) {
        $r = po_get($id);
        if (!is_admin() && !((int)$r['user_id'] === $uid && (int)$r['status'] < 2)) fail('只有下單人在到貨前，或管理員可以修改');
        if ($pid !== (int)$r['project_id']) {
            if (!$pid || !db_val('SELECT 1 FROM pm_projects WHERE id = ?', array($pid)) || !can_see_project($pid)) fail('只能選擇自己所屬的工程');
            $data['project_id'] = $pid;
        }
        if ($buyer !== (int)$r['buyer_id']) $data['buyer_new'] = $buyer === $uid ? 0 : 1;
        db_tx(function () use ($id, $data, $files, $uid) {
            db_update('pm_purchase', $data, $id);
            $del = files_del_param();
            if ($del) files_delete('purchase', $id, array_map('intval', array_column(db_rows("SELECT id FROM pm_files WHERE module = 'purchase' AND ref_id = ? AND id IN (" . implode(',', $del) . ')', array($id)), 'id')));
            files_store($files, 'purchase', $id, 'ref', $uid);
        });
        ok('保存成功', array('id' => $id));
    }
    if (!$pid || !db_val('SELECT 1 FROM pm_projects WHERE id = ?', array($pid))) fail('請選擇項目');
    if (!can_see_project($pid)) fail('只能對自己所屬的工程下單');
    $sn = '';
    db_tx(function () use (&$id, &$sn, $pid, $data, $files, $uid, $buyer) {
        $sn = po_next_no();
        $id = db_insert('pm_purchase', $data + array('sn' => $sn, 'project_id' => $pid, 'status' => 0, 'user_id' => $uid, 'buyer_new' => $buyer === $uid ? 0 : 1, 'created_at' => now()));
        files_store($files, 'purchase', $id, 'ref', $uid);
    });
    ok('采購單 ' . $sn . ' 已建立', array('id' => (int)$id, 'sn' => $sn));
}

if ($act === 'status') {
    $r = po_get(param_int('id'));
    if (!is_admin() && (int)$r['buyer_id'] !== $uid) fail('只有采購人或管理員可以修改狀態');
    $st = param_int('status');
    if (!array_key_exists($st, po_status_defs())) fail('狀態無效');
    if ($st === (int)$r['status']) ok('狀態未改變');
    $arrived = null;
    if ($st === 2) {
        $arrived = date_or_null(param('arrived_date')) ?: date('Y-m-d');
        if ($arrived > date('Y-m-d')) fail('到貨日期不能晚於今天');
    }
    db_q('UPDATE pm_purchase SET status = ?, arrived_date = ?, status_at = ?, status_by = ?, notify = ?, updated_at = ? WHERE id = ?',
        array($st, $arrived, now(), $uid, (int)$r['user_id'] === $uid ? 0 : 1, now(), $r['id']));
    $defs = po_status_defs();
    ok('狀態已改為「' . $defs[$st] . '」');
}

if ($act === 'delete') {
    $ids = array_values(array_filter(array_map('intval', explode(',', param('ids')))));
    if (!$ids) fail('請選擇采購單');
    foreach ($ids as $id) {
        $r = po_get($id);
        if (!is_admin() && !((int)$r['user_id'] === $uid && (int)$r['status'] < 2)) fail('采購單 ' . $r['sn'] . ' 不能刪除：只有下單人在到貨前，或管理員可以刪除');
    }
    db_tx(function () use ($ids) {
        foreach ($ids as $id) {
            files_delete('purchase', $id);
            db_q('DELETE FROM pm_purchase WHERE id = ?', array($id));
        }
    });
    ok('刪除成功');
}

if ($act === 'export') {
    list($where, $args) = po_filter();
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header("Content-Disposition: attachment; filename=\"purchase.xls\"; filename*=UTF-8''" . rawurlencode('材料采購_' . date('YmdHi') . '.xls'));
    $heads = array('序', '采購單號', '項目', '材料名稱', '型號', '數量', '單位', '參考網址', '參考附件', '下單人', '采購人', '狀態', '下單日期', '采購周期（天）', '預計到貨日', '到貨日期', '備註');
    echo "\xEF\xBB\xBF<html><head><meta http-equiv=\"Content-Type\" content=\"text/html; charset=utf-8\"/></head><body><table border=\"1\"><tr>";
    foreach ($heads as $x) echo '<th>' . h($x) . '</th>';
    echo '</tr>';
    $n = 0;
    foreach (po_rows($where, $args) as $r) {
        $line = array(++$n, $r['sn'], trim($r['project_code'] . ' ' . $r['project_name']), $r['name'], $r['model'], $r['qty'], $r['unit'], $r['ref_url'],
            implode('、', array_column($r['files_ref'], 'name')), $r['user_name'], $r['buyer_name'], $r['status_text'] . ($r['late'] ? '（已逾期）' : ''),
            $r['order_date'], $r['lead_days'], $r['eta'], (string)$r['arrived_date'], (string)$r['remark']);
        echo '<tr' . ($r['late'] ? ' style="color:#d93025;"' : '') . '>';
        foreach ($line as $x) echo '<td style="mso-number-format:\'\\@\';">' . nl2br(h($x)) . '</td>';
        echo '</tr>';
    }
    echo '</table></body></html>';
    exit;
}
fail('未知操作');
