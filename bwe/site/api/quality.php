<?php
/** 工程實務 - 質量整改：用戶對所屬工程發出整改單 → 指定人員整改並提交 → 創建人確認完成或退回 */
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/files.php';
$act = param('act', 'list');
api_guard(false, !in_array($act, array('opts', 'list', 'get', 'export', 'print'), true));
$me = current_user();
$uid = (int)$me['id'];
menu_guard('quality');

define('QR_OPEN', 0);
define('QR_SUBMITTED', 1);
define('QR_DONE', 2);

function qr_status_text($r) {
    $s = (int)$r['status'];
    if ($s === QR_DONE) return '已完成';
    if ($s === QR_SUBMITTED) return '待確認';
    return (int)$r['return_n'] > 0 ? '已退回待整改' : '待整改';
}

function qr_name_sql($a) {
    return "COALESCE(NULLIF($a.real_name, ''), $a.username)";
}

/** 年月流水編號：QR-202612-001，三位數每年重新計數 */
function qr_next_no() {
    $max = 0;
    foreach (db_rows('SELECT sn FROM pm_quality WHERE sn LIKE ? FOR UPDATE', array('QR-' . date('Y') . '%')) as $r) {
        if (preg_match('/-(\d+)$/', $r['sn'], $m)) $max = max($max, (int)$m[1]);
    }
    return 'QR-' . date('Ym') . '-' . str_pad($max + 1, 3, '0', STR_PAD_LEFT);
}

function qr_log($id, $action, $note = '') {
    db_insert('pm_quality_logs', array('quality_id' => (int)$id, 'user_id' => (int)current_user()['id'], 'action' => $action, 'note' => mb_substr($note, 0, 1000), 'created_at' => now()));
}

function qr_get($id, $lock = false) {
    $r = db_row('SELECT s.* FROM pm_quality s WHERE s.id = ? AND ' . quality_scope_sql('s') . ($lock ? ' FOR UPDATE' : ''), array((int)$id));
    if (!$r) throw new PmError('整改單不存在');
    return $r;
}

function qr_filter($uid) {
    $where = array(quality_scope_sql('s'));
    $args = array();
    if (($pid = param_int('project_id')) > 0) { $where[] = 's.project_id = ?'; $args[] = $pid; }
    $st = param('status');
    if ($st !== '' && ctype_digit($st)) { $where[] = 's.status = ?'; $args[] = (int)$st; }
    elseif ($st === 'open') $where[] = 's.status < ' . QR_DONE;
    elseif ($st === 'overdue') { $where[] = 's.status < ' . QR_DONE . ' AND s.deadline < ?'; $args[] = date('Y-m-d'); }
    elseif ($st === 'returned') $where[] = 's.status = ' . QR_OPEN . ' AND s.return_n > 0';
    $scope = param('scope');
    if ($scope === 'fix') { $where[] = 's.assignee_id = ?'; $args[] = $uid; }
    elseif ($scope === 'todo_fix') { $where[] = 's.assignee_id = ? AND s.status = ' . QR_OPEN; $args[] = $uid; }
    elseif ($scope === 'todo_confirm') { $where[] = 's.issuer_id = ? AND s.status = ' . QR_SUBMITTED; $args[] = $uid; }
    elseif ($scope === 'issued') { $where[] = 's.issuer_id = ?'; $args[] = $uid; }
    $kw = trim(param('keyword'));
    if ($kw !== '') {
        $where[] = '(s.sn LIKE ? OR s.title LIKE ? OR s.location LIKE ? OR s.ref_note LIKE ? OR au.username LIKE ? OR au.real_name LIKE ?)';
        $args = array_merge($args, array_fill(0, 6, like_kw($kw)));
    }
    foreach (array('from' => '>=', 'to' => '<=') as $k => $op) {
        $d = date_or_null(param('issued_' . $k));
        if ($d) { $where[] = "s.issued_at $op ?"; $args[] = $d . ($k === 'from' ? ' 00:00:00' : ' 23:59:59'); }
    }
    return array($where, $args);
}

