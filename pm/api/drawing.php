<?php
/** 工程實務 - 查看圖紙：列出當前用戶有權查看的 PDF / DWG / DXF / SKP / RVT 文件（附件、工程文件、審批回覆附件） */
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/files.php';
require_once __DIR__ . '/../inc/fileacl.php';
$act = param('act', 'files');
api_guard(false, !in_array($act, array('files', 'info', 'marks'), true));
$me = current_user();
menu_guard('drawing');

function dw_ext_sql($col) {
    return "(LOWER($col) LIKE '%.pdf' OR LOWER($col) LIKE '%.dwg' OR LOWER($col) LIKE '%.dxf' OR LOWER($col) LIKE '%.skp' OR LOWER($col) LIKE '%.rvt')";
}

function dw_mod_label($m) {
    $names = array('disk' => '網盤資料', 'mail' => '內部郵件', 'appr' => '內部審批', 'forum' => '工程論壇', 'worklist' => '工作清單', 'ledger' => '項目帳本',
        'quote' => '詢價報價', 'inq_vendor' => '詢價報價', 'equip' => '設備管理', 'safety' => '安全整改', 'quality' => '質量整改', 'signin_day' => '當天簽到',
        'maint' => '維保合約', 'event' => '工程日曆');
    if (isset($names[$m])) return $names[$m];
    $mod = pm_module($m);
    return $mod ? $mod['title'] : $m;
}

/** 單個文件：f = file:ID / doc:ID / docf:ID；無權限返回 null */
function dw_item($f, $me) {
    if (!preg_match('/^(file|doc|docf):(\d+)$/', $f, $m)) return null;
    $id = (int)$m[2];
    if ($m[1] === 'file') {
        $r = db_row('SELECT * FROM pm_files WHERE id = ?', array($id));
        if (!$r || !pm_file_allowed($r, $me)) return null;
        return array('f' => $f, 'name' => $r['file_name'], 'size' => (int)$r['file_size'], 'src' => dw_mod_label($r['module']), 'time' => $r['created_at'], 'url' => 'api/file.php?id=' . $id);
    }
    if ($m[1] === 'doc') {
        $r = db_row('SELECT d.doc_no, d.title, d.file_name, d.file_size, d.created_at, d.project_id FROM pm_docs d WHERE d.id = ? AND d.file_name <> \'\'', array($id));
        if (!$r || !can_see_project($r['project_id'])) return null;
        return array('f' => $f, 'name' => $r['file_name'], 'size' => (int)$r['file_size'], 'src' => '工程文件 ' . $r['doc_no'], 'time' => $r['created_at'], 'url' => 'api/doc.php?act=download&id=' . $id);
    }
    $r = db_row('SELECT f.file_name, f.file_size, f.created_at, d.doc_no, d.project_id FROM pm_doc_files f JOIN pm_docs d ON d.id = f.doc_id WHERE f.id = ?', array($id));
    if (!$r || !can_see_project($r['project_id'])) return null;
    return array('f' => $f, 'name' => $r['file_name'], 'size' => (int)$r['file_size'], 'src' => '審批回覆 ' . $r['doc_no'], 'time' => $r['created_at'], 'url' => 'api/doc.php?act=file&id=' . $id);
}

if ($act === 'info') {
    $it = dw_item(param('f'), $me);
    if (!$it) fail('文件不存在或您沒有查看權限');
    json_out(array('ok' => true, 'file' => $it));
}

