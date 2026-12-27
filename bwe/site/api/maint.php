<?php
/** 工程實務 - 維保合約：起止日期、合約附件，到期前按控制面板設置的天數紅色提醒 */
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/files.php';
$act = param('act', 'list');
api_guard(false, !in_array($act, array('opts', 'list', 'export'), true));
$me = current_user();
$uid = (int)$me['id'];
menu_guard('maint');

function mt_get($id) {
    $r = db_row('SELECT m.* FROM pm_maint m WHERE m.id = ? AND ' . maint_scope_sql('m'), array((int)$id));
    if (!$r) throw new PmError('維保合約不存在');
    return $r;
}

function mt_filter() {
    $where = array(maint_scope_sql('m'));
    $args = array();
    if (($pid = param_int('project_id')) > 0) { $where[] = 'm.project_id = ?'; $args[] = $pid; }
    elseif (param('project_id') === '0') $where[] = 'm.project_id = 0';
    $today = date('Y-m-d');
    $st = param('status');
    if ($st === 'remind') { $where[] = 'm.end_date >= ? AND m.end_date <= ?'; $args[] = $today; $args[] = date('Y-m-d', strtotime('+' . maint_days() . ' days')); }
    elseif ($st === 'expired') { $where[] = 'm.end_date < ?'; $args[] = $today; }
    elseif ($st === 'active') { $where[] = 'm.start_date <= ? AND m.end_date >= ?'; $args[] = $today; $args[] = $today; }
    elseif ($st === 'future') { $where[] = 'm.start_date > ?'; $args[] = $today; }
    $kw = trim(param('keyword'));
    if ($kw !== '') {
        $where[] = '(m.title LIKE ? OR m.contract_no LIKE ? OR m.party LIKE ? OR m.remark LIKE ?)';
        $args = array_merge($args, array_fill(0, 4, like_kw($kw)));
    }
    return array($where, $args);
}

function mt_rows($where, $args, $limit = null, $offset = 0) {
    $sql = "SELECT m.*, p.code AS project_code, p.name AS project_name, COALESCE(NULLIF(u.real_name, ''), u.username) AS creator_name
            FROM pm_maint m LEFT JOIN pm_projects p ON p.id = m.project_id LEFT JOIN pm_users u ON u.id = m.user_id
            WHERE " . implode(' AND ', $where) . ' ORDER BY m.end_date, m.id DESC';
    if ($limit !== null) $sql .= ' LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset;
    $rows = db_rows($sql, $args);
    $fmap = files_map('maint', array_map('intval', array_column($rows, 'id')));
    $uid = (int)current_user()['id'];
    $days = maint_days();
    $today = strtotime(date('Y-m-d'));
    foreach ($rows as &$r) {
        $id = (int)$r['id'];
        $r['id'] = $id;
        $r['project_id'] = (int)$r['project_id'];
        $left = (int)floor((strtotime($r['end_date']) - $today) / 86400);
        $r['days_left'] = $left;
        $r['expired'] = $left < 0 ? 1 : 0;
        $r['remind'] = $left >= 0 && $left <= $days ? 1 : 0;
        if ($left < 0) $r['state_text'] = '已過期 ' . (-$left) . ' 天';
        elseif ($left === 0) $r['state_text'] = '今天到期';
        elseif ($r['remind']) $r['state_text'] = '還有 ' . $left . ' 天到期';
        elseif (strtotime($r['start_date']) > $today) $r['state_text'] = '未開始';
        else $r['state_text'] = '有效（剩 ' . $left . ' 天）';
        $r['files_att'] = isset($fmap[$id]['att']) ? $fmap[$id]['att'] : array();
        $r['can_edit'] = is_admin() || (int)$r['user_id'] === $uid;
    }
    unset($r);
    return $rows;
}

if ($act === 'opts') {
    json_out(array('ok' => true, 'days' => maint_days(), 'is_admin' => is_admin(),
        'projects' => db_rows('SELECT p.id, p.code, p.name FROM pm_projects p WHERE ' . project_scope_sql('p.id') . ' ORDER BY p.id')));
}

if ($act === 'list') {
    list($limit, $offset) = page_args();
    list($where, $args) = mt_filter();
    $total = (int)db_val('SELECT COUNT(*) FROM pm_maint m WHERE ' . implode(' AND ', $where), $args);
    json_out(array('total' => $total, 'rows' => mt_rows($where, $args, $limit, $offset), 'days' => maint_days()));
}

