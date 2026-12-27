<?php
/** 項目帳本：項目總覽與預算、收入帳、支出帳、供應商 / 分包商臺帳；普通用戶只能查閱所屬項目 */
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/files.php';
$act = param('act', 'list');
api_guard(false, !in_array($act, array('list', 'opts', 'projects', 'parties', 'export'), true));
$me = current_user();
$uid = (int)$me['id'];
menu_guard('ledger');

function lg_kinds() { return array('supplier' => '供應商', 'sub' => '分包商', 'owner' => '業主', 'other' => '其他'); }
function lg_methods() { return array('account' => '帳戶轉帳', 'cash' => '現金', 'cheque' => '支票'); }

function lg_amount($name, $allowZero = true) {
    $v = str_replace(',', '', trim(param($name)));
    if ($v === '') $v = '0';
    if (!preg_match('/^-?\d{1,13}(\.\d{1,2})?$/', $v)) fail('金額格式不正確（最多兩位小數）');
    if (!$allowZero && (float)$v <= 0) fail('金額須大於 0');
    if ((float)$v < 0) fail('金額不能為負數');
    return $v;
}

function lg_project($pid) {
    if (!$pid || !db_val('SELECT 1 FROM pm_projects WHERE id = ?', array($pid))) throw new PmError('請選擇項目');
    if (!can_see_project($pid)) throw new PmError('您不屬於該項目');
}

function lg_row($id) {
    $row = db_row('SELECT * FROM pm_ledger WHERE id = ?', array($id));
    if (!$row || !can_see_project($row['project_id'])) throw new PmError('記錄不存在');
    return $row;
}

/** 收支記錄的篩選條件 */
function lg_where() {
    $where = array(project_scope_sql('l.project_id'));
    $args = array();
    if ($p = param_int('project_id')) { $where[] = 'l.project_id = ?'; $args[] = $p; }
    $k = param('kind');
    if ($k === 'in' || $k === 'out') { $where[] = 'l.kind = ?'; $args[] = $k; }
    if ($p = param_int('party_id')) { $where[] = 'l.party_id = ?'; $args[] = $p; }
    $m = param('method');
    if (isset(lg_methods()[$m])) { $where[] = 'l.method = ?'; $args[] = $m; }
    if (($kw = param('keyword')) !== '') {
        $where[] = '(l.summary LIKE ? OR l.category LIKE ? OR l.handler LIKE ? OR l.ref_no LIKE ? OR pt.name LIKE ?)';
        for ($i = 0; $i < 5; $i++) $args[] = like_kw($kw);
    }
    if ($d = date_or_null(param('date_from'))) { $where[] = 'l.tx_date >= ?'; $args[] = $d; }
    if ($d = date_or_null(param('date_to'))) { $where[] = 'l.tx_date <= ?'; $args[] = $d; }
    return array(implode(' AND ', $where), $args);
}

