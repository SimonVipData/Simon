<?php
/** 數據庫備份：生成、校驗、恢復；自動備份（按星期 / 每月 / 固定間隔，由用戶訪問或計劃任務觸發） */
require_once __DIR__ . '/install.php';

define('BACKUP_MAGIC', '-- PM-BACKUP v1');
define('BACKUP_NAME_RE', '/^pm_backup_\d{8}_\d{6}_[0-9a-f]{32}\.sql$/');

function backup_tables() {
    $names = array();
    foreach (pm_schema() as $sql) {
        if (preg_match('/CREATE TABLE IF NOT EXISTS `(pm_[a-z_]+)`/', $sql, $m)) $names[] = $m[1];
    }
    return $names;
}

function backup_path($name) {
    return preg_match(BACKUP_NAME_RE, $name) ? BACKUP_DIR . '/' . $name : null;
}

/** 生成備份文件（每行一條語句），返回文件名 */
function backup_create($tag = '') {
    if (!is_dir(BACKUP_DIR)) @mkdir(BACKUP_DIR, 0750, true);
    $name = 'pm_backup_' . date('Ymd_His') . '_' . bin2hex(random_bytes(16)) . '.sql';
    $fp = @fopen(BACKUP_DIR . '/' . $name, 'wb');
    if (!$fp) throw new PmError('無法寫入備份目錄，請檢查 backups 目錄權限');
    $pdo = db();
    fwrite($fp, BACKUP_MAGIC . "\n-- " . APP_NAME . " 數據庫備份" . ($tag !== '' ? "（{$tag}）" : '') . "\n-- time: " . now() . "\nSET NAMES utf8mb4;\n");
    foreach (backup_tables() as $t) {
        $create = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM);
        fwrite($fp, "DROP TABLE IF EXISTS `$t`;\n" . preg_replace('/\s*[\r\n]+\s*/', ' ', $create[1]) . ";\n");
        $st = $pdo->query("SELECT * FROM `$t`");
        $batch = array();
        $cols = null;
        while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            if ($cols === null) $cols = '`' . implode('`,`', array_keys($row)) . '`';
            $vals = array();
            foreach ($row as $v) $vals[] = $v === null ? 'NULL' : $pdo->quote((string)$v);
            $batch[] = '(' . implode(',', $vals) . ')';
            if (count($batch) >= 100) {
                fwrite($fp, "INSERT INTO `$t` ($cols) VALUES " . implode(',', $batch) . ";\n");
                $batch = array();
            }
        }
        if ($batch) fwrite($fp, "INSERT INTO `$t` ($cols) VALUES " . implode(',', $batch) . ";\n");
    }
    fclose($fp);
    return $name;
}

/** 校驗備份文件：僅允許本程序生成的格式與 pm_ 數據表；返回語句數 */
function backup_validate($path) {
    $fp = @fopen($path, 'rb');
    if (!$fp) throw new PmError('無法讀取備份文件');
    $tables = backup_tables();
    $first = rtrim((string)fgets($fp), "\r\n");
    if ($first !== BACKUP_MAGIC) {
        fclose($fp);
        throw new PmError('不是本程序生成的備份文件');
    }
    $n = 0;
    $created = array();
    while (($line = fgets($fp)) !== false) {
        $line = rtrim($line, "\r\n");
        if ($line === '' || strpos($line, '-- ') === 0) continue;
        if ($line === 'SET NAMES utf8mb4;') { $n++; continue; }
        if (!preg_match('/^(DROP TABLE IF EXISTS|CREATE TABLE|INSERT INTO) `(pm_[a-z_]+)`[ ;]/', $line, $m) || !in_array($m[2], $tables, true) || substr($line, -1) !== ';') {
            fclose($fp);
            throw new PmError('備份文件內容不合法，已拒絕恢復');
        }
        if ($m[1] === 'CREATE TABLE') $created[] = $m[2];
        $n++;
    }
    fclose($fp);
    // 舊版本備份可以只包含第一期的數據表，恢復後由 pm_migrate() 補齊
    $core = array('pm_roles', 'pm_users', 'pm_projects', 'pm_flows', 'pm_flow_steps', 'pm_docs', 'pm_doc_steps', 'pm_login_logs');
    if (array_diff($core, $created)) throw new PmError('備份文件不完整（缺少數據表），已拒絕恢復');
    return $n;
}

function backup_has_table($t) {
    return (bool)db_val('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', array($t));
}

function backup_norm($create) {
    return preg_replace(array('/\s*[\r\n]+\s*/', '/ AUTO_INCREMENT=\d+/'), array(' ', ''), $create);
}

/**
 * 恢復備份。結構與當前一致的表只做 DELETE + INSERT（單一事務、不做 DDL，
 * 在磁盤較慢的服務器上也能很快完成）；結構不同的表才重建。
 * 備份中沒有的表（舊版本備份）會被清空，之後由 pm_migrate() 補齊。
 */
function backup_exec($path) {
    $pdo = db();
    $fp = fopen($path, 'rb');
    $inBackup = array();
    $rebuilt = array();
    while (($line = fgets($fp)) !== false) {
        if (!preg_match('/^CREATE TABLE `(pm_[a-z_]+)`/', $line, $m)) continue;
        $t = $m[1];
        $inBackup[$t] = true;
        $sql = substr(rtrim($line, "\r\n"), 0, -1);
        if (backup_has_table($t)) {
            $cur = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM);
            if (backup_norm($cur[1]) === backup_norm($sql)) continue;
        }
        $pdo->exec("DROP TABLE IF EXISTS `$t`");
        $pdo->exec($sql);
        $rebuilt[$t] = true;
    }
    $pdo->beginTransaction();
    try {
        foreach (backup_tables() as $t) {
            if (isset($rebuilt[$t])) continue;
            if (isset($inBackup[$t]) || backup_has_table($t)) $pdo->exec("DELETE FROM `$t`");
        }
        rewind($fp);
        while (($line = fgets($fp)) !== false) {
            if (strpos($line, 'INSERT INTO `') === 0) $pdo->exec(substr(rtrim($line, "\r\n"), 0, -1));
        }
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        fclose($fp);
        throw $e;
    }
    fclose($fp);
}