function qr_rows($where, $args, $limit = null, $offset = 0) {
    $sql = 'SELECT s.*, p.code AS project_code, p.name AS project_name, ' . qr_name_sql('au') . ' AS assignee_name, ' . qr_name_sql('iu') . ' AS issuer_name
            FROM pm_quality s JOIN pm_projects p ON p.id = s.project_id LEFT JOIN pm_users au ON au.id = s.assignee_id LEFT JOIN pm_users iu ON iu.id = s.issuer_id
            WHERE ' . implode(' AND ', $where) . ' ORDER BY s.id DESC';
    if ($limit !== null) $sql .= ' LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset;
    $rows = db_rows($sql, $args);
    $fmap = files_map('quality', array_map('intval', array_column($rows, 'id')));
    $uid = (int)current_user()['id'];
    $today = date('Y-m-d');
    foreach ($rows as &$r) {
        $id = (int)$r['id'];
        $st = (int)$r['status'];
        $r['status'] = $st;
        $r['return_n'] = (int)$r['return_n'];
        $r['status_text'] = qr_status_text($r);
        $r['overdue'] = $st < QR_DONE && $r['deadline'] && $r['deadline'] < $today ? 1 : 0;
        $r['late'] = $st === QR_DONE && $r['deadline'] && $r['done_date'] && $r['done_date'] > $r['deadline'] ? 1 : 0;
        foreach (array('defect', 'ref', 'after') as $f) $r['files_' . $f] = isset($fmap[$id][$f]) ? $fmap[$id][$f] : array();
        $creator = (int)$r['issuer_id'] === $uid;
        $r['can_edit'] = $creator && $st === QR_OPEN;
        $r['can_submit'] = (int)$r['assignee_id'] === $uid && $st === QR_OPEN;
        $r['can_confirm'] = $creator && $st === QR_SUBMITTED;
        $r['can_delete'] = is_admin() || ($creator && $st === QR_OPEN);
    }
    unset($r);
    return $rows;
}

/** 要刪除的附件只限該整改單指定欄位的附件 */
function qr_del_ids($id, $fields) {
    $del = files_del_param();
    if (!$del) return array();
    return array_map('intval', array_column(db_rows("SELECT id FROM pm_files WHERE module = 'quality' AND ref_id = ? AND field IN ('" . implode("','", $fields) . "') AND id IN (" . implode(',', $del) . ')', array((int)$id)), 'id'));
}

function qr_images($field, $label) {
    $list = files_collect('f_' . $field);
    foreach ($list as $f) if (!file_is_image($f['name'])) fail($label . '只能是 JPG、PNG 或 GIF 圖片');
    return $list;
}

if ($act === 'opts') {
    $members = array();
    foreach (db_rows('SELECT user_id, project_id FROM pm_user_projects') as $r) $members[(int)$r['project_id']][] = (int)$r['user_id'];
    json_out(array('ok' => true, 'is_admin' => is_admin(),
        'projects' => db_rows('SELECT p.id, p.code, p.name FROM pm_projects p WHERE ' . project_scope_sql('p.id') . ' ORDER BY p.id'),
        'users' => user_options(), 'members' => (object)$members));
}

if ($act === 'list') {
    list($limit, $offset) = page_args();
    list($where, $args) = qr_filter($uid);
    $total = (int)db_val('SELECT COUNT(*) FROM pm_quality s LEFT JOIN pm_users au ON au.id = s.assignee_id WHERE ' . implode(' AND ', $where), $args);
    json_out(array('total' => $total, 'rows' => qr_rows($where, $args, $limit, $offset)));
}

if ($act === 'get') {
    $s = qr_get(param_int('id'));
    $rows = qr_rows(array('s.id = ?'), array((int)$s['id']));
    $acts = array('issue' => '發出整改單', 'edit' => '修改整改單', 'submit' => '提交整改', 'confirm' => '確認完成', 'return' => '退回重新整改');
    $logs = db_rows('SELECT l.action, l.note, l.created_at, ' . qr_name_sql('u') . ' AS user_name FROM pm_quality_logs l LEFT JOIN pm_users u ON u.id = l.user_id WHERE l.quality_id = ? ORDER BY l.id', array($s['id']));
    foreach ($logs as &$l) $l['action_text'] = isset($acts[$l['action']]) ? $acts[$l['action']] : $l['action'];
    unset($l);
    if ((int)$s['assignee_id'] === $uid && (int)$s['notify']) db_q('UPDATE pm_quality SET notify = 0 WHERE id = ?', array($s['id']));
    json_out(array('ok' => true, 'row' => $rows[0], 'logs' => $logs));
}

