<?php
/** 控制面板：系統級開關（存於 pm_meta） */

/** 普通用戶可開關的菜單項：頁面名 => 菜單名 */
function panel_menu_defs() {
    return array(
        'project' => '工程信息', 'doc_mine' => '我的文件', 'doc_todo' => '待辦審批', 'doc_done' => '已辦審批', 'doc_all' => '全部文件',
        'office_remind' => '消息提醒', 'office_chat' => '即時溝通', 'office_mail' => '內部郵件', 'office_vote' => '投票',
        'note' => '記事本', 'todo' => '待辦事項', 'worklist' => '工作清單', 'work_calendar' => '工程日曆', 'customer' => '客戶管理',
        'material' => '材料管理', 'purchase' => '材料采購', 'sub' => '分包管理', 'labor' => '勞工管理', 'ledger' => '項目帳本', 'bq' => '工程量清單', 'quote' => '詢價報價', 'plan' => '施工計劃', 'equip' => '設備管理', 'quality' => '質量整改', 'maint' => '維保合約', 'drawing' => '查看圖紙', 'ai' => 'AI識庫', 'safety' => '安全整改', 'signin' => '當天簽到', 'face' => '人臉打卡',
        'appr_inquiry' => '詢價審批', 'appr_expense' => '費用審批', 'appr_matter' => '事項審批',
        'disk_personal' => '個人文件', 'disk_share' => '共享文件', 'disk_company' => '公司文件', 'forum' => '工程論壇',
        'weather' => '天氣預測', 'split' => '分屏',
    );
}

/** 系統語言：代碼 => 名稱 */
function panel_lang_defs() {
    return array('tc' => '繁體中文', 'sc' => '簡體中文', 'en' => 'English', 'pt' => 'Português');
}

/** 開關定義：鍵 => array(名稱, 默認值) */
function panel_defs() {
    $defs = array(
        'cal_own_only' => array('工程日曆默認只顯示自己創建的事件', 1),
        'doc_user_del' => array('普通用戶刪除報審記錄', 0),
        'doc_no_release' => array('審批文件編號釋放', 1),
    );
    foreach (panel_lang_defs() as $k => $t) $defs['lang_' . $k] = array($t, in_array($k, array('en', 'pt'), true) ? 0 : 1);
    foreach (panel_menu_defs() as $k => $t) $defs['menu_' . $k] = array($t, 1);
    return $defs;
}

function panel_get($k) {
    static $cache = null;
    if ($k === null) { $cache = null; return null; }
    if ($cache === null) {
        $cache = array();
        foreach (db_rows("SELECT k, v FROM pm_meta WHERE k LIKE 'panel\\_%'") as $r) $cache[substr($r['k'], 6)] = (int)$r['v'];
    }
    if (isset($cache[$k])) return $cache[$k];
    $defs = panel_defs();
    return isset($defs[$k]) ? (int)$defs[$k][1] : 0;
}

/** 工程日曆：普通用戶是否只能查看自己創建的事件（管理員不受限） */
function cal_own_only() {
    return !is_admin() && panel_get('cal_own_only') === 1;
}

/** 當前用戶能否刪除報審記錄（普通用戶需控制面板開啟） */
function doc_can_delete() {
    return is_admin() || panel_get('doc_user_del') === 1;
}

/** 上傳附件大小限制（MB）：用戶單獨設置優先，否則按控制面板默認；0 = 不限制 */
function upload_limit_mb($uid = null) {
    if ($uid === null) { $me = current_user(); $uid = $me ? (int)$me['id'] : 0; }
    $own = $uid ? db_val('SELECT upload_mb FROM pm_users WHERE id = ?', array((int)$uid)) : null;
    if ($own !== null && $own !== false) return max(0, (int)$own);
    return upload_default_mb();
}

function upload_default_mb() {
    $v = db_val("SELECT v FROM pm_meta WHERE k = 'upload_mb'");
    return $v === null || $v === false ? (int)(UPLOAD_MAX_SIZE / 1048576) : max(0, (int)$v);
}

/** 校驗上傳錯誤碼與大小 */
function upload_check($err, $size) {
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) throw new PmError('附件超過服務器允許的上傳大小（' . ini_get('upload_max_filesize') . '）');
    $mb = upload_limit_mb();
    if ($mb > 0 && $size > $mb * 1048576) throw new PmError('附件不能超過 ' . $mb . 'MB');
}

/** 用戶單獨設置的菜單開關：頁面名 => 1 / 0（未設置的項目跟隨全局開關） */
function user_menu_get($uid) {
    $out = array();
    foreach (db_rows('SELECT page, `on` FROM pm_user_menu WHERE user_id = ?', array((int)$uid)) as $r) $out[$r['page']] = (int)$r['on'];
    return $out;
}

