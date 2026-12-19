<?php
/** 安全管理 - 當天簽到：用戶建立主題生成二維碼，非註冊人員掃碼簽到（signin.php）；主題創建人可修改記錄 */
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/files.php';
$act = param('act', 'list');
api_guard(false, !in_array($act, array('opts', 'list', 'recs', 'match', 'sign', 'export', 'print', 'qr', 'day_get'), true));
$me = current_user();
$uid = (int)$me['id'];
menu_guard('signin');

function si_name_sql($a) {
    return "COALESCE(NULLIF($a.real_name, ''), $a.username)";
}

function si_can_edit($t) {
    return is_admin() || (int)$t['user_id'] === (int)current_user()['id'];
}

function si_topic($id, $own = false) {
    $t = db_row('SELECT t.* FROM pm_signin_topics t WHERE t.id = ? AND ' . signin_scope_sql('t'), array((int)$id));
    if (!$t) throw new PmError('簽到主題不存在');
    if ($own && !si_can_edit($t)) throw new PmError('只有主題創建人可以修改');
    return $t;
}

function si_state($t) {
    $d = date('Y-m-d');
    if (!(int)$t['active']) return '已停用';
    if ($t['date_from'] && $d < $t['date_from']) return '未開始';
    if ($t['date_to'] && $d > $t['date_to']) return '已結束';
    return '簽到中';
}

function si_rec($id) {
    $r = db_row('SELECT s.*, t.user_id AS topic_user_id FROM pm_signins s JOIN pm_signin_topics t ON t.id = s.topic_id WHERE s.id = ? AND ' . signin_scope_sql('t'), array((int)$id));
    if (!$r) throw new PmError('簽到記錄不存在');
    return $r;
}

function si_rec_filter() {
    $where = array(signin_scope_sql('t'));
    $args = array();
    if (($tid = param_int('topic_id')) > 0) { $where[] = 's.topic_id = ?'; $args[] = $tid; }
    foreach (array('from' => '>=', 'to' => '<=') as $k => $op) {
        $d = date_or_null(param('date_' . $k));
        if ($d) { $where[] = "s.sign_date $op ?"; $args[] = $d; }
    }
    $kw = trim(param('keyword'));
    if ($kw !== '') {
        $where[] = '(s.name LIKE ? OR s.phone LIKE ? OR s.id_no LIKE ? OR s.safety_card_no LIKE ? OR s.company_name LIKE ?)';
        $args = array_merge($args, array_fill(0, 5, like_kw($kw)));
    }
    return array($where, $args);
}

function si_rec_rows($where, $args, $limit = null, $offset = 0, $img = false) {
    $sql = 'SELECT s.id, s.topic_id, s.sign_date, s.name, s.phone, s.id_no, s.safety_card_no, s.company_name, s.labor_id, s.remark, s.src, s.created_at, s.updated_at,
                   ' . ($img ? 's.sign_img' : "(s.sign_img IS NOT NULL AND s.sign_img <> '') AS has_sign") . ', t.title AS topic_title, t.user_id AS topic_user_id,
                   p.code AS project_code, p.name AS project_name, ' . si_name_sql('eu') . ' AS edit_user
            FROM pm_signins s JOIN pm_signin_topics t ON t.id = s.topic_id LEFT JOIN pm_projects p ON p.id = t.project_id LEFT JOIN pm_users eu ON eu.id = s.edit_user_id
            WHERE ' . implode(' AND ', $where) . ' ORDER BY s.sign_date DESC, s.id DESC';
    if ($limit !== null) $sql .= ' LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset;
    $rows = db_rows($sql, $args);
    foreach ($rows as &$r) {
        $r['src'] = (int)$r['src'];
        if (!$img) $r['has_sign'] = (int)$r['has_sign'];
        $r['can_edit'] = si_can_edit(array('user_id' => $r['topic_user_id']));
    }
    unset($r);
    return $rows;
}

