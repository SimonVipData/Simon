<?php
/** 安全管理 - 安全整改：項目安全管理員發出整改單 → 指定人員整改並提交 → 安全管理員確認完成或退回 */
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/files.php';
$act = param('act', 'list');
api_guard(false, !in_array($act, array('opts', 'list', 'get', 'export', 'print'), true));
$me = current_user();
$uid = (int)$me['id'];
menu_guard('safety');

define('SR_OPEN', 0);
define('SR_SUBMITTED', 1);
define('SR_DONE', 2);

function sr_status_text($r) {
    $s = (int)$r['status'];
    if ($s === SR_DONE) return '已完成';
    if ($s === SR_SUBMITTED) return '待確認';
    return (int)$r['return_n'] > 0 ? '已退回待整改' : '待整改';
}

function sr_name_sql($a) {
    return "COALESCE(NULLIF($a.real_name, ''), $a.username)";
}

/** 年月流水編號：SR-202612-001，三位數每年重新計數 */
function sr_next_no() {
    $y = date('Y');
    $max = 0;
    foreach (db_rows('SELECT sn FROM pm_safety WHERE sn LIKE ? FOR UPDATE', array('SR-' . $y . '%')) as $r) {
        if (preg_match('/-(\d+)$/', $r['sn'], $m)) $max = max($max, (int)$m[1]);
    }
    return 'SR-' . date('Ym') . '-' . str_pad($max + 1, 3, '0', STR_PAD_LEFT);
}

function sr_log($id, $action, $note = '') {
    db_insert('pm_safety_logs', array('safety_id' => (int)$id, 'user_id' => (int)current_user()['id'], 'action' => $action, 'note' => mb_substr($note, 0, 1000), 'created_at' => now()));
}

/** 讀取整改單並校驗可見範圍 */
function sr_get($id, $lock = false) {
    $r = db_row('SELECT s.* FROM pm_safety s WHERE s.id = ? AND ' . safety_scope_sql('s') . ($lock ? ' FOR UPDATE' : ''), array((int)$id));
    if (!$r) throw new PmError('整改單不存在');
    return $r;
}

function sr_filter($uid) {
    $where = array(safety_scope_sql('s'));
    $args = array();
    if (($pid = param_int('project_id')) > 0) { $where[] = 's.project_id = ?'; $args[] = $pid; }
    $st = param('status');
    $today = date('Y-m-d');
    if ($st !== '' && ctype_digit($st)) { $where[] = 's.status = ?'; $args[] = (int)$st; }
    elseif ($st === 'open') $where[] = 's.status < ' . SR_DONE;
    elseif ($st === 'overdue') { $where[] = 's.status < ' . SR_DONE . ' AND s.deadline < ?'; $args[] = $today; }
    elseif ($st === 'returned') $where[] = 's.status = ' . SR_OPEN . ' AND s.return_n > 0';
    $scope = param('scope');
    if ($scope === 'fix') { $where[] = 's.assignee_id = ?'; $args[] = $uid; }
    elseif ($scope === 'todo_fix') { $where[] = 's.assignee_id = ? AND s.status = ' . SR_OPEN; $args[] = $uid; }
    elseif ($scope === 'todo_confirm') {
        $p = safety_officer_pids($uid);
        $where[] = $p ? 's.status = ' . SR_SUBMITTED . ' AND s.project_id IN (' . implode(',', $p) . ')' : '0';
    } elseif ($scope === 'issued') { $where[] = 's.issuer_id = ?'; $args[] = $uid; }
    $kw = trim(param('keyword'));
    if ($kw !== '') {
        $where[] = '(s.sn LIKE ? OR s.title LIKE ? OR s.location LIKE ? OR s.law LIKE ? OR au.username LIKE ? OR au.real_name LIKE ?)';
        $args = array_merge($args, array_fill(0, 6, like_kw($kw)));
    }
    foreach (array('from' => '>=', 'to' => '<=') as $k => $op) {
        $d = date_or_null(param('issued_' . $k));
        if ($d) { $where[] = "s.issued_at $op ?"; $args[] = $d . ($k === 'from' ? ' 00:00:00' : ' 23:59:59'); }
    }
    return array($where, $args);
}

function sr_from() {
    return 'FROM pm_safety s JOIN pm_projects p ON p.id = s.project_id LEFT JOIN pm_users au ON au.id = s.assignee_id
            LEFT JOIN pm_users iu ON iu.id = s.issuer_id LEFT JOIN pm_users cu ON cu.id = s.confirm_user_id
            LEFT JOIN pm_safety_officers io ON io.project_id = s.project_id AND io.user_id = s.issuer_id
            LEFT JOIN pm_safety_officers co ON co.project_id = s.project_id AND co.user_id = s.confirm_user_id';
}

