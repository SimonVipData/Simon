<?php
/** 首頁 logo（控制面板上傳）：登錄頁也要顯示，無需登錄 */
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/files.php';
$c = site_cfg();
$f = $c['logo'];
$path = $f ? UPLOAD_DIR . '/' . $f['file_path'] : '';
if (!$f || !preg_match('/^[0-9a-f_]+\.bin$/', $f['file_path']) || !is_file($path) || !file_is_image($f['file_name'])) {
    http_response_code(404);
    exit;
}
file_send($path, $f['file_name']);
