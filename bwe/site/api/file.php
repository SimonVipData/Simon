<?php
/** 通用附件下載（按所屬模塊校驗權限） */
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/modules.php';
require_once __DIR__ . '/../inc/files.php';
require_once __DIR__ . '/../inc/fileacl.php';
api_guard(false, false);
$me = current_user();
$f = db_row('SELECT * FROM pm_files WHERE id = ?', array(param_int('id')));
$allow = pm_file_allowed($f, $me);
$path = $f ? UPLOAD_DIR . '/' . $f['file_path'] : '';
if (!$allow || !preg_match('/^[0-9a-f_]+\.bin$/', $f['file_path']) || !is_file($path)) {
    http_response_code(404);
    exit('附件不存在');
}
file_send($path, $f['file_name']);