/** 菜單項是否對當前用戶開放：用戶單獨設置優先，否則按全局開關（管理員不受限） */
function menu_on($page) {
    static $own = null;
    if (is_admin()) return true;
    $defs = panel_menu_defs();
    if (!isset($defs[$page])) return true;
    if ($own === null) $own = user_menu_get(current_user()['id']);
    return isset($own[$page]) ? $own[$page] === 1 : panel_get('menu_' . $page) === 1;
}

/** 頁面所屬的菜單項（詳情頁、子頁面歸屬到對應菜單） */
function menu_key_of_page($name) {
    $map = array('mail_view' => 'office_mail', 'vote_view' => 'office_vote', 'forum_thread' => 'forum',
        'customer_quote' => 'customer', 'sub_quote' => 'sub');
    return isset($map[$name]) ? $map[$name] : $name;
}

/** API 入口：菜單項被關閉時拒絕訪問 */
function menu_guard($page) {
    if (!menu_on($page)) fail('該功能已被管理員關閉');
}

/** 已啟用的系統語言 */
function lang_enabled() {
    $out = array();
    foreach (panel_lang_defs() as $k => $t) if (panel_get('lang_' . $k) === 1) $out[] = $k;
    return $out ? $out : array('tc');
}

/** 輸出前端語言配置（須在 pm.lang.js 之前） */
function lang_script() {
    return '<script type="text/javascript">var PM_LANGS = ' . json_encode(lang_enabled()) . ';</script>';
}

/** 項目文件封面頁眉圖片（pm_files：module=cover_header，ref_id=工程 ID，0 為默認）；工程未設置時用默認頁眉 */
function cover_header_file($pid) {
    $f = db_row("SELECT id, ref_id, file_name FROM pm_files WHERE module = 'cover_header' AND ref_id IN (?, 0) ORDER BY ref_id DESC, id DESC LIMIT 1", array((int)$pid));
    return $f ? $f : null;
}

/** 設備管理人（控制面板指定，可多人）：用戶 ID 列表 */
function equip_managers() {
    $v = (string)db_val("SELECT v FROM pm_meta WHERE k = 'equip_managers'");
    return array_values(array_unique(array_filter(array_map('intval', explode(',', $v)))));
}

function is_equip_mgr($uid = null) {
    if ($uid === null) { $me = current_user(); $uid = $me ? (int)$me['id'] : 0; }
    return $uid > 0 && in_array((int)$uid, equip_managers(), true);
}

/** 網站名稱、副標題、首頁 logo（控制面板設置，存於 pm_meta / pm_files；未設置時用默認） */
define('SITE_SUB_DEFAULT', '工程文件協作與審批平臺');
function site_cfg($reset = false) {
    static $c = null;
    if ($reset) $c = null;
    if ($c === null) {
        $c = array('site_name' => null, 'site_sub' => null, 'logo' => null);
        try {
            foreach (db_rows("SELECT k, v FROM pm_meta WHERE k IN ('site_name', 'site_sub')") as $r) $c[$r['k']] = (string)$r['v'];
            $c['logo'] = db_row("SELECT id, file_name, file_path FROM pm_files WHERE module = 'site_logo' AND ref_id = 0 ORDER BY id DESC LIMIT 1") ?: null;
        } catch (Exception $e) {
            // 首次安裝前數據表尚未建立
        }
    }
    return $c;
}

function site_name() {
    $c = site_cfg();
    return $c['site_name'] !== null && $c['site_name'] !== '' ? $c['site_name'] : APP_NAME;
}

function site_sub() {
    $c = site_cfg();
    return $c['site_sub'] !== null ? $c['site_sub'] : SITE_SUB_DEFAULT;
}

/** 手機主畫面圖標下的短名稱 */
function site_short_name() {
    return site_name() === APP_NAME ? '澳門工程管理' : site_name();
}

function site_copyright() {
    return 'Copyright © ' . site_name() . ' ' . date('Y');
}

function site_logo_url() {
    $c = site_cfg();
    return $c['logo'] ? 'logo.php?v=' . (int)$c['logo']['id'] : '';
}

/** 論壇貼子分享：管理員始終可以分享；普通用戶由控制面板按用戶開啟（默認關閉） */
function forum_can_share($uid = null) {
    if (is_admin()) return true;
    if ($uid === null) { $me = current_user(); $uid = $me ? (int)$me['id'] : 0; }
    return $uid > 0 && db_val("SELECT v FROM pm_user_pref WHERE user_id = ? AND k = 'forum_share'", array((int)$uid)) === '1';
}

/** 安全管理員（控制面板按項目指定）：角色 */
function safety_roles() {
    return array(1 => '安全主任', 2 => '安全督導員');
}