if ($act === 'save') {
    $id = param_int('id');
    $title = trim(param('title'));
    if ($title === '') fail('請填寫合約名稱');
    $start = trim(param('start_date'));
    $end = trim(param('end_date'));
    if (!date_or_null($start)) fail('請填寫起始日期');
    if (!date_or_null($end)) fail('請填寫結束日期');
    if ($end < $start) fail('結束日期不能早於起始日期');
    $pid = param_int('project_id');
    if ($pid && (!db_val('SELECT 1 FROM pm_projects WHERE id = ?', array($pid)) || !can_see_project($pid))) fail('只能關聯自己所屬的工程');
    $data = array('project_id' => $pid, 'title' => mb_substr($title, 0, 200), 'contract_no' => mb_substr(trim(param('contract_no')), 0, 100),
        'party' => mb_substr(trim(param('party')), 0, 255), 'start_date' => $start, 'end_date' => $end, 'remark' => mb_substr(param('remark'), 0, 5000), 'updated_at' => now());
    $files = files_collect('f_att');
    if ($id) {
        $r = mt_get($id);
        if (!is_admin() && (int)$r['user_id'] !== $uid) fail('只有創建人或管理員可以修改');
        db_tx(function () use ($id, $data, $files, $uid) {
            db_update('pm_maint', $data, $id);
            $del = files_del_param();
            if ($del) files_delete('maint', $id, array_map('intval', array_column(db_rows("SELECT id FROM pm_files WHERE module = 'maint' AND ref_id = ? AND id IN (" . implode(',', $del) . ')', array($id)), 'id')));
            files_store($files, 'maint', $id, 'att', $uid);
        });
        ok('保存成功', array('id' => $id));
    }
    db_tx(function () use (&$id, $data, $files, $uid) {
        $id = db_insert('pm_maint', $data + array('user_id' => $uid, 'created_at' => now()));
        files_store($files, 'maint', $id, 'att', $uid);
    });
    ok('維保合約已新建', array('id' => (int)$id));
}

if ($act === 'delete') {
    $ids = array_values(array_filter(array_map('intval', explode(',', param('ids')))));
    if (!$ids) fail('請選擇維保合約');
    foreach ($ids as $id) {
        $r = mt_get($id);
        if (!is_admin() && (int)$r['user_id'] !== $uid) fail('「' . $r['title'] . '」不能刪除：只有創建人或管理員可以刪除');
    }
    db_tx(function () use ($ids) {
        foreach ($ids as $id) {
            files_delete('maint', $id);
            db_q('DELETE FROM pm_maint WHERE id = ?', array($id));
        }
    });
    ok('刪除成功');
}

if ($act === 'export') {
    list($where, $args) = mt_filter();
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header("Content-Disposition: attachment; filename=\"maint.xls\"; filename*=UTF-8''" . rawurlencode('維保合約_' . date('YmdHi') . '.xls'));
    $heads = array('合約編號', '合約名稱', '關聯工程', '對方單位', '起始日期', '結束日期', '狀態', '合約附件', '備註', '創建人', '創建時間');
    echo "\xEF\xBB\xBF<html><head><meta http-equiv=\"Content-Type\" content=\"text/html; charset=utf-8\"/></head><body><table border=\"1\"><tr>";
    foreach ($heads as $x) echo '<th>' . h($x) . '</th>';
    echo '</tr>';
    foreach (mt_rows($where, $args) as $r) {
        $line = array($r['contract_no'], $r['title'], trim($r['project_code'] . ' ' . $r['project_name']), $r['party'], $r['start_date'], $r['end_date'], $r['state_text'],
            implode('、', array_column($r['files_att'], 'name')), (string)$r['remark'], $r['creator_name'], $r['created_at']);
        echo '<tr' . ($r['expired'] || $r['remind'] ? ' style="color:#d93025;"' : '') . '>';
        foreach ($line as $x) echo '<td style="mso-number-format:\'\\@\';">' . nl2br(h($x)) . '</td>';
        echo '</tr>';
    }
    echo '</table></body></html>';
    exit;
}
fail('未知操作');