function si_rec_data($topicId, $selfId) {
    $date = trim(param('sign_date'));
    if (!date_or_null($date)) fail('請填寫簽到日期');
    $name = trim(preg_replace('/\s+/u', ' ', param('name')));
    if ($name === '') fail('請填寫姓名');
    $d = array('sign_date' => $date, 'name' => mb_substr($name, 0, 60), 'phone' => mb_substr(trim(param('phone')), 0, 30), 'id_no' => mb_substr(param('id_no'), 0, 60), 'safety_card_no' => mb_substr(param('safety_card_no'), 0, 100),
        'company_name' => mb_substr(param('company_name'), 0, 255), 'remark' => mb_substr(param('remark'), 0, 500));
    if (db_val('SELECT id FROM pm_signins WHERE topic_id = ? AND sign_date = ? AND name = ? AND id_no = ? AND id <> ?', array($topicId, $date, $d['name'], $d['id_no'], (int)$selfId))) {
        fail($d['name'] . ' 在 ' . $date . ' 已有簽到記錄');
    }
    return $d;
}

if ($act === 'opts') {
    json_out(array('ok' => true, 'is_admin' => is_admin(), 'base' => signin_base_url(),
        'base_set' => (string)db_val("SELECT v FROM pm_meta WHERE k = 'signin_base'"),
        'projects' => db_rows('SELECT p.id, p.code, p.name FROM pm_projects p WHERE ' . project_scope_sql('p.id') . ' ORDER BY p.id'),
        'topics' => db_rows('SELECT t.id, t.title, t.user_id FROM pm_signin_topics t WHERE ' . signin_scope_sql('t') . ' ORDER BY t.id DESC LIMIT 500')));
}

if ($act === 'list') {
    list($limit, $offset) = page_args();
    $where = array(signin_scope_sql('t'));
    $args = array();
    if (($pid = param_int('project_id')) > 0) { $where[] = 't.project_id = ?'; $args[] = $pid; }
    if (param('scope') === 'mine') { $where[] = 't.user_id = ?'; $args[] = $uid; }
    $kw = trim(param('keyword'));
    if ($kw !== '') { $where[] = '(t.title LIKE ? OR t.location LIKE ? OR t.remark LIKE ?)'; $args = array_merge($args, array_fill(0, 3, like_kw($kw))); }
    $w = implode(' AND ', $where);
    $total = (int)db_val("SELECT COUNT(*) FROM pm_signin_topics t WHERE $w", $args);
    $rows = db_rows('SELECT t.*, p.code AS project_code, p.name AS project_name, ' . si_name_sql('u') . ' AS user_name,
                            (SELECT COUNT(*) FROM pm_signins s WHERE s.topic_id = t.id AND s.sign_date = ?) AS today_n,
                            (SELECT COUNT(*) FROM pm_signins s WHERE s.topic_id = t.id) AS total_n
                     FROM pm_signin_topics t LEFT JOIN pm_projects p ON p.id = t.project_id LEFT JOIN pm_users u ON u.id = t.user_id
                     WHERE ' . $w . ' ORDER BY t.id DESC LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset, array_merge(array(date('Y-m-d')), $args));
    $base = signin_base_url();
    foreach ($rows as &$r) {
        $r['url'] = $base . 'signin.php?t=' . $r['token'];
        $r['state'] = si_state($r);
        $r['active'] = (int)$r['active'];
        $r['can_edit'] = si_can_edit($r);
        $r['today_n'] = (int)$r['today_n'];
        $r['total_n'] = (int)$r['total_n'];
    }
    unset($r);
    json_out(array('total' => $total, 'rows' => $rows));
}