function sr_rows($where, $args, $limit = null, $offset = 0) {
    $sql = 'SELECT s.*, p.code AS project_code, p.name AS project_name, ' . sr_name_sql('au') . ' AS assignee_name, ' . sr_name_sql('iu') . ' AS issuer_name,
                   ' . sr_name_sql('cu') . ' AS confirm_name, io.role AS issuer_role, co.role AS confirm_role ' . sr_from() . '
            WHERE ' . implode(' AND ', $where) . ' ORDER BY s.id DESC';
    if ($limit !== null) $sql .= ' LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset;
    $rows = db_rows($sql, $args);
    $fmap = files_map('safety', array_map('intval', array_column($rows, 'id')));
    $roles = safety_roles();
    $me = current_user();
    $uid = (int)$me['id'];
    $today = date('Y-m-d');
    foreach ($rows as &$r) {
        $id = (int)$r['id'];
        $st = (int)$r['status'];
        $r['status'] = $st;
        $r['return_n'] = (int)$r['return_n'];
        $r['status_text'] = sr_status_text($r);
        $r['issuer_role_text'] = isset($roles[(int)$r['issuer_role']]) ? $roles[(int)$r['issuer_role']] : '';
        $r['confirm_role_text'] = isset($roles[(int)$r['confirm_role']]) ? $roles[(int)$r['confirm_role']] : '';
        if (!(int)$r['confirm_user_id']) $r['confirm_name'] = '';
        $r['overdue'] = $st < SR_DONE && $r['deadline'] && $r['deadline'] < $today ? 1 : 0;
        $r['late'] = $st === SR_DONE && $r['deadline'] && $r['done_date'] && $r['done_date'] > $r['deadline'] ? 1 : 0;
        $r['files_before'] = isset($fmap[$id]['before']) ? $fmap[$id]['before'] : array();
        $r['files_after'] = isset($fmap[$id]['after']) ? $fmap[$id]['after'] : array();
        $officer = is_safety_officer($r['project_id'], $uid);
        $r['can_edit'] = $officer && $st === SR_OPEN;
        $r['can_submit'] = (int)$r['assignee_id'] === $uid && $st === SR_OPEN;
        $r['can_confirm'] = $officer && $st === SR_SUBMITTED;
        $r['can_delete'] = is_admin() || ($officer && $st === SR_OPEN);
    }
    unset($r);
    return $rows;
}

/** 要刪除的附件只限該整改單指定欄位（整改前 / 整改後）的圖片 */
function sr_del_ids($id, $field) {
    $del = files_del_param();
    if (!$del) return array();
    return array_map('intval', array_column(db_rows("SELECT id FROM pm_files WHERE module = 'safety' AND ref_id = ? AND field = ? AND id IN (" . implode(',', $del) . ')', array((int)$id, $field)), 'id'));
}

function sr_images($field, $min, $label) {
    $list = files_collect('f_' . $field);
    foreach ($list as $f) if (!file_is_image($f['name'])) fail($label . '只能是 JPG、PNG 或 GIF 圖片');
    return $list;
}

function sr_xls($name, $heads, $lines) {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header("Content-Disposition: attachment; filename=\"safety.xls\"; filename*=UTF-8''" . rawurlencode($name . '_' . date('YmdHi') . '.xls'));
    echo "\xEF\xBB\xBF<html><head><meta http-equiv=\"Content-Type\" content=\"text/html; charset=utf-8\"/></head><body><table border=\"1\"><tr>";
    foreach ($heads as $x) echo '<th>' . h($x) . '</th>';
    echo '</tr>';
    foreach ($lines as $line) {
        echo '<tr>';
        foreach ($line as $x) echo '<td style="mso-number-format:\'\\@\';">' . nl2br(h($x)) . '</td>';
        echo '</tr>';
    }
    echo '</table></body></html>';
    exit;
}

