<?php
/** AI識庫：對網盤「公司文件」建立索引，檢索相關段落後交給 AI 回答；每個用戶保存自己的對話 */
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/ai.php';
$act = param('act', 'status');
api_guard(false, !in_array($act, array('status', 'chats', 'msgs', 'docs'), true));
$me = current_user();
$uid = (int)$me['id'];
menu_guard('ai');

function ai_chat_get($id, $uid) {
    $c = db_row('SELECT * FROM pm_ai_chats WHERE id = ? AND user_id = ?', array((int)$id, $uid));
    if (!$c) throw new PmError('對話不存在');
    return $c;
}

function ai_refs_out($refs) {
    $out = array();
    foreach ((array)$refs as $r) {
        $out[] = array('n' => (int)$r['n'], 'name' => (string)$r['name'], 'file_id' => (int)$r['file_id'],
            'pdf' => strtolower(pathinfo((string)$r['name'], PATHINFO_EXTENSION)) === 'pdf' ? 1 : 0);
    }
    return $out;
}

if ($act === 'status') {
    @set_time_limit(120);
    $sync = ai_sync(15);
    $c = ai_cfg();
    json_out(array('ok' => true, 'summary' => ai_summary(), 'pdf' => is_admin() ? $sync['pdf'] : array(), 'pdf_wait' => count($sync['pdf']),
        'more' => $sync['more'], 'admin' => is_admin() ? 1 : 0, 'ready' => $c['key'] !== '' ? 1 : 0));
}

if ($act === 'docs') {
    $rows = db_rows('SELECT id, disk_id, file_id, name, status, chars, msg, indexed_at FROM pm_ai_docs ORDER BY name, id');
    $files = ai_company_files();
    $have = array();
    foreach ($rows as $r) $have[(int)$r['disk_id']] = 1;
    foreach ($files as $did => $f) {
        if (!isset($have[$did])) $rows[] = array('id' => 0, 'disk_id' => $did, 'file_id' => (int)$f['file_id'], 'name' => $f['name'], 'status' => 0, 'chars' => 0, 'msg' => '', 'indexed_at' => null);
    }
    json_out(array('ok' => true, 'rows' => $rows));
}

if ($act === 'index_pdf') {
    if (!is_admin()) fail('只有管理員可以更新 PDF 索引', 403);
    @set_time_limit(120);
    $did = param_int('disk_id');
    $files = ai_company_files();
    if (!isset($files[$did]) || $files[$did]['kind'] !== 'pdf') fail('文件不存在');
    $f = $files[$did];
    if (param('sig') !== $f['sig']) fail('文件已更改，請刷新後重試');
    if (param('error') !== '') { ai_store($f, null, 4, mb_substr('PDF 讀取失敗：' . param('error'), 0, 200, 'UTF-8')); ok(''); }
    $text = ai_clean(param('text'));
    if (mb_strlen(preg_replace('/\s+/u', '', $text), 'UTF-8') < 20) ai_store($f, null, 2, '沒有讀到文字（可能是掃描件或圖片型 PDF）');
    else ai_store($f, $text);
    ok('');
}

if ($act === 'reindex') {
    if (!is_admin()) fail('只有管理員可以重建索引', 403);
    db_q("UPDATE pm_ai_docs SET sig = ''");
    ok('已開始重建索引');
}

if ($act === 'chats') {
    json_out(array('ok' => true, 'rows' => db_rows('SELECT id, title, created_at, updated_at FROM pm_ai_chats WHERE user_id = ? ORDER BY COALESCE(updated_at, created_at) DESC, id DESC LIMIT 200', array($uid))));
}

if ($act === 'msgs') {
    $c = ai_chat_get(param_int('chat_id'), $uid);
    $rows = db_rows('SELECT id, role, content, refs, created_at FROM pm_ai_msgs WHERE chat_id = ? ORDER BY id', array($c['id']));
    foreach ($rows as &$r) { $r['refs'] = ai_refs_out(json_decode((string)$r['refs'], true)); }
    unset($r);
    json_out(array('ok' => true, 'chat' => $c, 'rows' => $rows));
}

if ($act === 'chat_del') {
    $c = ai_chat_get(param_int('chat_id'), $uid);
    db_q('DELETE FROM pm_ai_msgs WHERE chat_id = ?', array($c['id']));
    db_q('DELETE FROM pm_ai_chats WHERE id = ?', array($c['id']));
    ok('已刪除對話');
}

