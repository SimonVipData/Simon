<?php
/** 計劃任務入口（僅命令行）：php cron.php —— 到時間則執行自動備份。可在寶塔「計劃任務」中每 5 分鐘執行一次（可選） */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/backup.php';
$name = autobk_run();
echo $name ? "backup: $name\n" : "not due\n";