if ($act === 'opts') {
    $mine = array();
    $roles = safety_roles();
    foreach (db_rows('SELECT o.project_id, o.role FROM pm_safety_officers o WHERE o.user_id = ?', array($uid)) as $r) $mine[(int)$r['project_id']] = $roles[(int)$r['role']];
    $pids = safety_officer_pids($uid);
    $vis = is_admin() ? '1=1' : '(' . project_scope_sql('p.id') . ($pids ? ' OR p.id IN (' . implode(',', $pids) . ')' : '') . ')';
    $members = array();
    foreach (db_rows('SELECT user_id, project_id FROM pm_user_projects') as $r) $members[(int)$r['project_id']][] = (int)$r['user_id'];
    $officers = array();
    foreach (db_rows('SELECT o.project_id, o.role, ' . sr_name_sql('u') . ' AS n FROM pm_safety_officers o JOIN pm_users u ON u.id = o.user_id ORDER BY o.role, u.id') as $r) {
        $officers[(int)$r['project_id']][] = $roles[(int)$r['role']] . '：' . $r['n'];
    }
    json_out(array('ok' => true, 'my_roles' => (object)$mine, 'is_officer' => (bool)$mine, 'is_admin' => is_admin(),
        'projects' => db_rows("SELECT p.id, p.code, p.name FROM pm_projects p WHERE $vis ORDER BY p.id"),
        'users' => user_options(), 'members' => (object)$members, 'officers' => (object)$officers));
}

if ($act === 'list') {
    list($limit, $offset) = page_args();
    list($where, $args) = sr_filter($uid);
    $total = (int)db_val('SELECT COUNT(*) FROM pm_safety s LEFT JOIN pm_users au ON au.id = s.assignee_id WHERE ' . implode(' AND ', $where), $args);
    json_out(array('total' => $total, 'rows' => sr_rows($where, $args, $limit, $offset)));
}

if ($act === 'get') {
    $s = sr_get(param_int('id'));
    $rows = sr_rows(array('s.id = ?'), array((int)$s['id']));
    $acts = array('issue' => '發出整改單', 'edit' => '修改整改單', 'submit' => '提交整改', 'confirm' => '確認完成', 'return' => '退回重新整改');
    $logs = db_rows('SELECT l.action, l.note, l.created_at, ' . sr_name_sql('u') . ' AS user_name FROM pm_safety_logs l LEFT JOIN pm_users u ON u.id = l.user_id WHERE l.safety_id = ? ORDER BY l.id', array($s['id']));
    foreach ($logs as &$l) $l['action_text'] = isset($acts[$l['action']]) ? $acts[$l['action']] : $l['action'];
    unset($l);
    if ((int)$s['assignee_id'] === $uid && (int)$s['notify']) db_q('UPDATE pm_safety SET notify = 0 WHERE id = ?', array($s['id']));
    json_out(array('ok' => true, 'row' => $rows[0], 'logs' => $logs));
}

if ($act === 'save') {
    $id = param_int('id');
    $title = trim(param('title'));
    if ($title === '') fail('請填寫整改事項');
    $deadline = trim(param('deadline'));
    if (!date_or_null($deadline)) fail('請填寫回覆期限');
    $asg = param_int('assignee_id');
    if (!$asg || !db_val('SELECT 1 FROM pm_users WHERE id = ? AND status = 1', array($asg))) fail('請選擇指定整改人員');
    $data = array('title' => mb_substr($title, 0, 500), 'location' => mb_substr(trim(param('location')), 0, 200), 'law' => mb_substr(param('law'), 0, 5000),
        'deadline' => $deadline, 'assignee_id' => $asg, 'updated_at' => now());
    $imgs = sr_images('before', 0, '整改前圖片');
    if ($id) {
        $s = sr_get($id);
        if (!is_safety_officer($s['project_id'], $uid)) fail('只有該項目的安全管理員可以修改整改單');
        if ((int)$s['status'] !== SR_OPEN) fail('整改人員已提交，不能修改');
        db_tx(function () use ($id, $data, $imgs, $uid, $s) {
            db_update('pm_safety', $data, $id);
            $del = sr_del_ids($id, 'before');
            if ($del) files_delete('safety', $id, $del);
            files_store($imgs, 'safety', $id, 'before', $uid);
            sr_log($id, 'edit', (int)$s['assignee_id'] !== (int)$data['assignee_id'] ? '更改指定整改人員' : '');
        });
        ok('保存成功', array('id' => $id));
    }
    $pid = param_int('project_id');
    if (!is_safety_officer($pid, $uid)) fail('您不是該項目的安全主任或安全督導員，不能發出整改單');
    $sn = '';
    db_tx(function () use (&$id, &$sn, $pid, $data, $imgs, $uid) {
        $sn = sr_next_no();
        $id = db_insert('pm_safety', $data + array('sn' => $sn, 'project_id' => $pid, 'status' => SR_OPEN, 'issuer_id' => $uid, 'issued_at' => now()));
        files_store($imgs, 'safety', $id, 'before', $uid);
        sr_log($id, 'issue');
    });
    ok('整改單 ' . $sn . ' 已發出', array('id' => (int)$id, 'sn' => $sn));
}