if ($act === 'ask') {
    @set_time_limit(150);
    $q = trim(param('q'));
    if ($q === '') fail('請輸入問題');
    if (mb_strlen($q, 'UTF-8') > 2000) fail('問題太長，請不超過 2000 字');
    if ((int)db_val("SELECT COUNT(*) FROM pm_ai_msgs WHERE user_id = ? AND role = 'user' AND created_at >= ?", array($uid, date('Y-m-d H:i:s', time() - 600))) >= 30) {
        fail('提問太頻繁：每 10 分鐘最多 30 個問題，請稍後再試');
    }
    $chat = param_int('chat_id') ? ai_chat_get(param_int('chat_id'), $uid) : null;
    $hist = $chat ? db_rows('SELECT role, content FROM pm_ai_msgs WHERE chat_id = ? ORDER BY id DESC LIMIT 6', array($chat['id'])) : array();
    $hist = array_reverse($hist);
    $sq = $q;
    if (mb_strlen($q, 'UTF-8') < 12) {
        for ($i = count($hist) - 1; $i >= 0; $i--) if ($hist[$i]['role'] === 'user') { $sq = $hist[$i]['content'] . ' ' . $q; break; }
    }
    $hits = ai_search($sq);
    $ctx = array(); $refs = array();
    foreach ($hits as $i => $h) {
        $n = $i + 1;
        $ctx[] = '[' . $n . ']《' . $h['name'] . '》' . "\n" . $h['body'];
        $refs[] = array('n' => $n, 'name' => $h['name'], 'file_id' => $h['file_id']);
    }
    $sys = '你是「' . site_name() . '」的 AI識庫助手，根據公司內部文件（網盤「公司文件」）回答同事的問題。規則：'
        . "\n1. 只根據提供的「公司文件段落」回答，不要使用段落以外的知識編造公司規定、數據或結論。"
        . "\n2. 引用時在句末用 [編號] 標出來源段落，例如 [1]、[2]。"
        . "\n3. 如果段落中沒有答案，直接回答「公司文件中沒有找到相關內容」，可以建議用戶換個問法或查看哪類文件。"
        . "\n4. 用與用戶相同的語言回答（繁體中文、簡體中文或英文），條理清楚，必要時用列表或表格。"
        . "\n5. 用戶只是打招呼或問你能做什麼時，簡單說明你可以根據公司文件回答問題。";
    $messages = array(array('role' => 'system', 'content' => $sys));
    foreach ($hist as $hm) $messages[] = array('role' => $hm['role'] === 'assistant' ? 'assistant' : 'user', 'content' => mb_substr($hm['content'], 0, 1500, 'UTF-8'));
    $messages[] = array('role' => 'user', 'content' => '公司文件段落：' . "\n" . ($ctx ? implode("\n\n", $ctx) : '（沒有找到相關段落）') . "\n\n" . '問題：' . $q);
    $answer = ai_chat($messages);
    $cited = array();
    if (preg_match_all('/\[(\d{1,2})\]/', $answer, $m)) foreach ($m[1] as $n) $cited[(int)$n] = 1;
    $used = array();
    foreach ($refs as $r) if (isset($cited[$r['n']])) $used[] = $r;
    $now = now();
    if (!$chat) {
        $title = mb_substr(preg_replace('/\s+/u', ' ', $q), 0, 40, 'UTF-8');
        $chat = array('id' => db_insert('pm_ai_chats', array('user_id' => $uid, 'title' => $title, 'created_at' => $now, 'updated_at' => $now)), 'title' => $title);
    } else db_q('UPDATE pm_ai_chats SET updated_at = ? WHERE id = ?', array($now, $chat['id']));
    db_insert('pm_ai_msgs', array('chat_id' => $chat['id'], 'user_id' => $uid, 'role' => 'user', 'content' => $q, 'refs' => '', 'created_at' => $now));
    db_insert('pm_ai_msgs', array('chat_id' => $chat['id'], 'user_id' => $uid, 'role' => 'assistant', 'content' => $answer, 'refs' => json_encode($used, JSON_UNESCAPED_UNICODE), 'created_at' => $now));
    json_out(array('ok' => true, 'chat_id' => (int)$chat['id'], 'title' => $chat['title'], 'answer' => $answer, 'refs' => ai_refs_out($used), 'found' => count($hits)));
}
fail('未知操作');