/** 備份文件列表（新到舊） */
function backup_list() {
    $rows = array();
    foreach ((array)glob(BACKUP_DIR . '/pm_backup_*.sql') as $f) {
        $name = basename($f);
        if (!preg_match(BACKUP_NAME_RE, $name)) continue;
        $fp = fopen($f, 'rb');
        fgets($fp);
        $remark = preg_match('/（(.+)）/u', (string)fgets($fp), $m) ? $m[1] : '手動備份';
        fclose($fp);
        $rows[] = array('name' => $name, 'size' => filesize($f), 'time' => date('Y-m-d H:i:s', filemtime($f)), 'remark' => $remark);
    }
    usort($rows, function ($a, $b) { return strcmp($b['name'], $a['name']); });
    return $rows;
}

define('AUTOBK_TAG', '自動備份');

/** 自動備份設置：on 開關；mode = week 每星期 / month 每月 / every 固定間隔；keep 保留份數（0 = 全部保留） */
function autobk_cfg() {
    $v = db_val("SELECT v FROM pm_user_pref WHERE user_id = 0 AND k = 'autobk'");
    $c = $v ? json_decode($v, true) : null;
    $def = array('on' => 0, 'mode' => 'week', 'wdays' => array(1), 'mdays' => array(1), 'time' => '02:00', 'every' => 1, 'unit' => 'day', 'keep' => 30, 'saved' => 0);
    return is_array($c) ? array_merge($def, $c) : $def;
}

function autobk_last() {
    return (int)db_val("SELECT v FROM pm_meta WHERE k = 'autobk_last'");
}

/** 某天的備份時間點；每月模式下大於當月天數的日期按當月最後一天 */
function autobk_day_hits($c, $day) {
    list($h, $i) = array_map('intval', explode(':', $c['time']));
    $ts = mktime($h, $i, 0, (int)date('n', $day), (int)date('j', $day), (int)date('Y', $day));
    if ($c['mode'] === 'week') return in_array((int)date('w', $day), $c['wdays'], true) ? $ts : 0;
    $d = (int)date('j', $day);
    $last = (int)date('t', $day);
    foreach ($c['mdays'] as $m) if ($m === $d || ($d === $last && $m > $last)) return $ts;
    return 0;
}

/** 間隔秒數（every 模式） */
function autobk_interval($c) {
    return max(1, (int)$c['every']) * ($c['unit'] === 'hour' ? 3600 : 86400);
}

/** 最近一個已到的備份時間點（不晚於 $now）；every 模式返回上次執行 + 間隔 */
function autobk_prev_slot($c, $now) {
    if ($c['mode'] === 'every') return max(autobk_last(), (int)$c['saved']) + autobk_interval($c);
    $day = strtotime(date('Y-m-d', $now));
    for ($k = 0; $k <= 62; $k++) {
        $ts = autobk_day_hits($c, strtotime("-$k day", $day));
        if ($ts && $ts <= $now) return $ts;
    }
    return 0;
}

/** 下一次備份時間 */
function autobk_next_slot($c, $now) {
    if ($c['mode'] === 'every') return max(autobk_prev_slot($c, $now), $now);
    $day = strtotime(date('Y-m-d', $now));
    for ($k = 0; $k <= 62; $k++) {
        $ts = autobk_day_hits($c, strtotime("+$k day", $day));
        if ($ts && $ts > $now) return $ts;
    }
    return 0;
}

function autobk_due($now = null) {
    $now = $now === null ? time() : $now;
    $c = autobk_cfg();
    if (!(int)$c['on']) return false;
    $slot = autobk_prev_slot($c, $now);
    if ($c['mode'] === 'every') return $slot <= $now;
    return $slot > 0 && $slot > max(autobk_last(), (int)$c['saved']);
}

/** 到時間則執行自動備份並清理超出保留份數的舊自動備份；返回備份文件名或 null */
function autobk_run($now = null) {
    $now = $now === null ? time() : $now;
    if (!autobk_due($now)) return null;
    if (!(int)db_val("SELECT GET_LOCK('pm_autobk', 0)")) return null;
    try {
        if (!autobk_due($now)) return null;
        db_q("REPLACE INTO pm_meta (k, v) VALUES ('autobk_last', ?)", array((string)$now));
        @set_time_limit(300);
        $name = backup_create(AUTOBK_TAG);
        $keep = (int)autobk_cfg()['keep'];
        if ($keep > 0) {
            $n = 0;
            foreach (backup_list() as $r) {
                if ($r['remark'] !== AUTOBK_TAG) continue;
                if (++$n > $keep) @unlink(BACKUP_DIR . '/' . $r['name']);
            }
        }
        return $name;
    } finally {
        db_val("SELECT RELEASE_LOCK('pm_autobk')");
    }
}

/** 請求結束後檢查自動備份（先把響應發給瀏覽器，不影響頁面速度） */
function autobk_tick() {
    try {
        if (!autobk_due()) return;
    } catch (Exception $e) {
        return;
    }
    register_shutdown_function(function () {
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        try {
            autobk_run();
        } catch (Exception $e) {
            error_log('pm autobk: ' . $e->getMessage());
        }
    });
}
