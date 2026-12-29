<?php
/** 人臉打卡：管理員登記人像；當前用戶一對一核身；成功與失敗均保存抓拍及稽核記錄 */
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/files.php';

$act = param('act', 'opts');
$readOnly = in_array($act, array('opts', 'list', 'export', 'users'), true);
api_guard(false, !$readOnly);
menu_guard('face');
$me = current_user();
$uid = (int)$me['id'];

function face_cfg() {
    $threshold = db_val("SELECT v FROM pm_meta WHERE k = 'face_threshold'");
    $threshold = $threshold === null || !is_numeric($threshold) ? 80.0 : (float)$threshold;
    $threshold = max(50.0, min(99.0, $threshold));
    $live = db_val("SELECT v FROM pm_meta WHERE k = 'face_liveness'");
    return array('threshold' => $threshold, 'liveness' => $live === null ? 1 : ((int)$live ? 1 : 0));
}

function face_profile($userId) {
    return db_row("SELECT p.*, f.id AS file_id, f.file_name, f.file_path FROM pm_face_profiles p
                   JOIN pm_files f ON f.id = p.file_id AND f.module = 'face_profile' AND f.ref_id = p.user_id
                   WHERE p.user_id = ?", array((int)$userId));
}

function face_target($id) {
    $u = db_row('SELECT u.id, u.username, u.real_name, u.status, r.type AS role_type FROM pm_users u LEFT JOIN pm_roles r ON r.id = u.role_id WHERE u.id = ?', array((int)$id));
    if (!$u) throw new PmError('用戶不存在');
    if ($u['role_type'] === 'super' && !is_super()) throw new PmError('只有超級管理員才能維護超級管理員的人像');
    return $u;
}

function face_descriptor($raw) {
    $a = json_decode((string)$raw, true);
    if (!is_array($a) || count($a) !== 128) return null;
    $out = array();
    foreach ($a as $v) {
        if (!is_numeric($v)) return null;
        $v = (float)$v;
        if (!is_finite($v) || abs($v) > 100) return null;
        $out[] = $v;
    }
    return $out;
}

/** 距離 0 為完全相同；距離 2 以上為 0%。默認 80% 對應特徵距離 0.40。 */
function face_similarity($a, $b) {
    if (!$a || !$b || count($a) !== 128 || count($b) !== 128) return null;
    $sum = 0.0;
    for ($i = 0; $i < 128; $i++) {
        $d = $a[$i] - $b[$i];
        $sum += $d * $d;
    }
    $distance = sqrt($sum);
    return round(max(0.0, min(100.0, 100.0 * (1.0 - $distance / 2.0))), 2);
}

function face_clock_type_text($type) {
    return $type === 'in' ? '上班打卡' : ($type === 'out' ? '落班打卡' : '未分類');
}

function face_work_text($seconds) {
    if ($seconds === null || $seconds === '') return '';
    $seconds = max(0, (int)$seconds);
    return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
}

/** 當天成功打卡狀態；日期以網站澳門時區為準。 */
function face_daily_status($userId, $date = null, $forUpdate = false) {
    $date = $date ?: date('Y-m-d');
    $suffix = $forUpdate ? ' FOR UPDATE' : '';
    $in = db_row("SELECT id, created_at FROM pm_face_logs WHERE user_id = ? AND result = 'pass' AND clock_type = 'in' AND DATE(created_at) = ? ORDER BY id DESC LIMIT 1" . $suffix, array((int)$userId, $date));
    $out = db_row("SELECT id, created_at FROM pm_face_logs WHERE user_id = ? AND result = 'pass' AND clock_type = 'out' AND DATE(created_at) = ? ORDER BY id DESC LIMIT 1" . $suffix, array((int)$userId, $date));
    $state = !$in ? 'need_in' : ($out ? 'done' : 'need_out');
    $text = $state === 'need_in' ? '今天尚未上班打卡' : ($state === 'need_out' ? '已完成上班打卡，請進行落班打卡' : '今天已完成上班及落班打卡');
    return array('date' => $date, 'state' => $state, 'can_in' => !$in, 'can_out' => $in && !$out,
        'text' => $text, 'in_log_id' => $in ? (int)$in['id'] : null, 'out_log_id' => $out ? (int)$out['id'] : null,
        'in_at' => $in ? $in['created_at'] : null, 'out_at' => $out ? $out['created_at'] : null);
}

function face_capture() {
    $data = param('snapshot');
    if ($data === '') return null;
    if (strlen($data) > 3000000 || !preg_match('#^data:image/(jpeg|png);base64,([A-Za-z0-9+/=]+)$#', $data, $m)) throw new PmError('抓拍相片格式不正確');
    $bytes = base64_decode($m[2], true);
    if ($bytes === false || strlen($bytes) < 100 || strlen($bytes) > 2097152) throw new PmError('抓拍相片不能超過 2MB');
    $info = @getimagesizefromstring($bytes);
    if (!$info || !isset($info[0], $info[1]) || $info[0] < 32 || $info[1] < 32 || $info[0] * $info[1] > 20000000) throw new PmError('抓拍相片內容不正確');
    $mime = $m[1] === 'png' ? 'image/png' : 'image/jpeg';
    if (!isset($info['mime']) || $info['mime'] !== $mime) throw new PmError('抓拍相片格式與內容不符');
    return array('bytes' => $bytes, 'ext' => $m[1] === 'png' ? 'png' : 'jpg');
}

function face_capture_store($logId, $capture, $operatorId) {
    if (!$capture) return 0;
    if (!is_dir(UPLOAD_DIR) && !@mkdir(UPLOAD_DIR, 0750, true)) throw new PmError('無法建立抓拍保存目錄');
    $stored = date('Ym') . '_' . bin2hex(random_bytes(16)) . '.bin';
    $path = UPLOAD_DIR . '/' . $stored;
    if (file_put_contents($path, $capture['bytes'], LOCK_EX) !== strlen($capture['bytes'])) throw new PmError('抓拍相片保存失敗');
    @chmod($path, 0640);
    try {
        return db_insert('pm_files', array('module' => 'face_log', 'ref_id' => (int)$logId, 'field' => 'capture',
            'file_name' => 'face_' . date('YmdHis') . '_' . $logId . '.' . $capture['ext'], 'file_path' => $stored,
            'file_size' => strlen($capture['bytes']), 'user_id' => (int)$operatorId, 'created_at' => now()));
    } catch (Exception $e) {
        @unlink($path);
        throw $e;
    }
}

function face_filters(&$where, &$args, $uid, $admin) {
    $where = array('1=1');
    $args = array();
    if (!$admin) { $where[] = 'l.user_id = ?'; $args[] = $uid; }
    foreach (array('from' => '>=', 'to' => '<=') as $k => $op) {
        $d = date_or_null(param('date_' . $k));
        if ($d) { $where[] = "DATE(l.created_at) $op ?"; $args[] = $d; }
    }
    if (param('result') === 'pass' || param('result') === 'fail') { $where[] = 'l.result = ?'; $args[] = param('result'); }
    if (param('clock_type') === 'in' || param('clock_type') === 'out') { $where[] = 'l.clock_type = ?'; $args[] = param('clock_type'); }
    $kw = param('keyword');
    if ($kw !== '') {
        $where[] = '(l.username LIKE ? OR l.real_name LIKE ? OR l.reason LIKE ?)';
        $like = like_kw($kw);
        array_push($args, $like, $like, $like);
    }
}

if ($act === 'opts') {
    $p = face_profile($uid);
    json_out(array('ok' => true, 'is_admin' => is_admin(), 'user' => array('id' => $uid, 'username' => $me['username'], 'real_name' => $me['real_name']),
        'config' => face_cfg(), 'daily' => face_daily_status($uid),
        'profile' => $p ? array('file_id' => (int)$p['file_id'], 'file_name' => $p['file_name'], 'updated_at' => $p['updated_at']) : null));
}

if ($act === 'list') {
    face_filters($where, $args, $uid, is_admin());
    list($limit, $offset) = page_args();
    $w = implode(' AND ', $where);
    $total = (int)db_val("SELECT COUNT(*) FROM pm_face_logs l WHERE $w", $args);
    $rows = db_rows("SELECT l.*, i.created_at AS in_created_at, f.id AS capture_id FROM pm_face_logs l
                     LEFT JOIN pm_face_logs i ON i.id = l.in_log_id
                     LEFT JOIN pm_files f ON f.module = 'face_log' AND f.ref_id = l.id AND f.field = 'capture'
                     WHERE $w ORDER BY l.id DESC LIMIT $limit OFFSET $offset", $args);
    foreach ($rows as &$r) {
        $r['similarity'] = $r['similarity'] === null ? null : (float)$r['similarity'];
        $r['liveness'] = (int)$r['liveness'];
        $r['live_pass'] = (int)$r['live_pass'];
        $r['capture_id'] = $r['capture_id'] ? (int)$r['capture_id'] : 0;
        $r['in_log_id'] = (int)$r['in_log_id'];
        $r['work_seconds'] = $r['work_seconds'] === null ? null : (int)$r['work_seconds'];
        $r['clock_type_text'] = face_clock_type_text($r['clock_type']);
        $r['work_text'] = face_work_text($r['work_seconds']);
    }
    unset($r);
    json_out(array('total' => $total, 'rows' => $rows));
}

if ($act === 'challenge') {
    if (!face_profile($uid)) fail('請先聯絡管理員登記您的人像相片');
    $actions = array(
        'mouth' => '請張口一次，然後閉口',
        'left' => '請按箭頭慢慢向左轉頭 ←，再轉回正面',
        'right' => '請按箭頭慢慢向右轉頭 →，再轉回正面',
    );
    $keys = array_keys($actions);
    $action = $keys[random_int(0, count($keys) - 1)];
    $token = bin2hex(random_bytes(16));
    $_SESSION['pm_face_challenge'] = array('token' => $token, 'action' => $action, 'time' => time(), 'used' => false);
    json_out(array('ok' => true, 'token' => $token, 'action' => $action, 'text' => $actions[$action], 'expires' => 120));
}

if ($act === 'clock') {
    $clockType = param('clock_type');
    if ($clockType !== 'in' && $clockType !== 'out') fail('請選擇上班打卡或落班打卡');
    $cfg = face_cfg();
    $profile = face_profile($uid);
    $descriptor = face_descriptor(param('descriptor'));
    $capture = face_capture();
    $livePassed = !$cfg['liveness'];
    $reasons = array();
    $clientReason = mb_substr(param('client_reason'), 0, 100);
    $challenge = isset($_SESSION['pm_face_challenge']) ? $_SESSION['pm_face_challenge'] : null;
    $token = param('challenge');

    if ($cfg['liveness']) {
        if ($token !== '' && $challenge && empty($challenge['used'])) {
            $_SESSION['pm_face_challenge']['used'] = true;
            $valid = hash_equals((string)$challenge['token'], $token) && time() - (int)$challenge['time'] <= 120;
            $live = json_decode(param('live'), true);
            $frames = is_array($live) && isset($live['frames']) ? (int)$live['frames'] : 0;
            $elapsed = is_array($live) && isset($live['elapsed']) ? (float)$live['elapsed'] : 0;
            $valid = $valid && is_array($live) && !empty($live['passed']) && !empty($live['action'])
                && hash_equals((string)$challenge['action'], (string)$live['action'])
                && $frames >= 8 && $elapsed >= 1.5 && $elapsed <= 120;
            $livePassed = $valid;
            if (!$valid) $reasons[] = '活體檢測未通過或已逾期';
        } elseif ($descriptor) {
            $reasons[] = '缺少有效的一次性活體挑戰';
        }
    }
    if (!$profile) $reasons[] = '尚未登記人像相片';
    if (!$descriptor) $reasons[] = $clientReason !== '' ? $clientReason : '未偵測到單一清晰人臉';

    $similarity = null;
    if ($profile && $descriptor) {
        $reference = face_descriptor($profile['descriptor']);
        $similarity = face_similarity($reference, $descriptor);
        if ($similarity === null) $reasons[] = '登記特徵不正確，請重新登記人像';
        elseif ($similarity < $cfg['threshold']) $reasons[] = '相似度低於 ' . rtrim(rtrim(number_format($cfg['threshold'], 1, '.', ''), '0'), '.') . '%';
    }
    $passed = $profile && $descriptor && $livePassed && $similarity !== null && $similarity >= $cfg['threshold'];
    if (!$passed && !$reasons) $reasons[] = '人臉核身失敗';
    $reason = mb_substr(implode('；', array_unique($reasons)), 0, 255);
    $created = now();
    $day = date('Y-m-d', strtotime($created));
    // 每位用戶一個伺服器端互斥鎖，避免雙擊或不同分頁同時通過每日順序檢查。
    $lockName = 'pm_face_daily_' . $uid;
    if (!(int)db_val('SELECT GET_LOCK(?, 10)', array($lockName))) fail('正在處理您另一個打卡請求，請稍後重試');
    try {
        $clock = db_tx(function () use ($uid, $me, $passed, $similarity, $cfg, $livePassed, &$reason, $capture, $created, $clockType, $day) {
            $daily = face_daily_status($uid, $day, true);
            if ($clockType === 'in' && !$daily['can_in']) {
                throw new PmError($daily['state'] === 'done' ? '今天已完成上班及落班打卡，不能重複打卡' : '今天已完成上班打卡，請落班打卡');
            }
            if ($clockType === 'out' && !$daily['can_out']) {
                throw new PmError($daily['state'] === 'done' ? '今天已完成上班及落班打卡，不能重複打卡' : '請先完成今天的上班打卡');
            }
            $inLogId = null;
            $workSeconds = null;
            $inCreatedAt = null;
            if ($passed && $clockType === 'out') {
                // 落班只配對當天的成功上班記錄；互斥鎖及唯一索引防止重複結算。
                $inLogId = (int)$daily['in_log_id'];
                $inCreatedAt = $daily['in_at'];
                $workSeconds = max(0, strtotime($created) - strtotime($inCreatedAt));
            }
            $id = db_insert('pm_face_logs', array('user_id' => $uid, 'username' => $me['username'], 'real_name' => $me['real_name'],
                'result' => $passed ? 'pass' : 'fail', 'clock_type' => $clockType, 'in_log_id' => $inLogId, 'work_seconds' => $workSeconds,
                'similarity' => $similarity, 'liveness' => (int)$cfg['liveness'], 'live_pass' => $livePassed ? 1 : 0,
                'reason' => $reason, 'ip' => client_ip(), 'user_agent' => mb_substr(isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '', 0, 255), 'created_at' => $created));
            face_capture_store($id, $capture, $uid);
            return array('log_id' => $id, 'in_log_id' => $inLogId, 'work_seconds' => $workSeconds, 'in_created_at' => $inCreatedAt,
                'daily' => face_daily_status($uid, $day, true));
        });
    } finally {
        db_val('SELECT RELEASE_LOCK(?)', array($lockName));
    }
    $typeText = face_clock_type_text($clockType);
    json_out(array('ok' => true, 'passed' => (bool)$passed, 'result' => $passed ? 'pass' : 'fail', 'clock_type' => $clockType, 'clock_type_text' => $typeText,
        'similarity' => $similarity, 'threshold' => $cfg['threshold'], 'liveness' => (int)$cfg['liveness'], 'live_pass' => (bool)$livePassed,
        'reason' => $reason, 'log_id' => $clock['log_id'], 'in_log_id' => $clock['in_log_id'], 'in_created_at' => $clock['in_created_at'],
        'work_seconds' => $clock['work_seconds'], 'work_text' => face_work_text($clock['work_seconds']), 'daily' => $clock['daily'],
        'created_at' => $created, 'msg' => $passed ? $typeText . '通過' : $typeText . '失敗'));
}

if ($act === 'export') {
    face_filters($where, $args, $uid, is_admin());
    $rows = db_rows("SELECT l.*, i.created_at AS in_created_at, (f.id IS NOT NULL) AS has_capture FROM pm_face_logs l
                     LEFT JOIN pm_face_logs i ON i.id = l.in_log_id
                     LEFT JOIN pm_files f ON f.module = 'face_log' AND f.ref_id = l.id AND f.field = 'capture'
                     WHERE " . implode(' AND ', $where) . ' ORDER BY l.id DESC', $args);
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header("Content-Disposition: attachment; filename=\"face_attendance.xls\"; filename*=UTF-8''" . rawurlencode('人臉打卡_' . date('YmdHi') . '.xls'));
    $heads = array('日期時間', '打卡類型', '帳號', '姓名', '結果', '上班時間', '工作時間', '相似度(%)', '活體檢測', '備註／失敗原因', '現場抓拍', 'IP');
    echo "\xEF\xBB\xBF<html><head><meta http-equiv=\"Content-Type\" content=\"text/html; charset=utf-8\"/></head><body><table border=\"1\"><tr>";
    foreach ($heads as $x) echo '<th>' . h($x) . '</th>';
    echo '</tr>';
    foreach ($rows as $r) {
        $line = array($r['created_at'], face_clock_type_text($r['clock_type']), $r['username'], $r['real_name'], $r['result'] === 'pass' ? '打卡通過' : '打卡失敗',
            $r['in_created_at'] ? $r['in_created_at'] : '', face_work_text($r['work_seconds']),
            $r['similarity'] === null ? '' : $r['similarity'], !$r['liveness'] ? '未啟用' : ($r['live_pass'] ? '通過' : '失敗'),
            $r['reason'], $r['has_capture'] ? '已保存' : '無', $r['ip']);
        echo '<tr>';
        foreach ($line as $x) echo '<td style="mso-number-format:\'\\@\';">' . h($x) . '</td>';
        echo '</tr>';
    }
    echo '</table></body></html>';
    exit;
}

// 以下僅 admin / xadmin 可用；用戶列表為 GET，其餘維護操作均須 CSRF
api_guard(true, $act !== 'users');

if ($act === 'users') {
    list($limit, $offset) = page_args();
    $where = array('1=1');
    $args = array();
    $kw = param('keyword');
    if ($kw !== '') {
        $where[] = '(u.username LIKE ? OR u.real_name LIKE ? OR u.company LIKE ?)';
        $like = like_kw($kw);
        array_push($args, $like, $like, $like);
    }
    if (param('enrolled') === '1') $where[] = 'fp.user_id IS NOT NULL';
    if (param('enrolled') === '0') $where[] = 'fp.user_id IS NULL';
    if (!is_super()) $where[] = "r.type <> 'super'";
    $w = implode(' AND ', $where);
    $total = (int)db_val("SELECT COUNT(*) FROM pm_users u LEFT JOIN pm_roles r ON r.id = u.role_id LEFT JOIN pm_face_profiles fp ON fp.user_id = u.id WHERE $w", $args);
    $rows = db_rows("SELECT u.id, u.username, u.real_name, u.company, u.status, r.name AS role_name, r.type AS role_type,
                            fp.file_id, fp.updated_at AS profile_at, f.file_name, f.file_size,
                            (SELECT COUNT(*) FROM pm_face_logs fl WHERE fl.user_id = u.id) AS log_count
                     FROM pm_users u LEFT JOIN pm_roles r ON r.id = u.role_id LEFT JOIN pm_face_profiles fp ON fp.user_id = u.id
                     LEFT JOIN pm_files f ON f.id = fp.file_id
                     WHERE $w ORDER BY u.id LIMIT $limit OFFSET $offset", $args);
    foreach ($rows as &$r) {
        $r['has_profile'] = $r['file_id'] ? 1 : 0;
        $r['file_id'] = (int)$r['file_id'];
        $r['log_count'] = (int)$r['log_count'];
    }
    unset($r);
    json_out(array('total' => $total, 'rows' => $rows));
}

if ($act === 'config_save') {
    $threshold = param('threshold');
    if (!is_numeric($threshold) || (float)$threshold < 50 || (float)$threshold > 99) fail('辨識靈敏度須為 50 至 99');
    $threshold = round((float)$threshold, 1);
    $liveness = param('liveness', '1') === '1' ? 1 : 0;
    db_q("REPLACE INTO pm_meta (k, v) VALUES ('face_threshold', ?), ('face_liveness', ?)", array((string)$threshold, (string)$liveness));
    ok('人臉打卡設置已保存', array('config' => face_cfg()));
}

if ($act === 'enroll') {
    $target = face_target(param_int('user_id'));
    $descriptor = face_descriptor(param('descriptor'));
    if (!$descriptor) fail('未能從相片建立有效人臉特徵；請使用單人、正面、清晰相片');
    $photos = files_collect('f_photo');
    if (count($photos) !== 1) fail('請選擇一張人像相片');
    $photo = $photos[0];
    if (!in_array(strtolower(pathinfo($photo['name'], PATHINFO_EXTENSION)), array('jpg', 'jpeg', 'png'), true)) fail('人像相片只支援 JPG 或 PNG');
    if ($photo['size'] > 8388608) fail('人像相片不能超過 8MB');
    $img = @getimagesize($photo['tmp']);
    if (!$img || !in_array($img['mime'], array('image/jpeg', 'image/png'), true) || $img[0] < 100 || $img[1] < 100) fail('人像相片內容不正確或尺寸太小');
    $old = face_profile($target['id']);
    $newId = db_tx(function () use ($photo, $target, $descriptor, $old, $uid) {
        files_store(array($photo), 'face_profile', (int)$target['id'], 'portrait', $uid);
        $fileId = (int)db_val("SELECT id FROM pm_files WHERE module = 'face_profile' AND ref_id = ? ORDER BY id DESC LIMIT 1", array($target['id']));
        if (!$fileId) throw new PmError('人像附件保存失敗');
        $data = array('file_id' => $fileId, 'descriptor' => json_encode($descriptor), 'updated_by' => $uid, 'updated_at' => now());
        if ($old) {
            db_q('UPDATE pm_face_profiles SET file_id = ?, descriptor = ?, updated_by = ?, updated_at = ? WHERE user_id = ?',
                array($data['file_id'], $data['descriptor'], $uid, $data['updated_at'], $target['id']));
        } else {
            db_insert('pm_face_profiles', $data + array('user_id' => (int)$target['id'], 'created_at' => now()));
        }
        return $fileId;
    });
    if ($old) {
        db_q("DELETE FROM pm_files WHERE id = ? AND module = 'face_profile'", array($old['file_id']));
        file_unlink($old['file_path']);
    }
    ok('已保存「' . user_label($target) . '」的人像及人臉特徵', array('user_id' => (int)$target['id'], 'file_id' => $newId));
}

if ($act === 'delete_log') {
    $id = param_int('id');
    if ($id <= 0) fail('請選擇要刪除的打卡記錄');
    $deleted = db_tx(function () use ($id) {
        $target = db_row('SELECT id, clock_type FROM pm_face_logs WHERE id = ? FOR UPDATE', array($id));
        if (!$target) throw new PmError('打卡記錄不存在或已被刪除');
        $ids = array($id);
        // 刪除已配對的上班記錄時，一併刪除其落班記錄，避免留下失去上班依據的工時。
        if ($target['clock_type'] === 'in') {
            foreach (db_rows('SELECT id FROM pm_face_logs WHERE in_log_id = ? FOR UPDATE', array($id)) as $paired) $ids[] = (int)$paired['id'];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $files = db_rows("SELECT id, file_path FROM pm_files WHERE module = 'face_log' AND ref_id IN ($marks)", $ids);
        db_q("DELETE FROM pm_files WHERE module = 'face_log' AND ref_id IN ($marks)", $ids);
        db_q("DELETE FROM pm_face_logs WHERE id IN ($marks)", $ids);
        return array('ids' => $ids, 'paths' => array_column($files, 'file_path'));
    });
    // 實體文件在資料庫交易成功後移除；即使文件已不存在，也不影響記錄刪除結果。
    foreach (array_unique($deleted['paths']) as $path) file_unlink($path);
    $count = count($deleted['ids']);
    ok($count > 1 ? '已刪除上班及配對落班記錄，並移除相關現場抓拍' : '已刪除打卡記錄及相關現場抓拍',
        array('deleted' => $count, 'deleted_ids' => $deleted['ids']));
}

if ($act === 'delete_profile') {
    $target = face_target(param_int('user_id'));
    if (!face_profile($target['id'])) fail('該用戶尚未登記人像');
    db_tx(function () use ($target) {
        db_q('DELETE FROM pm_face_profiles WHERE user_id = ?', array($target['id']));
        files_delete('face_profile', (int)$target['id']);
    });
    ok('已刪除「' . user_label($target) . '」的登記人像；歷史打卡記錄保留');
}

fail('未知操作');