/** 用戶擔任安全管理員的項目 ID */
function safety_officer_pids($uid = null) {
    static $cache = array();
    if ($uid === null) { $me = current_user(); $uid = $me ? (int)$me['id'] : 0; }
    $uid = (int)$uid;
    if (!isset($cache[$uid])) $cache[$uid] = $uid ? array_map('intval', array_column(db_rows('SELECT project_id FROM pm_safety_officers WHERE user_id = ?', array($uid)), 'project_id')) : array();
    return $cache[$uid];
}

function is_safety_officer($pid, $uid = null) {
    return in_array((int)$pid, safety_officer_pids($uid), true);
}

/** 安全整改單可見範圍：管理員全部；其他用戶為所屬項目、擔任安全管理員的項目，以及指定自己整改的整改單 */
function safety_scope_sql($a) {
    if (is_admin()) return '1=1';
    $me = current_user();
    $uid = (int)$me['id'];
    $pids = array_values(array_unique(array_merge((array)my_project_ids(), safety_officer_pids($uid))));
    return '(' . ($pids ? "$a.project_id IN (" . implode(',', $pids) . ') OR ' : '') . "$a.assignee_id = $uid)";
}

/** 質量整改單可見範圍：管理員全部；其他用戶為所屬項目，以及自己創建或指定自己整改的整改單 */
function quality_scope_sql($a) {
    if (is_admin()) return '1=1';
    $me = current_user();
    $uid = (int)$me['id'];
    $pids = (array)my_project_ids();
    return '(' . ($pids ? "$a.project_id IN (" . implode(',', array_map('intval', $pids)) . ') OR ' : '') . "$a.assignee_id = $uid OR $a.issuer_id = $uid)";
}

/** 維保合約可見範圍：管理員全部；其他用戶為所屬工程的合約，以及自己創建的合約 */
function maint_scope_sql($a) {
    if (is_admin()) return '1=1';
    $me = current_user();
    $pids = (array)my_project_ids();
    return '(' . ($pids ? "($a.project_id > 0 AND $a.project_id IN (" . implode(',', array_map('intval', $pids)) . ')) OR ' : '') . "$a.user_id = " . (int)$me['id'] . ')';
}

/** 材料采購可見範圍：管理員全部；其他用戶為所屬工程的采購單，以及自己下單或負責采購的采購單 */
function purchase_scope_sql($a) {
    if (is_admin()) return '1=1';
    $uid = (int)current_user()['id'];
    $pids = (array)my_project_ids();
    return '(' . ($pids ? "$a.project_id IN (" . implode(',', array_map('intval', $pids)) . ') OR ' : '') . "$a.user_id = $uid OR $a.buyer_id = $uid)";
}

/** 維保合約到期前提醒天數（控制面板設置，默認 30 天） */
function maint_days() {
    $v = db_val("SELECT v FROM pm_meta WHERE k = 'maint_days'");
    return $v === null || $v === false || $v === '' ? 30 : max(0, (int)$v);
}

/** 當天簽到主題可見範圍：管理員全部；其他用戶為自己創建的主題，以及所屬工程的主題 */
function signin_scope_sql($a) {
    if (is_admin()) return '1=1';
    $me = current_user();
    $pids = (array)my_project_ids();
    return '(' . ($pids ? "($a.project_id > 0 AND $a.project_id IN (" . implode(',', array_map('intval', $pids)) . ')) OR ' : '') . "$a.user_id = " . (int)$me['id'] . ')';
}

/** 簽到二維碼使用的公開網址（手機須能訪問）：管理員可設定；未設定時內網 IP / localhost 訪問默認為 smopro.net */
function signin_base_url() {
    $v = (string)db_val("SELECT v FROM pm_meta WHERE k = 'signin_base'");
    if ($v !== '') return rtrim($v, '/') . '/';
    $dir = str_replace('\\', '/', dirname(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/'));
    $dir = rtrim(preg_replace('#/api$#', '', $dir), '/');
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
    if ($host === '' || preg_match('/^(localhost|127\.|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/', $host)) return 'https://smopro.net' . $dir . '/';
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') || isset($_SERVER['HTTP_CF_VISITOR']);
    return ($https ? 'https' : 'http') . '://' . $host . $dir . '/';
}

/** 證件號碼部分隱藏：保留前 2 位和後 2 位 */
function signin_mask($s) {
    $s = (string)$s;
    $n = mb_strlen($s);
    if ($n === 0) return '';
    if ($n <= 4) return mb_substr($s, 0, 1) . str_repeat('*', $n - 1);
    return mb_substr($s, 0, 2) . str_repeat('*', $n - 4) . mb_substr($s, -2);
}

