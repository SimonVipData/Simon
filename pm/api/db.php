<?php
/** 數據庫管理 API（超級管理員）：備份、下載、刪除、恢復 */
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/backup.php';
$act = param('act', 'list');

if ($act === 'list') {
    api_guard('super', false);
    $rows = backup_list();
    json_out(array('total' => count($rows), 'rows' => $rows));
}

if ($act === 'auto_get') {
    api_guard('super', false);
    $c = autobk_cfg();
    $now = time();
    $last = autobk_last();
    $next = (int)$c['on'] ? autobk_next_slot($c, $now) : 0;
    json_out(array('ok' => true, 'cfg' => $c, 'last' => $last ? date('Y-m-d H:i', $last) : '', 'next' => $next ? date('Y-m-d H:i', $next) : ''));
}

if ($act === 'download') {
    api_guard('super', false);
    $path = backup_path(param('name'));
    if (!$path || !is_file($path)) {
        http_response_code(404);
        exit('備份文件不存在');
    }
    header('Content-Type: application/octet-stream');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: attachment; filename="' . basename($path) . '"');
    readfile($path);
    exit;
}

api_guard('super');
@set_time_limit(300);

try {
    if ($act === 'backup') {
        $name = backup_create();
        ok('備份成功：' . $name, array('name' => $name));
    }

    if ($act === 'auto_save') {
        $c = json_decode(param('cfg'), true);
        if (!is_array($c)) fail('設置格式錯誤');
        $on = !empty($c['on']) ? 1 : 0;
        $mode = isset($c['mode']) && in_array($c['mode'], array('week', 'month', 'every'), true) ? $c['mode'] : 'week';
        $ints = function ($v, $min, $max) {
            $out = array();
            foreach ((array)$v as $x) if (is_numeric($x) && (int)$x >= $min && (int)$x <= $max) $out[(int)$x] = (int)$x;
            sort($out);
            return array_values($out);
        };
        $wdays = $ints(isset($c['wdays']) ? $c['wdays'] : array(), 0, 6);
        $mdays = $ints(isset($c['mdays']) ? $c['mdays'] : array(), 1, 31);
        $time = isset($c['time']) && is_string($c['time']) && preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($c['time']), $m) ? sprintf('%02d:%02d', $m[1], $m[2]) : null;
        if ($mode !== 'every' && !$time) fail('請輸入正確的備份時間（時:分，如 02:30）');
        if ($on && $mode === 'week' && !$wdays) fail('請選擇每星期的哪幾天備份');
        if ($on && $mode === 'month' && !$mdays) fail('請選擇每月的哪幾號備份');
        $every = isset($c['every']) ? (int)$c['every'] : 0;
        $unit = isset($c['unit']) && $c['unit'] === 'hour' ? 'hour' : 'day';
        if ($mode === 'every' && ($every < 1 || $every > ($unit === 'hour' ? 720 : 365))) fail('請輸入正確的備份間隔（1–' . ($unit === 'hour' ? '720 小時' : '365 天') . '）');
        $keep = isset($c['keep']) ? (int)$c['keep'] : 30;
        if ($keep < 0 || $keep > 1000) fail('保留份數須在 0–1000 之間（0 = 全部保留）');
        $old = autobk_cfg();
        $cfg = array('on' => $on, 'mode' => $mode, 'wdays' => $wdays ?: $old['wdays'], 'mdays' => $mdays ?: $old['mdays'], 'time' => $time ?: $old['time'],
            'every' => max(1, $every ?: (int)$old['every']), 'unit' => $unit, 'keep' => $keep, 'saved' => time());
        db_q("REPLACE INTO pm_user_pref (user_id, k, v, updated_at) VALUES (0, 'autobk', ?, ?)", array(json_encode($cfg), now()));
        ok($on ? '已開啟自動備份' : '已關閉自動備份（僅手動備份）');
    }

    if ($act === 'delete') {
        $path = backup_path(param('name'));
        if (!$path || !is_file($path)) fail('備份文件不存在');
        @unlink($path);
        ok('刪除成功');
    }

    if ($act === 'restore') {
        $uploaded = null;
        if (!empty($_FILES['file']) && !is_array($_FILES['file']['error']) && $_FILES['file']['error'] !== UPLOAD_ERR_NO_FILE) {
            $f = $_FILES['file'];
            if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) fail('備份文件上傳失敗（文件不能超過 50MB）');
            if (strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'sql') fail('請上傳 .sql 備份文件');
            $path = $uploaded = $f['tmp_name'];
        } else {
            $path = backup_path(param('name'));
            if (!$path || !is_file($path)) fail('備份文件不存在');
        }
        backup_validate($path);
        $safety = backup_create('恢復前自動備份');
        try {
            backup_exec($path);
            pm_migrate();
        } catch (Exception $e) {
            // 恢復失敗：回滾到恢復前的自動備份
            backup_exec(BACKUP_DIR . '/' . $safety);
            fail('恢復失敗，數據已還原到恢復前狀態');
        }
        ok('數據恢復成功（恢復前的數據已自動備份為 ' . $safety . '）');
    }
} catch (PmError $e) {
    fail($e->getMessage());
}
fail('未知操作');
