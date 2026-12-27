<?php
/** 控制面板 API（管理員） */
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/files.php';
$act = param('act');
api_guard(true, !in_array($act, array('header_list', 'upload_list', 'tpl_list', 'equip_mgr_list', 'site_get', 'fshare_list', 'so_list'), true));
if ($act === 'header_list') {
    $rows = array(array('id' => 0, 'code' => '', 'name' => '默認頁眉（未單獨設置頁眉的項目使用）'));
    foreach (db_rows('SELECT id, code, name FROM pm_projects ORDER BY id') as $p) $rows[] = $p;
    $files = array();
    foreach (db_rows("SELECT f.id, f.ref_id, f.file_name, f.file_size, f.created_at, COALESCE(NULLIF(u.real_name, ''), u.username) AS user_name
                      FROM pm_files f LEFT JOIN pm_users u ON u.id = f.user_id WHERE f.module = 'cover_header' ORDER BY f.id") as $f) $files[(int)$f['ref_id']] = $f;
    foreach ($rows as &$r) {
        $f = isset($files[(int)$r['id']]) ? $files[(int)$r['id']] : null;
        $r['file_id'] = $f ? (int)$f['id'] : 0;
        $r['file_name'] = $f ? $f['file_name'] : '';
        $r['uploaded_at'] = $f ? $f['created_at'] : '';
        $r['user_name'] = $f ? $f['user_name'] : '';
    }
    unset($r);
    json_out(array('total' => count($rows), 'rows' => $rows));
}
if ($act === 'header_upload') {
    $pid = param_int('project_id');
    if ($pid && !db_val('SELECT 1 FROM pm_projects WHERE id = ?', array($pid))) fail('項目不存在');
    $list = files_collect('f_img');
    if (count($list) !== 1) fail('請選擇一張頁眉圖片');
    $img = $list[0];
    if (!in_array(strtolower(pathinfo($img['name'], PATHINFO_EXTENSION)), array('jpg', 'jpeg', 'png', 'gif'), true)) fail('頁眉只能是 JPG、PNG 或 GIF 圖片');
    if ($img['size'] > 5 * 1024 * 1024) fail('頁眉圖片不能超過 5MB');
    if (!@getimagesize($img['tmp'])) fail('圖片文件無效');
    $me = current_user();
    db_tx(function () use ($pid, $list, $me) {
        files_delete('cover_header', $pid);
        files_store($list, 'cover_header', $pid, 'img', (int)$me['id']);
    });
    ok('頁眉圖片已上傳');
}
if ($act === 'header_delete') {
    files_delete('cover_header', param_int('project_id'));
    ok('頁眉圖片已刪除');
}
/** 按用戶設置菜單：僅限普通用戶 */
function umenu_user($id) {
    $u = db_row("SELECT u.id FROM pm_users u LEFT JOIN pm_roles r ON r.id = u.role_id WHERE u.id = ? AND COALESCE(r.type, 'user') NOT IN ('admin', 'super')", array((int)$id));
    if (!$u) fail('請選擇普通用戶');
    return (int)$u['id'];
}
if ($act === 'umenu_users') {
    $cnt = array();
    foreach (db_rows('SELECT user_id, COUNT(*) AS n FROM pm_user_menu GROUP BY user_id') as $r) $cnt[(int)$r['user_id']] = (int)$r['n'];
    $rows = array();
    foreach (db_rows("SELECT u.id, u.username, u.real_name, u.status, r.name AS role_name FROM pm_users u LEFT JOIN pm_roles r ON r.id = u.role_id
                      WHERE COALESCE(r.type, 'user') NOT IN ('admin', 'super') ORDER BY u.id") as $u) {
        $u['custom'] = isset($cnt[(int)$u['id']]) ? $cnt[(int)$u['id']] : 0;
        $rows[] = $u;
    }
    json_out(array('ok' => true, 'rows' => $rows));
}
if ($act === 'umenu_get') {
    $id = umenu_user(param_int('user_id'));
    $g = array();
    foreach (panel_menu_defs() as $k => $t) $g[$k] = panel_get('menu_' . $k);
    json_out(array('ok' => true, 'own' => (object)user_menu_get($id), 'global' => $g));
}
if ($act === 'umenu_save') {
    $id = umenu_user(param_int('user_id'));
    db_tx(function () use ($id) {
        foreach (panel_menu_defs() as $k => $t) {
            $v = param('menu_' . $k, null);
            if ($v === null) continue;
            if ($v === '1' || $v === '0') db_q('REPLACE INTO pm_user_menu (user_id, page, `on`) VALUES (?, ?, ?)', array($id, $k, (int)$v));
            else db_q('DELETE FROM pm_user_menu WHERE user_id = ? AND page = ?', array($id, $k));
        }
    });
    ok('保存成功');
}
if ($act === 'upload_list') {
    $rows = db_rows("SELECT u.id, u.username, u.real_name, u.status, u.upload_mb, r.name AS role_name FROM pm_users u LEFT JOIN pm_roles r ON r.id = u.role_id ORDER BY u.id");
    $def = upload_default_mb();
    foreach ($rows as &$r) {
        $r['upload_mb'] = $r['upload_mb'] === null ? null : (int)$r['upload_mb'];
        $r['limit_mb'] = $r['upload_mb'] === null ? $def : $r['upload_mb'];
    }
    unset($r);
    json_out(array('ok' => true, 'default_mb' => $def, 'rows' => $rows));
}

function upload_mb_param($name) {
    $v = trim(param($name));
    if ($v === '') return null;
    if (!preg_match('/^\d{1,6}$/', $v)) fail('附件大小須為 0 或正整數（MB）');
    return (int)$v;
}

if ($act === 'equip_mgr_list') {
    $mgrs = equip_managers();
    $rows = db_rows("SELECT u.id, u.username, u.real_name, u.status, r.name AS role_name FROM pm_users u LEFT JOIN pm_roles r ON r.id = u.role_id ORDER BY u.id");
    foreach ($rows as &$r) $r['is_mgr'] = in_array((int)$r['id'], $mgrs, true) ? 1 : 0;
    unset($r);
    json_out(array('total' => count($rows), 'rows' => $rows));
}

if ($act === 'equip_mgr_set') {
    $ids = array_values(array_filter(array_map('intval', explode(',', param('ids')))));
    if (!$ids) fail('請選擇用戶');
    $ids = array_map('intval', array_column(db_rows('SELECT id FROM pm_users WHERE id IN (' . implode(',', $ids) . ')'), 'id'));
    $cur = equip_managers();
    $cur = param('on') === '1' ? array_values(array_unique(array_merge($cur, $ids))) : array_values(array_diff($cur, $ids));
    $v = implode(',', $cur);
    if (strlen($v) > 255) fail('設備管理人過多');
    db_q("REPLACE INTO pm_meta (k, v) VALUES ('equip_managers', ?)", array($v));
    ok('保存成功');
}

if ($act === 'ai_get' || $act === 'ai_save' || $act === 'ai_test') require_once __DIR__ . '/../inc/ai.php';

if ($act === 'ai_save') {
    $url = rtrim(trim(param('url')), '/');
    $model = trim(param('model'));
    $key = trim(param('key'));
    $track = trim(param('track'));
    if ($url === '') $url = ai_defaults()['url'];
    if (!preg_match('#^https?://[^\s]+$#i', $url) || strlen($url) > 200) fail('API 地址格式不正確，例如 https://api.deepseek.com');
    if ($model === '') $model = ai_defaults()['model'];
    if (!preg_match('/^[\w.:\/-]{1,100}$/', $model)) fail('模型名稱不正確');
    if (strlen($key) > 250 || preg_match('/\s/', $key)) fail('API Key 格式不正確');
    if (strlen($track) > 250) fail('Tracking ID 過長');
    db_q("REPLACE INTO pm_meta (k, v) VALUES ('ai_url', ?), ('ai_model', ?), ('ai_track', ?)", array($url, $model, $track));
    if ($key !== '') db_q("REPLACE INTO pm_meta (k, v) VALUES ('ai_key', ?)", array($key));
    if (param('clear_key') === '1') db_q("DELETE FROM pm_meta WHERE k = 'ai_key'");
    $c = ai_cfg();
    ok('保存成功', array('key_mask' => ai_mask($c['key'])));
}

if ($act === 'ai_test') {
    $c = ai_cfg();
    if ($c['key'] === '') fail('請先填寫並保存 API Key');
    $t0 = microtime(true);
    $ans = ai_chat(array(array('role' => 'user', 'content' => '請只回覆「連接成功」四個字。')), 50);
    $msg = '連接成功（' . round(microtime(true) - $t0, 1) . ' 秒），模型 ' . $c['model'] . ' 回覆：' . mb_substr($ans, 0, 50, 'UTF-8');
    if (stripos($c['url'], 'api.deepseek.com') !== false) {
        try {
            $b = ai_http('GET', ai_base($c) . '/user/balance', $c['key'], null, 20);
            if (!empty($b['balance_infos'][0])) $msg .= '；賬戶餘額 ' . $b['balance_infos'][0]['total_balance'] . ' ' . $b['balance_infos'][0]['currency'];
        } catch (PmError $e) {}
    }
    json_out(array('ok' => true, 'msg' => $msg));
}

if ($act === 'maint_days') {
    $v = trim(param('days'));
    if (!ctype_digit($v) || (int)$v > 3650) fail('提醒天數請填寫 0-3650 的整數');
    db_q("REPLACE INTO pm_meta (k, v) VALUES ('maint_days', ?)", array((string)(int)$v));
    ok('保存成功');
}

if ($act === 'upload_default') {
    $v = upload_mb_param('mb');
    if ($v === null) fail('請填寫默認附件大小');
    db_q("REPLACE INTO pm_meta (k, v) VALUES ('upload_mb', ?)", array((string)$v));
    ok('保存成功');
}

if ($act === 'upload_user') {
    $ids = array_values(array_filter(array_map('intval', explode(',', param('ids')))));
    if (!$ids) fail('請選擇用戶');
    $v = upload_mb_param('mb');
    db_q('UPDATE pm_users SET upload_mb = ? WHERE id IN (' . implode(',', $ids) . ')', array($v));
    ok('保存成功');
}

if ($act === 'tpl_list') {
    $types = array();
    foreach (db_rows('SELECT code, name FROM pm_doc_types') as $t) $types[$t['code']] = $t['name'];
    $rows = db_rows('SELECT * FROM pm_cover_tpl ORDER BY sort, id');
    $defs = cover_tpl_defaults();
    foreach ($rows as &$r) {
        $r['fields'] = json_decode((string)$r['fields'], true);
        if (!is_array($r['fields'])) $r['fields'] = array();
        $r['field_count'] = count($r['fields']);
        $r['type_name'] = isset($types[$r['type_code']]) ? $types[$r['type_code']] : null;
        $r['has_default'] = isset($defs[$r['type_code']]);
    }
    unset($r);
    json_out(array('ok' => true, 'total' => count($rows), 'rows' => $rows, 'types' => $types, 'field_types' => cover_field_types()));
}

if ($act === 'tpl_save') {
    $id = param_int('id');
    $code = strtoupper(trim(param('type_code')));
    if (!preg_match('/^[A-Z0-9_-]{1,20}$/', $code)) fail('審批類型代碼只能是 1-20 位字母、數字、橫線');
    if (db_val('SELECT id FROM pm_cover_tpl WHERE type_code = ? AND id <> ?', array($code, $id))) fail('該審批類型已有封面模板');
    $data = array('type_code' => $code, 'title_en' => mb_substr(trim(param('title_en')), 0, 200), 'title_cn' => mb_substr(trim(param('title_cn')), 0, 200),
        'statement' => mb_substr(param('statement'), 0, 2000), 'status' => param_int('status', 1) ? 1 : 0, 'updated_at' => now());
    if ($data['title_en'] === '' && $data['title_cn'] === '') fail('請填寫封面標題');
    $data['fields'] = json_encode(cover_fields_clean(param('fields')), JSON_UNESCAPED_UNICODE);
    if ($id) {
        if (!db_val('SELECT 1 FROM pm_cover_tpl WHERE id = ?', array($id))) fail('模板不存在');
        db_update('pm_cover_tpl', $data, $id);
    } else {
        $id = db_insert('pm_cover_tpl', $data + array('sort' => (int)db_val('SELECT COALESCE(MAX(sort), 0) FROM pm_cover_tpl') + 10));
    }
    ok('保存成功', array('id' => $id));
}

if ($act === 'tpl_delete') {
    db_q('DELETE FROM pm_cover_tpl WHERE id = ?', array(param_int('id')));
    ok('刪除成功');
}

if ($act === 'tpl_reset') {
    $code = (string)db_val('SELECT type_code FROM pm_cover_tpl WHERE id = ?', array(param_int('id')));
    if (!isset(cover_tpl_defaults()[$code])) fail('該模板沒有默認設置');
    cover_tpl_seed($code);
    ok('已恢復默認');
}

/** 網站名稱 / 副標題 / 首頁 logo */
function site_out($msg) {
    site_cfg(true);
    $c = site_cfg();
    ok($msg, array('name' => site_name(), 'sub' => site_sub(), 'logo' => site_logo_url(), 'logo_name' => $c['logo'] ? $c['logo']['file_name'] : '',
        'custom_name' => $c['site_name'] !== null && $c['site_name'] !== '', 'custom_sub' => $c['site_sub'] !== null));
}
if ($act === 'site_get') site_out('');
if ($act === 'site_save') {
    $name = trim(param('name'));
    $sub = trim(param('sub'));
    if ($name === '') fail('請填寫網站名稱');
    if (mb_strlen($name) > 50) fail('網站名稱不能超過 50 個字');
    if (mb_strlen($sub) > 100) fail('副標題不能超過 100 個字');
    db_q("REPLACE INTO pm_meta (k, v) VALUES ('site_name', ?)", array($name === APP_NAME ? '' : $name));
    if ($sub === SITE_SUB_DEFAULT) db_q("DELETE FROM pm_meta WHERE k = 'site_sub'");
    else db_q("REPLACE INTO pm_meta (k, v) VALUES ('site_sub', ?)", array($sub));
    site_out('保存成功');
}
if ($act === 'site_reset') {
    db_q("DELETE FROM pm_meta WHERE k IN ('site_name', 'site_sub')");
    site_out('已恢復默認名稱');
}
if ($act === 'site_logo_upload') {
    $list = files_collect('f_logo');
    if (count($list) !== 1) fail('請選擇一張 logo 圖片');
    $img = $list[0];
    if (!file_is_image($img['name'])) fail('logo 只能是 JPG、PNG 或 GIF 圖片');
    if ($img['size'] > 2 * 1024 * 1024) fail('logo 圖片不能超過 2MB');
    if (!@getimagesize($img['tmp'])) fail('圖片文件無效');
    $me = current_user();
    db_tx(function () use ($list, $me) {
        files_delete('site_logo', 0);
        files_store($list, 'site_logo', 0, 'logo', (int)$me['id']);
    });
    site_out('logo 已上傳');
}
if ($act === 'site_logo_delete') {
    files_delete('site_logo', 0);
    site_out('logo 已刪除');
}

/** 論壇貼子分享：按普通用戶開關（默認關閉） */
if ($act === 'fshare_list') {
    $on = array();
    foreach (db_rows("SELECT user_id FROM pm_user_pref WHERE k = 'forum_share' AND v = '1'") as $r) $on[(int)$r['user_id']] = true;
    $rows = db_rows("SELECT u.id, u.username, u.real_name, u.status, r.name AS role_name FROM pm_users u LEFT JOIN pm_roles r ON r.id = u.role_id
                     WHERE COALESCE(r.type, 'user') NOT IN ('admin', 'super') ORDER BY u.id");
    foreach ($rows as &$r) $r['share'] = isset($on[(int)$r['id']]) ? 1 : 0;
    unset($r);
    json_out(array('total' => count($rows), 'rows' => $rows));
}
if ($act === 'fshare_set') {
    $ids = array_values(array_filter(array_map('intval', explode(',', param('ids')))));
    if (!$ids) fail('請選擇用戶');
    $ids = array_map('intval', array_column(db_rows("SELECT u.id FROM pm_users u LEFT JOIN pm_roles r ON r.id = u.role_id
        WHERE u.id IN (" . implode(',', $ids) . ") AND COALESCE(r.type, 'user') NOT IN ('admin', 'super')"), 'id'));
    if (!$ids) fail('請選擇普通用戶');
    $on = param('on') === '1';
    db_tx(function () use ($ids, $on) {
        foreach ($ids as $id) {
            if ($on) db_q("REPLACE INTO pm_user_pref (user_id, k, v, updated_at) VALUES (?, 'forum_share', '1', ?)", array($id, now()));
            else db_q("DELETE FROM pm_user_pref WHERE user_id = ? AND k = 'forum_share'", array($id));
        }
    });
    ok($on ? '已開啟貼子分享' : '已關閉貼子分享');
}

/** 安全管理員：按項目指定用戶為安全主任 / 安全督導員 */
if ($act === 'so_list') {
    $roles = safety_roles();
    $w = array();
    $args = array();
    if (($pid = param_int('project_id')) > 0) { $w[] = 'o.project_id = ?'; $args[] = $pid; }
    $rows = db_rows("SELECT o.project_id, o.user_id, o.role, o.created_at, p.code AS project_code, p.name AS project_name, u.username, u.real_name, u.status, r.name AS role_name
                     FROM pm_safety_officers o JOIN pm_projects p ON p.id = o.project_id JOIN pm_users u ON u.id = o.user_id LEFT JOIN pm_roles r ON r.id = u.role_id
                     WHERE " . ($w ? implode(' AND ', $w) : '1=1') . ' ORDER BY p.id, o.role, u.id', $args);
    foreach ($rows as &$r) $r['role_text'] = isset($roles[(int)$r['role']]) ? $roles[(int)$r['role']] : '';
    unset($r);
    json_out(array('ok' => true, 'total' => count($rows), 'rows' => $rows, 'roles' => $roles,
        'projects' => db_rows('SELECT id, code, name FROM pm_projects ORDER BY id'), 'users' => user_options()));
}
if ($act === 'so_save') {
    $pid = param_int('project_id');
    if (!db_val('SELECT 1 FROM pm_projects WHERE id = ?', array($pid))) fail('請選擇項目');
    $role = param_int('role');
    if (!isset(safety_roles()[$role])) fail('請選擇安全管理員角色');
    $ids = array_values(array_filter(array_map('intval', explode(',', param('user_ids')))));
    if (!$ids) fail('請選擇用戶');
    $ids = array_map('intval', array_column(db_rows('SELECT id FROM pm_users WHERE id IN (' . implode(',', $ids) . ')'), 'id'));
    db_tx(function () use ($pid, $role, $ids) {
        foreach ($ids as $id) {
            db_q('INSERT INTO pm_safety_officers (project_id, user_id, role, created_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE role = VALUES(role)', array($pid, $id, $role, now()));
        }
    });
    ok('保存成功');
}
if ($act === 'so_delete') {
    $n = 0;
    foreach (array_filter(explode(',', param('keys'))) as $k) {
        if (!preg_match('/^(\d+)-(\d+)$/', $k, $m)) continue;
        $n += db_q('DELETE FROM pm_safety_officers WHERE project_id = ? AND user_id = ?', array((int)$m[1], (int)$m[2]))->rowCount();
    }
    if (!$n) fail('請選擇要取消的安全管理員');
    ok('已取消 ' . $n . ' 名安全管理員');
}

if ($act === 'save') {
    $vals = array();
    foreach (panel_defs() as $k => $d) {
        if (isset($_POST[$k])) $vals[$k] = param_int($k) === 1 ? '1' : '0';
    }
    $langs = 0;
    foreach (panel_lang_defs() as $k => $t) $langs += isset($vals['lang_' . $k]) ? (int)$vals['lang_' . $k] : panel_get('lang_' . $k);
    if (!$langs) fail('至少須開啟一種系統語言');
    foreach ($vals as $k => $v) db_q('REPLACE INTO pm_meta (k, v) VALUES (?, ?)', array('panel_' . $k, $v));
    ok('保存成功');
}
fail('未知操作');
