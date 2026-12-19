<?php
/** 工程管理 - 查看圖紙：列出當前用戶有權查看的 PDF / DWG / DXF 文件（附件、工程文件、審批回覆附件） */
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/files.php';
require_once __DIR__ . '/../inc/fileacl.php';
$act = param('act', 'files');
api_guard(false, false);
$me = current_user();
menu_guard('drawing');

function dw_ext_sql($col) {
    return "(LOWER($col) LIKE '%.pdf' OR LOWER($col) LIKE '%.dwg' OR LOWER($col) LIKE '%.dxf')";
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
fail('未知操作');