function lg_rows($w, $args, $limit, $offset) {
    return db_rows("SELECT l.*, p.code AS project_code, p.name AS project_name, pt.name AS party_name, pt.kind AS party_kind,
                           COALESCE(NULLIF(u.real_name, ''), u.username) AS creator_name
                    FROM pm_ledger l LEFT JOIN pm_projects p ON p.id = l.project_id LEFT JOIN pm_ledger_party pt ON pt.id = l.party_id
                    LEFT JOIN pm_users u ON u.id = l.user_id
                    WHERE $w ORDER BY l.tx_date DESC, l.id DESC LIMIT $limit OFFSET $offset", $args);
}

if ($act === 'opts') {
    $projects = db_rows('SELECT p.id, p.code, p.name FROM pm_projects p WHERE ' . project_scope_sql('p.id') . ' ORDER BY p.id');
    $parties = db_rows('SELECT id, kind, name FROM pm_ledger_party ORDER BY kind, name');
    $cats = array_column(db_rows("SELECT DISTINCT category FROM pm_ledger WHERE category <> '' ORDER BY category LIMIT 200"), 'category');
    $handlers = array_column(db_rows("SELECT DISTINCT handler FROM pm_ledger WHERE handler <> '' ORDER BY handler LIMIT 200"), 'handler');
    json_out(array('ok' => true, 'projects' => $projects, 'parties' => $parties, 'cats' => $cats, 'handlers' => $handlers,
        'kinds' => lg_kinds(), 'methods' => lg_methods(), 'admin' => is_admin(), 'me' => user_label($me)));
}

if ($act === 'projects') {
    // 項目總覽：總預算、收入、支出、結餘、預算使用率
    $rows = db_rows("SELECT p.id, p.code, p.name, COALESCE(b.budget, 0) AS budget, COALESCE(b.remark, '') AS budget_remark,
                            COALESCE(SUM(CASE WHEN l.kind = 'in' THEN l.amount END), 0) AS income,
                            COALESCE(SUM(CASE WHEN l.kind = 'out' THEN l.amount END), 0) AS expense, COUNT(l.id) AS cnt
                     FROM pm_projects p LEFT JOIN pm_ledger_budget b ON b.project_id = p.id LEFT JOIN pm_ledger l ON l.project_id = p.id
                     WHERE " . project_scope_sql('p.id') . ' GROUP BY p.id, p.code, p.name, b.budget, b.remark ORDER BY p.id');
    $tot = array('code' => '合計', 'budget' => 0, 'income' => 0, 'expense' => 0, 'balance' => 0, 'cnt' => 0);
    foreach ($rows as &$r) {
        $r['balance'] = round($r['income'] - $r['expense'], 2);
        $r['remain'] = round($r['budget'] - $r['expense'], 2);
        $r['used'] = $r['budget'] > 0 ? round($r['expense'] / $r['budget'] * 100, 1) : null;
        foreach (array('budget', 'income', 'expense', 'balance', 'cnt') as $k) $tot[$k] += $r[$k];
    }
    unset($r);
    $tot['remain'] = round($tot['budget'] - $tot['expense'], 2);
    $tot['used'] = $tot['budget'] > 0 ? round($tot['expense'] / $tot['budget'] * 100, 1) : null;
    json_out(array('total' => count($rows), 'rows' => $rows, 'footer' => array($tot)));
}

if ($act === 'budget_save') {
    if (!is_admin()) fail('只有管理員可以設置項目預算', 403);
    $pid = param_int('project_id');
    try { lg_project($pid); } catch (PmError $e) { fail($e->getMessage()); }
    $budget = lg_amount('budget');
    db_q('REPLACE INTO pm_ledger_budget (project_id, budget, remark, user_id, updated_at) VALUES (?, ?, ?, ?, ?)',
        array($pid, $budget, mb_substr(param('remark'), 0, 255), $uid, now()));
    ok('保存成功');
}

if ($act === 'list') {
    list($limit, $offset) = page_args();
    list($w, $args) = lg_where();
    $rows = lg_rows($w, $args, $limit, $offset);
    $fmap = files_map('ledger', array_column($rows, 'id'));
    foreach ($rows as &$r) {
        $r['files'] = isset($fmap[(int)$r['id']]['att']) ? $fmap[(int)$r['id']]['att'] : array();
        $r['can_edit'] = (int)$r['user_id'] === $uid || is_admin();
    }
    unset($r);
    $from = "FROM pm_ledger l LEFT JOIN pm_ledger_party pt ON pt.id = l.party_id WHERE $w";
    $sum = db_row("SELECT COUNT(*) AS c, COALESCE(SUM(CASE WHEN l.kind = 'in' THEN l.amount END), 0) AS i, COALESCE(SUM(CASE WHEN l.kind = 'out' THEN l.amount END), 0) AS o $from", $args);
    $k = param('kind');
    $footer = array('tx_date' => '合計', 'amount' => $k === 'in' ? $sum['i'] : ($k === 'out' ? $sum['o'] : round($sum['i'] - $sum['o'], 2)), 'summary' => '收入 ' . $sum['i'] . '，支出 ' . $sum['o']);
    json_out(array('total' => (int)$sum['c'], 'rows' => $rows, 'footer' => array($footer)));
}

if ($act === 'export') {
    list($w, $args) = lg_where();
    $rows = lg_rows($w, $args, 10000, 0);
    $kinds = lg_kinds(); $methods = lg_methods();
    $k = param('kind');
    $name = $k === 'in' ? '收入帳' : ($k === 'out' ? '支出帳' : '項目帳本');
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header("Content-Disposition: attachment; filename=\"ledger.xls\"; filename*=UTF-8''" . rawurlencode($name . '_' . date('YmdHi') . '.xls'));
    echo "\xEF\xBB\xBF<html><head><meta http-equiv=\"Content-Type\" content=\"text/html; charset=utf-8\"/></head><body><table border=\"1\"><tr>";
    foreach (array('日期', '項目', '收支', '金額(MOP)', '往來單位', '單位類別', '分類', '經手人', '方式', '帳戶 / 支票號', '摘要', '登記人', '登記時間') as $t) echo '<th>' . h($t) . '</th>';
    echo '</tr>';
    $tin = 0; $tout = 0;
    foreach ($rows as $r) {
        if ($r['kind'] === 'in') $tin += $r['amount']; else $tout += $r['amount'];
        $vals = array($r['tx_date'], trim($r['project_code'] . ' ' . $r['project_name']), $r['kind'] === 'in' ? '收入' : '支出', $r['amount'],
            (string)$r['party_name'], isset($kinds[$r['party_kind']]) ? $kinds[$r['party_kind']] : '', $r['category'], $r['handler'],
            isset($methods[$r['method']]) ? $methods[$r['method']] : $r['method'], $r['ref_no'], $r['summary'], $r['creator_name'], $r['created_at']);
        echo '<tr>';
        foreach ($vals as $i => $v) echo $i === 3 ? '<td style="mso-number-format:\'#,##0.00\';">' . h((string)$v) . '</td>' : '<td style="mso-number-format:\'\@\';">' . h((string)$v) . '</td>';
        echo '</tr>';
    }
    echo '<tr><td colspan="13"><b>收入合計 ' . h(number_format($tin, 2)) . '，支出合計 ' . h(number_format($tout, 2)) . '，結餘 ' . h(number_format($tin - $tout, 2)) . '</b></td></tr>';
    echo '</table></body></html>';
    exit;
}

if ($act === 'save') {
    $id = param_int('id');
    $pid = param_int('project_id');
    $kind = param('kind');
    if ($kind !== 'in' && $kind !== 'out') fail('請選擇收入或支出');
    $date = date_or_null(param('tx_date'));
    if (!$date) fail('請填寫日期');
    $amount = lg_amount('amount', false);
    $party = param_int('party_id');
    if ($party && !db_val('SELECT 1 FROM pm_ledger_party WHERE id = ?', array($party))) fail('往來單位不存在');
    $method = param('method');
    if (!isset(lg_methods()[$method])) fail('請選擇收付方式');
    $refNo = mb_substr(param('ref_no'), 0, 100);
    if ($method === 'cheque' && $refNo === '') fail('支票付款請填寫支票號碼');
    $data = array('project_id' => $pid, 'kind' => $kind, 'tx_date' => $date, 'amount' => $amount, 'party_id' => $party,
        'category' => mb_substr(param('category'), 0, 50), 'handler' => mb_substr(param('handler'), 0, 50), 'method' => $method,
        'ref_no' => $refNo, 'summary' => mb_substr(param('summary'), 0, 500), 'updated_at' => now());
    if ($data['handler'] === '') fail('請填寫經手人');
    $files = files_collect('f_att');
    db_tx(function () use (&$id, $pid, $data, $files, $uid) {
        lg_project($pid);
        if ($id) {
            $row = lg_row($id);
            if ((int)$row['user_id'] !== $uid && !is_admin()) throw new PmError('只有登記人或管理員可以修改');
            db_update('pm_ledger', $data, $id);
            $ids = files_del_param();
            if ($ids) files_delete('ledger', $id, $ids);
        } else {
            $id = db_insert('pm_ledger', $data + array('user_id' => $uid, 'created_at' => now()));
        }
        files_store($files, 'ledger', $id, 'att', $uid);
    });
    ok('保存成功', array('id' => $id));
}

if ($act === 'delete') {
    $id = param_int('id');
    db_tx(function () use ($id, $uid) {
        $row = lg_row($id);
        if ((int)$row['user_id'] !== $uid && !is_admin()) throw new PmError('只有登記人或管理員可以刪除');
        files_delete('ledger', $id);
        db_q('DELETE FROM pm_ledger WHERE id = ?', array($id));
    });
    ok('刪除成功');
}

if ($act === 'parties') {
    // 往來單位臺帳：合同額（按項目）、已付（支出）、已收（收入）、未付 = 合同額 - 已付
    list($limit, $offset) = page_args();
    $pid = param_int('project_id');
    if ($pid && !can_see_project($pid)) fail('您不屬於該項目');
    $scope = $pid ? 'l.project_id = ' . $pid : project_scope_sql('l.project_id');
    $cscope = $pid ? 'c.project_id = ' . $pid : project_scope_sql('c.project_id');
    $where = array('1=1'); $args = array();
    $k = param('kind');
    if (isset(lg_kinds()[$k])) { $where[] = 'pt.kind = ?'; $args[] = $k; }
    if ($k === 'oo') $where[] = "pt.kind IN ('owner', 'other')";
    if (($kw = param('keyword')) !== '') { $where[] = '(pt.name LIKE ? OR pt.contact LIKE ? OR pt.phone LIKE ?)'; array_push($args, like_kw($kw), like_kw($kw), like_kw($kw)); }
    if ($pid && param('used') === '1') {
        $where[] = "(EXISTS (SELECT 1 FROM pm_ledger l WHERE l.party_id = pt.id AND $scope) OR EXISTS (SELECT 1 FROM pm_ledger_pc c WHERE c.party_id = pt.id AND $cscope))";
    }
    $w = implode(' AND ', $where);
    $rows = db_rows("SELECT pt.*, COALESCE(NULLIF(u.real_name, ''), u.username) AS creator_name,
                            (SELECT COALESCE(SUM(c.contract), 0) FROM pm_ledger_pc c WHERE c.party_id = pt.id AND $cscope) AS contract,
                            (SELECT COALESCE(SUM(l.amount), 0) FROM pm_ledger l WHERE l.party_id = pt.id AND l.kind = 'out' AND $scope) AS paid,
                            (SELECT COALESCE(SUM(l.amount), 0) FROM pm_ledger l WHERE l.party_id = pt.id AND l.kind = 'in' AND $scope) AS received,
                            (SELECT COUNT(*) FROM pm_ledger l WHERE l.party_id = pt.id AND $scope) AS cnt
                     FROM pm_ledger_party pt LEFT JOIN pm_users u ON u.id = pt.user_id WHERE $w ORDER BY pt.id DESC LIMIT $limit OFFSET $offset", $args);
    $pcs = array();
    if ($pid) foreach (db_rows('SELECT party_id, contract, remark FROM pm_ledger_pc WHERE project_id = ?', array($pid)) as $c) $pcs[(int)$c['party_id']] = $c;
    $tot = array('name' => '合計（本頁）', 'contract' => 0, 'paid' => 0, 'received' => 0, 'unpaid' => 0, 'cnt' => 0);
    foreach ($rows as &$r) {
        $r['unpaid'] = round($r['contract'] - $r['paid'], 2);
        $r['contract_remark'] = isset($pcs[(int)$r['id']]) ? $pcs[(int)$r['id']]['remark'] : '';
        $r['can_edit'] = (int)$r['user_id'] === $uid || is_admin();
        foreach (array('contract', 'paid', 'received', 'unpaid', 'cnt') as $f) $tot[$f] += $r[$f];
    }
    unset($r);
    json_out(array('total' => (int)db_val("SELECT COUNT(*) FROM pm_ledger_party pt WHERE $w", $args), 'rows' => $rows, 'footer' => array($tot)));
}

if ($act === 'party_save') {
    $id = param_int('id');
    $kind = param('kind');
    if (!isset(lg_kinds()[$kind])) fail('請選擇單位類別');
    $name = trim(param('name'));
    if ($name === '') fail('請填寫單位名稱');
    $data = array('kind' => $kind, 'name' => mb_substr($name, 0, 255), 'contact' => mb_substr(param('contact'), 0, 100), 'phone' => mb_substr(param('phone'), 0, 100),
        'bank' => mb_substr(param('bank'), 0, 255), 'remarks' => mb_substr(param('remarks'), 0, 500), 'updated_at' => now());
    if (db_val('SELECT id FROM pm_ledger_party WHERE kind = ? AND name = ? AND id <> ?', array($kind, $data['name'], $id))) fail('已存在同名的' . lg_kinds()[$kind]);
    if ($id) {
        $row = db_row('SELECT * FROM pm_ledger_party WHERE id = ?', array($id));
        if (!$row) fail('單位不存在');
        if ((int)$row['user_id'] !== $uid && !is_admin()) fail('只有創建人或管理員可以修改');
        db_update('pm_ledger_party', $data, $id);
    } else {
        $id = db_insert('pm_ledger_party', $data + array('user_id' => $uid, 'created_at' => now()));
    }
    ok('保存成功', array('id' => $id));
}

if ($act === 'party_delete') {
    $id = param_int('id');
    $row = db_row('SELECT * FROM pm_ledger_party WHERE id = ?', array($id));
    if (!$row) fail('單位不存在');
    if ((int)$row['user_id'] !== $uid && !is_admin()) fail('只有創建人或管理員可以刪除');
    if (db_val('SELECT 1 FROM pm_ledger WHERE party_id = ? LIMIT 1', array($id))) fail('該單位已有收支記錄，不能刪除');
    db_q('DELETE FROM pm_ledger_pc WHERE party_id = ?', array($id));
    db_q('DELETE FROM pm_ledger_party WHERE id = ?', array($id));
    ok('刪除成功');
}

if ($act === 'contract_save') {
    $pid = param_int('project_id');
    $party = param_int('party_id');
    try { lg_project($pid); } catch (PmError $e) { fail($e->getMessage()); }
    if (!db_val('SELECT 1 FROM pm_ledger_party WHERE id = ?', array($party))) fail('單位不存在');
    db_q('REPLACE INTO pm_ledger_pc (project_id, party_id, contract, remark, updated_at) VALUES (?, ?, ?, ?, ?)',
        array($pid, $party, lg_amount('contract'), mb_substr(param('remark'), 0, 255), now()));
    ok('保存成功');
}
fail('未知操作');