if ($act === 'save') {
    $id = param_int('id');
    $title = trim(param('title'));
    if ($title === '') fail('請填寫質量缺陷描述');
    $deadline = trim(param('deadline'));
    if (!date_or_null($deadline)) fail('請填寫整改期限');
    $asg = param_int('assignee_id');
    if (!$asg || !db_val('SELECT 1 FROM pm_users WHERE id = ? AND status = 1', array($asg))) fail('請選擇指定整改人員');
    $data = array('title' => mb_substr($title, 0, 5000), 'location' => mb_substr(trim(param('location')), 0, 200), 'ref_note' => mb_substr(param('ref_note'), 0, 5000),
        'deadline' => $deadline, 'assignee_id' => $asg, 'updated_at' => now());
    $imgs = qr_images('defect', '缺陷圖片');
    $refs = files_collect('f_ref');
    if ($id) {
        $s = qr_get($id);
        if ((int)$s['issuer_id'] !== $uid) fail('只有創建人可以修改整改單');
        if ((int)$s['status'] !== QR_OPEN) fail('整改人員已提交，不能修改');
        db_tx(function () use ($id, $data, $imgs, $refs, $uid, $s) {
            db_update('pm_quality', $data, $id);
            $del = qr_del_ids($id, array('defect', 'ref'));
            if ($del) files_delete('quality', $id, $del);
            files_store($imgs, 'quality', $id, 'defect', $uid);
            files_store($refs, 'quality', $id, 'ref', $uid);
            qr_log($id, 'edit', (int)$s['assignee_id'] !== (int)$data['assignee_id'] ? '更改指定整改人員' : '');
        });
        ok('保存成功', array('id' => $id));
    }
    $pid = param_int('project_id');
    if (!$pid || !db_val('SELECT 1 FROM pm_projects WHERE id = ?', array($pid))) fail('請選擇關聯工程');
    if (!can_see_project($pid)) fail('只能對自己所屬的工程發出整改單');
    $sn = '';
    db_tx(function () use (&$id, &$sn, $pid, $data, $imgs, $refs, $uid) {
        $sn = qr_next_no();
        $id = db_insert('pm_quality', $data + array('sn' => $sn, 'project_id' => $pid, 'status' => QR_OPEN, 'issuer_id' => $uid, 'issued_at' => now()));
        files_store($imgs, 'quality', $id, 'defect', $uid);
        files_store($refs, 'quality', $id, 'ref', $uid);
        qr_log($id, 'issue');
    });
    ok('整改單 ' . $sn . ' 已發出', array('id' => (int)$id, 'sn' => $sn));
}

if ($act === 'submit') {
    $id = param_int('id');
    $s = qr_get($id);
    if ((int)$s['assignee_id'] !== $uid) fail('只有指定整改人員可以提交整改');
    if ((int)$s['status'] !== QR_OPEN) fail('該整改單已提交，請刷新');
    $done = trim(param('done_date'));
    if (!date_or_null($done)) fail('請填寫完成日期');
    if ($done > date('Y-m-d')) fail('完成日期不能晚於今天');
    $imgs = qr_images('after', '整改後圖片');
    $del = qr_del_ids($id, array('after'));
    $left = 0;
    foreach (db_rows("SELECT id FROM pm_files WHERE module = 'quality' AND ref_id = ? AND field = 'after'", array($id)) as $f) if (!in_array((int)$f['id'], $del, true)) $left++;
    if ($left + count($imgs) < 1) fail('請上傳整改後圖片');
    $note = mb_substr(param('fix_note'), 0, 5000);
    db_tx(function () use ($id, $done, $imgs, $del, $note, $uid) {
        $n = db_q('UPDATE pm_quality SET status = ?, done_date = ?, fix_note = ?, submit_at = ?, updated_at = ? WHERE id = ? AND status = ?',
            array(QR_SUBMITTED, $done, $note, now(), now(), $id, QR_OPEN))->rowCount();
        if (!$n) throw new PmError('該整改單已提交，請刷新');
        if ($del) files_delete('quality', $id, $del);
        files_store($imgs, 'quality', $id, 'after', $uid);
        qr_log($id, 'submit', $note);
    });
    ok('已提交，請等待創建人確認');
}