if ($act === 'topic_save') {
    $id = param_int('id');
    $title = trim(param('title'));
    if ($title === '') fail('請填寫簽到主題');
    $pid = param_int('project_id');
    if ($pid && (!db_val('SELECT 1 FROM pm_projects WHERE id = ?', array($pid)) || !can_see_project($pid))) fail('只能關聯自己所屬的工程');
    $from = date_or_null(param('date_from'));
    $to = date_or_null(param('date_to'));
    if ($from && $to && $to < $from) fail('結束日期不能早於開始日期');
    $data = array('title' => mb_substr($title, 0, 200), 'project_id' => $pid, 'location' => mb_substr(param('location'), 0, 200), 'remark' => mb_substr(param('remark'), 0, 5000),
        'date_from' => $from, 'date_to' => $to, 'active' => param('active', '1') === '0' ? 0 : 1, 'updated_at' => now());
    if ($id) {
        si_topic($id, true);
        db_update('pm_signin_topics', $data, $id);
        ok('保存成功', array('id' => $id));
    }
    $id = db_insert('pm_signin_topics', $data + array('token' => bin2hex(random_bytes(16)), 'user_id' => $uid, 'created_at' => now()));
    ok('簽到主題已建立，可以打開二維碼', array('id' => (int)$id));
}

if ($act === 'topic_delete') {
    $id = param_int('id');
    $t = si_topic($id, true);
    db_tx(function () use ($id) {
        foreach (db_rows('SELECT id FROM pm_signin_days WHERE topic_id = ?', array($id)) as $d) files_delete('signin_day', (int)$d['id']);
        db_q('DELETE FROM pm_signin_days WHERE topic_id = ?', array($id));
        db_q('DELETE FROM pm_signins WHERE topic_id = ?', array($id));
        db_q('DELETE FROM pm_signin_topics WHERE id = ?', array($id));
    });
    ok('已刪除簽到主題「' . $t['title'] . '」及其簽到記錄');
}

if ($act === 'base_save') {
    if (!is_admin()) fail('只有管理員可以設定', 403);
    $v = trim(param('base'));
    if ($v !== '' && !preg_match('#^https?://[^\s"\'<>]+$#i', $v)) fail('請填寫以 http:// 或 https:// 開頭的網址');
    db_q("REPLACE INTO pm_meta (k, v) VALUES ('signin_base', ?)", array(mb_substr($v, 0, 300)));
    ok('已保存');
}

if ($act === 'recs') {
    list($limit, $offset) = page_args();
    list($where, $args) = si_rec_filter();
    $total = (int)db_val('SELECT COUNT(*) FROM pm_signins s JOIN pm_signin_topics t ON t.id = s.topic_id WHERE ' . implode(' AND ', $where), $args);
    json_out(array('total' => $total, 'rows' => si_rec_rows($where, $args, $limit, $offset)));
}

if ($act === 'match') {
    $name = trim(preg_replace('/\s+/u', ' ', param('name')));
    $rows = $name === '' ? array() : db_rows('SELECT id, name, phone, id_no, safety_card_no, company_name, position FROM pm_labors WHERE name = ? ORDER BY id DESC LIMIT 10', array($name));
    json_out(array('ok' => true, 'rows' => $rows));
}

if ($act === 'rec_save') {
    $id = param_int('id');
    if ($id) {
        $r = si_rec($id);
        if (!si_can_edit(array('user_id' => $r['topic_user_id']))) fail('只有主題創建人可以修改簽到記錄');
        $d = si_rec_data((int)$r['topic_id'], $id);
        db_update('pm_signins', $d + array('edit_user_id' => $uid, 'updated_at' => now()), $id);
        ok('保存成功');
    }
    $t = si_topic(param_int('topic_id'), true);
    $d = si_rec_data((int)$t['id'], 0);
    db_insert('pm_signins', $d + array('topic_id' => (int)$t['id'], 'src' => 1, 'labor_id' => 0, 'ip' => client_ip(), 'edit_user_id' => $uid, 'created_at' => now()));
    ok('已補登記');
}

if ($act === 'rec_delete') {
    $ids = array_values(array_filter(array_map('intval', explode(',', param('ids')))));
    if (!$ids) fail('請選擇簽到記錄');
    foreach ($ids as $id) {
        $r = si_rec($id);
        if (!si_can_edit(array('user_id' => $r['topic_user_id']))) fail('只有主題創建人可以刪除簽到記錄');
    }
    db_q('DELETE FROM pm_signins WHERE id IN (' . implode(',', $ids) . ')');
    ok('刪除成功');
}