if ($act === 'files') {
    $kw = trim(param('keyword'));
    $kwSql = $kw !== '' ? ' AND %s LIKE ?' : '';
    $kwArg = $kw !== '' ? array(like_kw($kw)) : array();
    $out = array();
    foreach (db_rows('SELECT * FROM pm_files WHERE ' . dw_ext_sql('file_name') . sprintf($kwSql, 'file_name') . ' ORDER BY id DESC LIMIT 2000', $kwArg) as $r) {
        if (!pm_file_allowed($r, $me)) continue;
        $out[] = array('f' => 'file:' . $r['id'], 'name' => $r['file_name'], 'size' => (int)$r['file_size'], 'src' => dw_mod_label($r['module']), 'time' => $r['created_at'], 'url' => 'api/file.php?id=' . $r['id']);
    }
    $scope = project_scope_sql('d.project_id');
    $kwDoc = $kw !== '' ? ' AND (d.file_name LIKE ? OR d.doc_no LIKE ? OR d.title LIKE ? OR p.name LIKE ?)' : '';
    $kwDocArg = $kw !== '' ? array_fill(0, 4, like_kw($kw)) : array();
    foreach (db_rows("SELECT d.id, d.doc_no, d.title, d.file_name, d.file_size, d.created_at, p.name AS project_name FROM pm_docs d LEFT JOIN pm_projects p ON p.id = d.project_id
                      WHERE d.file_name <> '' AND " . dw_ext_sql('d.file_name') . " AND $scope$kwDoc ORDER BY d.id DESC LIMIT 1000", $kwDocArg) as $r) {
        $out[] = array('f' => 'doc:' . $r['id'], 'name' => $r['file_name'], 'size' => (int)$r['file_size'], 'src' => '工程文件 ' . $r['doc_no'] . ' ' . $r['title'] . ($r['project_name'] ? '（' . $r['project_name'] . '）' : ''),
            'time' => $r['created_at'], 'url' => 'api/doc.php?act=download&id=' . $r['id']);
    }
    $kwDf = $kw !== '' ? ' AND (f.file_name LIKE ? OR d.doc_no LIKE ? OR d.title LIKE ? OR p.name LIKE ?)' : '';
    foreach (db_rows("SELECT f.id, f.file_name, f.file_size, f.created_at, f.role_name, d.doc_no, d.title, p.name AS project_name FROM pm_doc_files f JOIN pm_docs d ON d.id = f.doc_id LEFT JOIN pm_projects p ON p.id = d.project_id
                      WHERE " . dw_ext_sql('f.file_name') . " AND $scope$kwDf ORDER BY f.id DESC LIMIT 1000", $kwDocArg) as $r) {
        $out[] = array('f' => 'docf:' . $r['id'], 'name' => $r['file_name'], 'size' => (int)$r['file_size'], 'src' => '審批回覆 ' . $r['doc_no'] . ' ' . $r['role_name'] . ($r['project_name'] ? '（' . $r['project_name'] . '）' : ''),
            'time' => $r['created_at'], 'url' => 'api/doc.php?act=file&id=' . $r['id']);
    }
    usort($out, function ($a, $b) { return strcmp((string)$b['time'], (string)$a['time']); });
    json_out(array('ok' => true, 'rows' => array_slice($out, 0, 500), 'total' => count($out)));
}
function dw_mark_types() {
    return array('arrow', 'line', 'rect', 'ellipse', 'cloud', 'pen', 'text');
}

if ($act === 'marks') {
    $f = param('f');
    if (!dw_item($f, $me)) fail('文件不存在或您沒有查看權限');
    $rows = db_rows('SELECT m.id, m.page, m.data, m.user_id, m.created_at, u.real_name, u.username FROM pm_draw_marks m LEFT JOIN pm_users u ON u.id = m.user_id
                     WHERE m.fref = ? ORDER BY m.id LIMIT 5000', array($f));
    $out = array();
    foreach ($rows as $r) {
        $d = json_decode((string)$r['data'], true);
        if (!is_array($d)) continue;
        $out[] = array('id' => (int)$r['id'], 'page' => (int)$r['page'], 'data' => $d, 'uid' => (int)$r['user_id'],
            'user' => $r['real_name'] !== null && $r['real_name'] !== '' ? $r['real_name'] : (string)$r['username'], 'time' => $r['created_at'],
            'mine' => ((int)$r['user_id'] === (int)$me['id'] || is_admin()) ? 1 : 0);
    }
    json_out(array('ok' => true, 'rows' => $out));
}

if ($act === 'mark_add') {
    $f = param('f');
    if (!dw_item($f, $me)) fail('文件不存在或您沒有查看權限');
    $raw = param('data');
    if (strlen($raw) > 300000) fail('標注內容過大');
    $d = json_decode($raw, true);
    if (!is_array($d) || !isset($d['t']) || !in_array($d['t'], dw_mark_types(), true) || !isset($d['p']) || !is_array($d['p'])) fail('標注內容無效');
    $p = array();
    foreach ($d['p'] as $v) {
        if (!is_numeric($v) || !is_finite((float)$v)) fail('標注內容無效');
        $p[] = round((float)$v, 4);
    }
    if (count($p) < 2 || count($p) % 2 || count($p) > 40000) fail('標注內容無效');
    $c = isset($d['c']) && preg_match('/^#[0-9a-fA-F]{6}$/', (string)$d['c']) ? (string)$d['c'] : '#e53935';
    $w = isset($d['w']) ? max(1, min(12, (int)$d['w'])) : 2;
    $clean = array('t' => $d['t'], 'p' => $p, 'c' => $c, 'w' => $w);
    if ($d['t'] === 'text') {
        $s = isset($d['s']) ? trim((string)$d['s']) : '';
        if ($s === '' || mb_strlen($s) > 500) fail('文字標注請填寫 1-500 個字');
        $h = isset($d['h']) && is_numeric($d['h']) ? (float)$d['h'] : 0;
        if (!($h > 0) || !is_finite($h)) fail('標注內容無效');
        $clean['s'] = $s; $clean['h'] = $h;
    }
    if ((int)db_val('SELECT COUNT(*) FROM pm_draw_marks WHERE fref = ?', array($f)) >= 5000) fail('這份圖紙的標注已達上限（5000 個）');
    $id = db_insert('pm_draw_marks', array('fref' => $f, 'page' => param_int('page'), 'data' => json_encode($clean, JSON_UNESCAPED_UNICODE),
        'user_id' => (int)$me['id'], 'created_at' => now()));
    json_out(array('ok' => true, 'id' => (int)$id, 'user' => user_label($me), 'time' => now()));
}

if ($act === 'mark_del') {
    $r = db_row('SELECT id, fref, user_id FROM pm_draw_marks WHERE id = ?', array(param_int('id')));
    if (!$r || !dw_item($r['fref'], $me)) fail('標注不存在');
    if ((int)$r['user_id'] !== (int)$me['id'] && !is_admin()) fail('只能刪除自己的標注');
    db_q('DELETE FROM pm_draw_marks WHERE id = ?', array($r['id']));
    json_out(array('ok' => true));
}
fail('未知操作');