if ($act === 'confirm') {
    $id = param_int('id');
    $agree = param('agree') === '1';
    $note = mb_substr(trim(param('note')), 0, 500);
    if (!$agree && $note === '') fail('退回時請填寫原因');
    db_tx(function () use ($id, $agree, $note, $uid) {
        $s = qr_get($id, true);
        if ((int)$s['issuer_id'] !== $uid) throw new PmError('只有創建人可以確認');
        if ((int)$s['status'] !== QR_SUBMITTED) throw new PmError('該整改單不是「待確認」狀態，請刷新');
        if ($agree) {
            db_q('UPDATE pm_quality SET status = ?, confirm_at = ?, confirm_note = ?, notify = 1, updated_at = ? WHERE id = ?', array(QR_DONE, now(), $note, now(), $id));
        } else {
            db_q('UPDATE pm_quality SET status = ?, confirm_at = ?, confirm_note = ?, return_n = return_n + 1, updated_at = ? WHERE id = ?', array(QR_OPEN, now(), $note, now(), $id));
        }
        qr_log($id, $agree ? 'confirm' : 'return', $note);
    });
    ok($agree ? '已確認完成，整改單已閉合' : '已退回，整改人員需重新整改');
}

if ($act === 'delete') {
    $ids = array_values(array_filter(array_map('intval', explode(',', param('ids')))));
    if (!$ids) fail('請選擇整改單');
    foreach ($ids as $id) {
        $s = qr_get($id);
        if (!is_admin() && !((int)$s['issuer_id'] === $uid && (int)$s['status'] === QR_OPEN)) fail('整改單 ' . $s['sn'] . ' 不能刪除：只有管理員，或創建人在整改人員提交前可以刪除');
    }
    db_tx(function () use ($ids) {
        foreach ($ids as $id) {
            files_delete('quality', $id);
            db_q('DELETE FROM pm_quality_logs WHERE quality_id = ?', array($id));
            db_q('DELETE FROM pm_quality WHERE id = ?', array($id));
        }
    });
    ok('刪除成功');
}

if ($act === 'seen') {
    db_q('UPDATE pm_quality SET notify = 0 WHERE assignee_id = ? AND notify = 1', array($uid));
    ok('');
}

if ($act === 'export') {
    list($where, $args) = qr_filter($uid);
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header("Content-Disposition: attachment; filename=\"quality.xls\"; filename*=UTF-8''" . rawurlencode('質量整改單_' . date('YmdHi') . '.xls'));
    $heads = array('編號', '關聯工程', '狀態', '質量缺陷描述', '位置', '缺陷圖片(張)', '整改的參考資料', '參考附件(個)', '整改期限', '指定整改人員', '創建人', '創建時間',
        '整改說明', '整改後圖片(張)', '完成日期', '創建人確認時間', '確認 / 退回意見');
    echo "\xEF\xBB\xBF<html><head><meta http-equiv=\"Content-Type\" content=\"text/html; charset=utf-8\"/></head><body><table border=\"1\"><tr>";
    foreach ($heads as $x) echo '<th>' . h($x) . '</th>';
    echo '</tr>';
    foreach (qr_rows($where, $args) as $r) {
        $line = array($r['sn'], trim($r['project_code'] . ' ' . $r['project_name']), $r['status_text'] . ($r['overdue'] ? '（已逾期）' : ''), (string)$r['title'], $r['location'],
            count($r['files_defect']), (string)$r['ref_note'], count($r['files_ref']), (string)$r['deadline'], $r['assignee_name'], $r['issuer_name'], $r['issued_at'],
            (string)$r['fix_note'], count($r['files_after']), (string)$r['done_date'], $r['status'] === QR_DONE ? (string)$r['confirm_at'] : '', $r['confirm_note']);
        echo '<tr>';
        foreach ($line as $x) echo '<td style="mso-number-format:\'\\@\';">' . nl2br(h($x)) . '</td>';
        echo '</tr>';
    }
    echo '</table></body></html>';
    exit;
}