if ($act === 'sign') {
    $r = si_rec(param_int('id'));
    if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', (string)$r['sign_img'], $m)) { http_response_code(404); exit; }
    header('Content-Type: image/png');
    header('Cache-Control: private, max-age=3600');
    header('X-Content-Type-Options: nosniff');
    echo base64_decode($m[1]);
    exit;
}

/** 某主題某日的會議內容、相片和文件 */
function si_day($tid, $date) {
    $d = db_row('SELECT * FROM pm_signin_days WHERE topic_id = ? AND sign_date = ?', array((int)$tid, $date));
    $out = array('id' => $d ? (int)$d['id'] : 0, 'topic_id' => (int)$tid, 'sign_date' => $date, 'content' => $d ? (string)$d['content'] : '', 'files_photo' => array(), 'files_doc' => array(),
        'updated_at' => $d ? (string)($d['updated_at'] ?: $d['created_at']) : '');
    if ($d) {
        $m = files_map('signin_day', array((int)$d['id']));
        foreach (array('photo', 'doc') as $f) $out['files_' . $f] = isset($m[(int)$d['id']][$f]) ? $m[(int)$d['id']][$f] : array();
    }
    return $out;
}

if ($act === 'day_get') {
    $t = si_topic(param_int('topic_id'));
    $date = date_or_null(param('sign_date'));
    if (!$date) fail('請選擇日期');
    $d = si_day($t['id'], $date);
    $d['can_edit'] = si_can_edit($t);
    $d['topic_title'] = $t['title'];
    $d['dates'] = array_column(db_rows('SELECT sign_date FROM pm_signin_days WHERE topic_id = ? ORDER BY sign_date DESC LIMIT 60', array($t['id'])), 'sign_date');
    json_out(array('ok' => true, 'row' => $d));
}

if ($act === 'day_save') {
    $t = si_topic(param_int('topic_id'), true);
    $date = date_or_null(param('sign_date'));
    if (!$date) fail('請選擇日期');
    $photos = files_collect('f_photo');
    foreach ($photos as $f) if (!file_is_image($f['name'])) fail('簽到相片只能是 JPG、PNG 或 GIF 圖片');
    $docs = files_collect('f_doc');
    $content = mb_substr(param('content'), 0, 20000);
    db_tx(function () use ($t, $date, $photos, $docs, $content, $uid) {
        $id = (int)db_val('SELECT id FROM pm_signin_days WHERE topic_id = ? AND sign_date = ? FOR UPDATE', array($t['id'], $date));
        if ($id) {
            db_update('pm_signin_days', array('content' => $content, 'user_id' => $uid, 'updated_at' => now()), $id);
            $del = files_del_param();
            if ($del) {
                $del = array_map('intval', array_column(db_rows("SELECT id FROM pm_files WHERE module = 'signin_day' AND ref_id = ? AND id IN (" . implode(',', $del) . ')', array($id)), 'id'));
                if ($del) files_delete('signin_day', $id, $del);
            }
        } else {
            $id = db_insert('pm_signin_days', array('topic_id' => (int)$t['id'], 'sign_date' => $date, 'content' => $content, 'user_id' => $uid, 'created_at' => now()));
        }
        files_store($photos, 'signin_day', $id, 'photo', $uid);
        files_store($docs, 'signin_day', $id, 'doc', $uid);
    });
    ok('已保存 ' . $date . ' 的簽到資料');
}

if ($act === 'export') {
    list($where, $args) = si_rec_filter();
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header("Content-Disposition: attachment; filename=\"signin.xls\"; filename*=UTF-8''" . rawurlencode('當天簽到_' . date('YmdHi') . '.xls'));
    $heads = array('簽到日期', '簽到時間', '簽到主題', '關聯工程', '姓名', '電話', '證件編號', '職安卡編號', '所屬公司', '手寫簽名', '方式', '備註');
    echo "\xEF\xBB\xBF<html><head><meta http-equiv=\"Content-Type\" content=\"text/html; charset=utf-8\"/></head><body><table border=\"1\"><tr>";
    foreach ($heads as $x) echo '<th>' . h($x) . '</th>';
    echo '</tr>';
    foreach (si_rec_rows($where, $args) as $r) {
        $line = array($r['sign_date'], substr($r['created_at'], 11, 5), $r['topic_title'], trim($r['project_code'] . ' ' . $r['project_name']), $r['name'], $r['phone'], $r['id_no'], $r['safety_card_no'],
            $r['company_name'], $r['has_sign'] ? '已簽名' : '', $r['src'] ? '補登記' : '掃碼', $r['remark']);
        echo '<tr>';
        foreach ($line as $x) echo '<td style="mso-number-format:\'\\@\';">' . h($x) . '</td>';
        echo '</tr>';
    }
    echo '</table></body></html>';
    exit;
}