if ($act === 'submit') {
    $id = param_int('id');
    $s = sr_get($id);
    if ((int)$s['assignee_id'] !== $uid) fail('只有指定整改人員可以提交整改');
    if ((int)$s['status'] !== SR_OPEN) fail('該整改單已提交，請刷新');
    $done = trim(param('done_date'));
    if (!date_or_null($done)) fail('請填寫完成日期');
    if ($done > date('Y-m-d')) fail('完成日期不能晚於今天');
    $imgs = sr_images('after', 1, '整改後圖片');
    $del = sr_del_ids($id, 'after');
    $left = 0;
    foreach (db_rows("SELECT id FROM pm_files WHERE module = 'safety' AND ref_id = ? AND field = 'after'", array($id)) as $f) if (!in_array((int)$f['id'], $del, true)) $left++;
    if ($left + count($imgs) < 1) fail('請上傳整改後圖片');
    $note = mb_substr(param('fix_note'), 0, 5000);
    db_tx(function () use ($id, $done, $imgs, $del, $note, $uid) {
        $n = db_q('UPDATE pm_safety SET status = ?, done_date = ?, fix_note = ?, submit_at = ?, updated_at = ? WHERE id = ? AND status = ?',
            array(SR_SUBMITTED, $done, $note, now(), now(), $id, SR_OPEN))->rowCount();
        if (!$n) throw new PmError('該整改單已提交，請刷新');
        if ($del) files_delete('safety', $id, $del);
        files_store($imgs, 'safety', $id, 'after', $uid);
        sr_log($id, 'submit', $note);
    });
    ok('已提交，請等待安全管理員確認');
}

if ($act === 'confirm') {
    $id = param_int('id');
    $agree = param('agree') === '1';
    $note = mb_substr(trim(param('note')), 0, 500);
    if (!$agree && $note === '') fail('退回時請填寫原因');
    db_tx(function () use ($id, $agree, $note, $uid) {
        $s = sr_get($id, true);
        if (!is_safety_officer($s['project_id'], $uid)) throw new PmError('只有該項目的安全管理員可以確認');
        if ((int)$s['status'] !== SR_SUBMITTED) throw new PmError('該整改單不是「待確認」狀態，請刷新');
        if ($agree) {
            db_q('UPDATE pm_safety SET status = ?, confirm_user_id = ?, confirm_at = ?, confirm_note = ?, notify = 1, updated_at = ? WHERE id = ?',
                array(SR_DONE, $uid, now(), $note, now(), $id));
        } else {
            db_q('UPDATE pm_safety SET status = ?, confirm_user_id = ?, confirm_at = ?, confirm_note = ?, return_n = return_n + 1, updated_at = ? WHERE id = ?',
                array(SR_OPEN, $uid, now(), $note, now(), $id));
        }
        sr_log($id, $agree ? 'confirm' : 'return', $note);
    });
    ok($agree ? '已確認完成，整改單已閉合' : '已退回，整改人員需重新整改');
}

if ($act === 'delete') {
    $ids = array_values(array_filter(array_map('intval', explode(',', param('ids')))));
    if (!$ids) fail('請選擇整改單');
    foreach ($ids as $id) {
        $s = sr_get($id);
        if (!is_admin() && !(is_safety_officer($s['project_id'], $uid) && (int)$s['status'] === SR_OPEN)) fail('整改單 ' . $s['sn'] . ' 不能刪除：只有管理員，或該項目安全管理員在整改人員提交前可以刪除');
    }
    db_tx(function () use ($ids) {
        foreach ($ids as $id) {
            files_delete('safety', $id);
            db_q('DELETE FROM pm_safety_logs WHERE safety_id = ?', array($id));
            db_q('DELETE FROM pm_safety WHERE id = ?', array($id));
        }
    });
    ok('刪除成功');
}

if ($act === 'seen') {
    db_q('UPDATE pm_safety SET notify = 0 WHERE assignee_id = ? AND notify = 1', array($uid));
    ok('');
}