if ($act === 'print') {
    $s = qr_get(param_int('id'));
    $rows = qr_rows(array('s.id = ?'), array((int)$s['id']));
    $r = $rows[0];
    $img = function ($list) {
        if (!$list) return '<span class="none">無</span>';
        $o = '';
        foreach ($list as $f) $o .= '<img src="file.php?id=' . (int)$f['id'] . '" alt="' . h($f['name']) . '"/>';
        return $o;
    };
    $names = function ($list) {
        return implode('、', array_map(function ($f) { return h($f['name']); }, $list));
    };
    $lg = site_logo_url();
    header('Content-Type: text/html; charset=utf-8');
    ?><!DOCTYPE html>
<html><head><meta charset="utf-8"/><meta name="viewport" content="width=device-width,initial-scale=1"/><title><?php echo h($r['sn']); ?> 質量整改單</title>
<style>
@page{size:A4;margin:12mm;}
body{font-family:"Microsoft JhengHei","PingFang TC",sans-serif;font-size:13px;color:#000;margin:0;}
.page{width:186mm;margin:0 auto;padding:6mm 0;}
.hd{text-align:center;margin-bottom:8px;}
.hd img{max-height:50px;max-width:200px;display:block;margin:0 auto 4px;}
.hd .site{font-size:14px;}
.hd h1{font-size:20px;margin:4px 0;letter-spacing:4px;}
table{width:100%;border-collapse:collapse;}
th,td{border:1px solid #000;padding:5px 6px;vertical-align:top;text-align:left;}
th{width:24mm;background:#f2f2f2;font-weight:bold;white-space:nowrap;}
td img{max-width:58mm;max-height:45mm;margin:2px;border:1px solid #999;}
.none{color:#888;}
.sec{background:#dfe8f3;font-weight:bold;text-align:center;}
.sign td{height:16mm;}
.tool{text-align:center;margin:10px;}
@media print{.tool{display:none;}}
</style></head><body>
<div class="tool"><button onclick="window.print()">打印 / 存為 PDF</button></div>
<div class="page">
<div class="hd"><?php if ($lg): ?><img src="../<?php echo h($lg); ?>" alt=""/><?php endif; ?><div class="site"><?php echo h(site_name()); ?></div><h1>質量整改單</h1></div>
<table>
<tr><th>編號</th><td><?php echo h($r['sn']); ?></td><th>狀態</th><td><?php echo h($r['status_text']); ?><?php if ($r['overdue']): ?>（已逾期）<?php endif; ?></td></tr>
<tr><th>關聯工程</th><td colspan="3"><?php echo h(trim($r['project_code'] . ' ' . $r['project_name'])); ?></td></tr>
<tr><th>創建人</th><td><?php echo h($r['issuer_name']); ?></td><th>創建日期</th><td><?php echo h(substr($r['issued_at'], 0, 10)); ?></td></tr>
<tr><td colspan="4" class="sec">整改要求</td></tr>
<tr><th>質量缺陷描述</th><td colspan="3"><?php echo nl2br(h((string)$r['title'])); ?><?php if ($r['location'] !== ''): ?><br/>位置：<?php echo h($r['location']); ?><?php endif; ?></td></tr>
<tr><th>缺陷圖片</th><td colspan="3"><?php echo $img($r['files_defect']); ?></td></tr>
<tr><th>整改的參考資料</th><td colspan="3"><?php echo nl2br(h((string)$r['ref_note'])); ?><?php if ($r['files_ref']): ?><br/>附件：<?php echo $names($r['files_ref']); ?><?php endif; ?></td></tr>
<tr><th>整改期限</th><td><?php echo h((string)$r['deadline']); ?></td><th>指定整改人員</th><td><?php echo h($r['assignee_name']); ?></td></tr>
<tr><td colspan="4" class="sec">整改回覆</td></tr>
<tr><th>整改說明</th><td colspan="3"><?php echo nl2br(h((string)$r['fix_note'])); ?></td></tr>
<tr><th>整改後圖片</th><td colspan="3"><?php echo $img($r['files_after']); ?></td></tr>
<tr><th>完成日期</th><td colspan="3"><?php echo h((string)$r['done_date']); ?></td></tr>
<tr><td colspan="4" class="sec">創建人確認</td></tr>
<tr><th>確認人</th><td><?php echo $r['status'] === QR_DONE ? h($r['issuer_name']) : ''; ?></td><th>確認日期</th><td><?php echo $r['status'] === QR_DONE ? h(substr((string)$r['confirm_at'], 0, 10)) : ''; ?></td></tr>
<tr><th>確認意見</th><td colspan="3"><?php echo $r['status'] === QR_DONE ? nl2br(h($r['confirm_note'])) : ''; ?></td></tr>
<tr class="sign"><th>整改人員簽署</th><td></td><th>創建人簽署</th><td></td></tr>
</table>
</div></body></html><?php
    exit;
}
fail('未知操作');