function si_page_head($title) {
    header('Content-Type: text/html; charset=utf-8');
    $lg = site_logo_url();
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"/><meta name="viewport" content="width=device-width,initial-scale=1"/><title>' . h($title) . '</title>
<style>
@page{size:A4;margin:12mm;}
body{font-family:"Microsoft JhengHei","PingFang TC",sans-serif;font-size:13px;color:#000;margin:0;}
.page{width:186mm;margin:0 auto;padding:6mm 0;}
.hd{text-align:center;margin-bottom:8px;}
.hd img{max-height:50px;max-width:200px;display:block;margin:0 auto 4px;}
.hd .site{font-size:14px;}
.hd h1{font-size:20px;margin:4px 0;letter-spacing:2px;}
table{width:100%;border-collapse:collapse;}
th,td{border:1px solid #000;padding:4px 5px;vertical-align:middle;text-align:left;}
th{background:#f2f2f2;white-space:nowrap;}
td.sg img{height:11mm;max-width:45mm;}
td.nw{white-space:nowrap;}
.info td,.info th{border:none;padding:2px 0;}
.tool{text-align:center;margin:10px;}
@media print{.tool{display:none;}}
</style></head><body><div class="tool"><button onclick="window.print()">打印 / 存為 PDF</button></div><div class="page"><div class="hd">'
        . ($lg ? '<img src="../' . h($lg) . '" alt=""/>' : '') . '<div class="site">' . h(site_name()) . '</div>';
}

if ($act === 'print') {
    $t = si_topic(param_int('topic_id'));
    list($where, $args) = si_rec_filter();
    $rows = array_reverse(si_rec_rows($where, $args, null, 0, true));
    $p = $t['project_id'] ? db_row('SELECT code, name FROM pm_projects WHERE id = ?', array($t['project_id'])) : null;
    $from = date_or_null(param('date_from'));
    $to = date_or_null(param('date_to'));
    $range = $from && $to && $from === $to ? $from : trim(($from ?: '') . ($from || $to ? ' ~ ' : '') . ($to ?: ''));
    si_page_head($t['title'] . ' 簽到表');
    echo '<h1>當天簽到表</h1></div><table class="info"><tr><th style="width:22mm;background:none;">簽到主題：</th><td>' . h($t['title']) . '</td><th style="width:22mm;background:none;">簽到日期：</th><td>' . h($range ?: '全部') . '</td></tr>'
        . '<tr><th style="background:none;">關聯工程：</th><td>' . h($p ? trim($p['code'] . ' ' . $p['name']) : '') . '</td><th style="background:none;">地點：</th><td>' . h($t['location']) . '</td></tr></table><br/>';
    echo '<table><tr><th style="width:9mm;">序號</th><th style="width:20mm;">日期</th><th style="width:11mm;">時間</th><th>姓名</th><th>電話</th><th>證件編號</th><th>職安卡編號</th><th style="min-width:30mm;">所屬公司</th><th style="width:40mm;">手寫簽名</th></tr>';
    $i = 0;
    foreach ($rows as $r) {
        $sg = preg_match('#^data:image/png;base64,[A-Za-z0-9+/=]+$#', (string)$r['sign_img']) ? '<img src="' . h($r['sign_img']) . '" alt=""/>' : ($r['src'] ? '補登記' : '');
        echo '<tr><td class="nw">' . (++$i) . '</td><td class="nw">' . h($r['sign_date']) . '</td><td class="nw">' . h(substr($r['created_at'], 11, 5)) . '</td><td class="nw">' . h($r['name']) . '</td><td class="nw">' . h($r['phone']) . '</td><td class="nw">' . h($r['id_no']) . '</td><td class="nw">'
            . h($r['safety_card_no']) . '</td><td>' . h($r['company_name']) . '</td><td class="sg">' . $sg . '</td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="9" style="text-align:center;color:#888;">沒有簽到記錄</td></tr>';
    echo '</table><p>共 ' . $i . ' 人　　打印時間：' . h(now()) . '</p>';
    $days = db_rows('SELECT id, sign_date, content FROM pm_signin_days WHERE topic_id = ?' . ($from ? ' AND sign_date >= ?' : '') . ($to ? ' AND sign_date <= ?' : '') . ' ORDER BY sign_date',
        array_values(array_filter(array((int)$t['id'], $from, $to))));
    $fm = files_map('signin_day', array_map('intval', array_column($days, 'id')));
    foreach ($days as $d) {
        $ph = isset($fm[(int)$d['id']]['photo']) ? $fm[(int)$d['id']]['photo'] : array();
        $dc = isset($fm[(int)$d['id']]['doc']) ? $fm[(int)$d['id']]['doc'] : array();
        if (trim((string)$d['content']) === '' && !$ph && !$dc) continue;
        echo '<table style="margin-top:8px;"><tr><th colspan="2" style="text-align:center;">' . h($d['sign_date']) . ' 會議內容 / 簽到相片 / 文件</th></tr>';
        if (trim((string)$d['content']) !== '') echo '<tr><th style="width:22mm;">會議內容</th><td>' . nl2br(h($d['content'])) . '</td></tr>';
        if ($ph) {
            echo '<tr><th>簽到相片</th><td>';
            foreach ($ph as $f) echo '<img src="file.php?id=' . (int)$f['id'] . '" style="max-width:58mm;max-height:45mm;margin:2px;border:1px solid #999;" alt=""/>';
            echo '</td></tr>';
        }
        if ($dc) echo '<tr><th>文件</th><td>' . implode('、', array_map(function ($f) { return h($f['name']); }, $dc)) . '</td></tr>';
        echo '</table>';
    }
    echo '</div></body></html>';
    exit;
}

if ($act === 'qr') {
    $t = si_topic(param_int('topic_id'));
    $p = $t['project_id'] ? db_row('SELECT code, name FROM pm_projects WHERE id = ?', array($t['project_id'])) : null;
    $url = signin_base_url() . 'signin.php?t=' . $t['token'];
    si_page_head($t['title'] . ' 簽到二維碼');
    $range = trim(($t['date_from'] ?: '') . ($t['date_from'] || $t['date_to'] ? ' ~ ' : '') . ($t['date_to'] ?: ''));
    echo '<h1 style="font-size:28px;margin-top:10mm;">當天簽到 Daily Sign-in</h1></div><div style="text-align:center;font-size:20px;line-height:1.7;">'
        . '<div style="font-size:24px;font-weight:bold;">' . h($t['title']) . '</div>'
        . ($p ? '<div>' . h(trim($p['code'] . ' ' . $p['name'])) . '</div>' : '') . ($t['location'] !== '' ? '<div>地點：' . h($t['location']) . '</div>' : '')
        . ($range !== '' ? '<div>有效日期：' . h($range) . '</div>' : '')
        . '<div id="qr" style="margin:8mm auto 4mm;"></div><div style="font-size:22px;">請用手機掃描二維碼簽到<br/>Scan the QR code with your phone to sign in</div>'
        . '<div style="font-size:12px;color:#555;margin-top:6mm;word-break:break-all;">' . h($url) . '</div></div></div>'
        . '<script src="../resource/js/qrcode.js"></script><script>var q=qrcode(0,"M");q.addData(' . js_json($url) . ');q.make();document.getElementById("qr").innerHTML=q.createImgTag(10,16);</script></body></html>';
    exit;
}
fail('未知操作');