if ($act === 'export') {
    list($where, $args) = sr_filter($uid);
    $lines = array();
    foreach (sr_rows($where, $args) as $r) {
        $lines[] = array($r['sn'], trim($r['project_code'] . ' ' . $r['project_name']), $r['status_text'] . ($r['overdue'] ? '（已逾期）' : ''), $r['title'], $r['location'],
            (string)$r['law'], (string)$r['deadline'], $r['assignee_name'], trim($r['issuer_role_text'] . ' ' . $r['issuer_name']), $r['issued_at'],
            count($r['files_before']), (string)$r['fix_note'], count($r['files_after']), (string)$r['done_date'],
            $r['status'] === SR_DONE ? trim($r['confirm_role_text'] . ' ' . $r['confirm_name']) : '', $r['status'] === SR_DONE ? (string)$r['confirm_at'] : '', $r['confirm_note']);
    }
    sr_xls('安全整改單', array('編號', '項目', '狀態', '整改事項', '位置', '違反法律條例', '回覆期限', '指定整改人員', '發出人', '發出時間',
        '整改前圖片(張)', '整改說明', '整改後圖片(張)', '完成日期', '安全管理員確認', '確認時間', '確認 / 退回意見'), $lines);
}

if ($act === 'print') {
    $s = sr_get(param_int('id'));
    $rows = sr_rows(array('s.id = ?'), array((int)$s['id']));
    $r = $rows[0];
    $img = function ($list) {
        if (!$list) return '<span class="none">無</span>';
        $o = '';
        foreach ($list as $f) $o .= '<img src="file.php?id=' . (int)$f['id'] . '" alt="' . h($f['name']) . '"/>';
        return $o;
    };
    $lg = site_logo_url();
    header('Content-Type: text/html; charset=utf-8');
    ?><!DOCTYPE html>
<html><head><meta charset="utf-8"/><meta name="viewport" content="width=device-width,initial-scale=1"/><title><?php echo h($r['sn']); ?> 安全整改通知單</title>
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
<div class="hd"><?php if ($lg): ?><img src="../<?php echo h($lg); ?>" alt=""/><?php endif; ?><div class="site"><?php echo h(site_name()); ?></div><h1>安全整改通知單</h1></div>
<table>
<tr><th>編號</th><td><?php echo h($r['sn']); ?></td><th>狀態</th><td><?php echo h($r['status_text']); ?><?php if ($r['overdue']): ?>（已逾期）<?php endif; ?></td></tr>
<tr><th>項目</th><td colspan="3"><?php echo h(trim($r['project_code'] . ' ' . $r['project_name'])); ?></td></tr>
<tr><th>發出人</th><td><?php echo h(trim($r['issuer_role_text'] . ' ' . $r['issuer_name'])); ?></td><th>發出日期</th><td><?php echo h(substr($r['issued_at'], 0, 10)); ?></td></tr>
<tr><td colspan="4" class="sec">整改要求</td></tr>
<tr><th>整改事項</th><td colspan="3"><?php echo nl2br(h($r['title'])); ?><?php if ($r['location'] !== ''): ?><br/>位置：<?php echo h($r['location']); ?><?php endif; ?></td></tr>
<tr><th>違反法律條例</th><td colspan="3"><?php echo nl2br(h((string)$r['law'])); ?></td></tr>
<tr><th>整改前圖片</th><td colspan="3"><?php echo $img($r['files_before']); ?></td></tr>
<tr><th>回覆期限</th><td><?php echo h((string)$r['deadline']); ?></td><th>指定整改人員</th><td><?php echo h($r['assignee_name']); ?></td></tr>
<tr><td colspan="4" class="sec">整改回覆</td></tr>
<tr><th>整改說明</th><td colspan="3"><?php echo nl2br(h((string)$r['fix_note'])); ?></td></tr>
<tr><th>整改後圖片</th><td colspan="3"><?php echo $img($r['files_after']); ?></td></tr>
<tr><th>完成日期</th><td colspan="3"><?php echo h((string)$r['done_date']); ?></td></tr>
<tr><td colspan="4" class="sec">安全管理員確認</td></tr>
<tr><th>確認人</th><td><?php echo $r['status'] === SR_DONE ? h(trim($r['confirm_role_text'] . ' ' . $r['confirm_name'])) : ''; ?></td><th>確認日期</th><td><?php echo $r['status'] === SR_DONE ? h(substr((string)$r['confirm_at'], 0, 10)) : ''; ?></td></tr>
<tr><th>確認意見</th><td colspan="3"><?php echo $r['status'] === SR_DONE ? nl2br(h($r['confirm_note'])) : ''; ?></td></tr>
<tr class="sign"><th>整改人員簽署</th><td></td><th>安全管理員簽署</th><td></td></tr>
</table>
</div></body></html><?php
    exit;
}
fail('未知操作');
