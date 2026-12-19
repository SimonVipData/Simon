<?php
/** AI識庫：API 設置、公司文件（網盤 space = company）文本提取、分段索引、檢索、調用 OpenAI 兼容接口（默認 DeepSeek） */

function ai_defaults() {
    return array('url' => 'https://api.deepseek.com', 'model' => 'deepseek-flash');
}

function ai_cfg() {
    $c = ai_defaults() + array('key' => '', 'track' => '');
    foreach (db_rows("SELECT k, v FROM pm_meta WHERE k IN ('ai_url', 'ai_model', 'ai_key', 'ai_track')") as $r) {
        if ((string)$r['v'] !== '') $c[substr($r['k'], 3)] = (string)$r['v'];
    }
    return $c;
}

function ai_mask($k) {
    $n = strlen($k);
    if (!$n) return '';
    return $n > 12 ? substr($k, 0, 5) . str_repeat('*', 8) . substr($k, -4) : str_repeat('*', $n);
}

/** 能在服務器提取文字的格式 / 瀏覽器提取（PDF）/ 不支持但列出提示 */
function ai_ext_kind($name) {
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (in_array($ext, array('docx', 'xlsx', 'pptx', 'txt', 'csv'), true)) return 'server';
    if ($ext === 'pdf') return 'pdf';
    if (in_array($ext, array('doc', 'xls', 'ppt'), true)) return 'old';
    return '';
}

/** 讀取 zip（docx / xlsx / pptx）中的指定文件，不依賴 ZipArchive 擴展 */
function ai_zip_read($path, $want) {
    $size = @filesize($path);
    if (!$size || $size > 60 * 1024 * 1024) return null;
    $data = @file_get_contents($path);
    if ($data === false) return null;
    $eocd = strrpos($data, "PK\x05\x06");
    if ($eocd === false || $eocd + 22 > strlen($data)) return null;
    $e = unpack('vdisk/vcdisk/ventries/vtotal/Vsize/Voffset', substr($data, $eocd + 4, 16));
    $p = $e['offset'];
    $out = array();
    for ($i = 0; $i < $e['total']; $i++) {
        if (substr($data, $p, 4) !== "PK\x01\x02") break;
        $h = unpack('vver/vneed/vflag/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/vxlen/vclen/vdisk/viattr/Veattr/Voff', substr($data, $p + 4, 42));
        $name = substr($data, $p + 46, $h['nlen']);
        $p += 46 + $h['nlen'] + $h['xlen'] + $h['clen'];
        if (!$want($name) || $h['usize'] > 80 * 1024 * 1024) continue;
        $lo = $h['off'];
        if (substr($data, $lo, 4) !== "PK\x03\x04") continue;
        $lh = unpack('vnlen/vxlen', substr($data, $lo + 26, 4));
        $raw = substr($data, $lo + 30 + $lh['nlen'] + $lh['xlen'], $h['csize']);
        if ($h['method'] === 0) $c = $raw;
        elseif ($h['method'] === 8) $c = @gzinflate($raw);
        else continue;
        if ($c !== false) $out[$name] = $c;
    }
    return $out;
}

function ai_xml_text($xml) {
    return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function ai_natsort_keys($arr) {
    $k = array_keys($arr);
    natsort($k);
    return array_values($k);
}

/** 服務器提取文字：返回字符串；格式錯誤返回 null */
function ai_extract($path, $name) {
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if ($ext === 'txt' || $ext === 'csv') {
        $s = @file_get_contents($path, false, null, 0, 20 * 1024 * 1024);
        if ($s === false) return null;
        if (substr($s, 0, 3) === "\xEF\xBB\xBF") $s = substr($s, 3);
        if (!mb_check_encoding($s, 'UTF-8')) {
            $enc = mb_detect_encoding($s, array('BIG-5', 'CP936'), true);
            $s = mb_convert_encoding($s, 'UTF-8', $enc ? $enc : 'BIG-5');
        }
        return $ext === 'csv' ? str_replace(',', "\t", $s) : $s;
    }
    if ($ext === 'docx') {
        $z = ai_zip_read($path, function ($n) { return $n === 'word/document.xml'; });
        if (!$z || !isset($z['word/document.xml'])) return null;
        $x = $z['word/document.xml'];
        $x = preg_replace(array('#</w:p>#', '#<w:tab/>#', '#<w:br[^>]*/>#', '#</w:tc>#'), array("\n", "\t", "\n", "\t"), $x);
        return ai_xml_text($x);
    }
    if ($ext === 'pptx') {
        $z = ai_zip_read($path, function ($n) { return (bool)preg_match('#^ppt/slides/slide\d+\.xml$#', $n); });
        if (!$z) return $z === null ? null : '';
        $out = array();
        foreach (ai_natsort_keys($z) as $i => $k) {
            $x = preg_replace('#</a:p>#', "\n", $z[$k]);
            preg_match_all('#<a:t>(.*?)</a:t>|\n#s', $x, $m);
            $t = '';
            foreach ($m[0] as $j => $all) $t .= $all === "\n" ? "\n" : ai_xml_text($m[1][$j]);
            $out[] = '【第 ' . ($i + 1) . ' 張幻燈片】' . "\n" . trim($t);
        }
        return implode("\n\n", $out);
    }
    if ($ext === 'xlsx') {
        $z = ai_zip_read($path, function ($n) { return $n === 'xl/sharedStrings.xml' || $n === 'xl/workbook.xml' || (bool)preg_match('#^xl/worksheets/sheet\d+\.xml$#', $n); });
        if (!$z) return $z === null ? null : '';
        $ss = array();
        if (isset($z['xl/sharedStrings.xml'])) {
            preg_match_all('#<si>(.*?)</si>#s', $z['xl/sharedStrings.xml'], $m);
            foreach ($m[1] as $v) $ss[] = ai_xml_text(preg_replace('#<rPh.*?</rPh>#s', '', $v));
        }
        $names = array();
        if (isset($z['xl/workbook.xml'])) {
            preg_match_all('#<sheet [^>]*name="([^"]*)"#', $z['xl/workbook.xml'], $m);
            foreach ($m[1] as $v) $names[] = html_entity_decode($v, ENT_QUOTES | ENT_XML1, 'UTF-8');
        }
        $out = array();
        $sheets = array_values(array_filter(ai_natsort_keys($z), function ($k) { return strpos($k, 'xl/worksheets/') === 0; }));
        foreach ($sheets as $i => $k) {
            $rows = array();
            preg_match_all('#<row[^>]*>(.*?)</row>#s', $z[$k], $rm);
            foreach ($rm[1] as $row) {
                preg_match_all('#<c ([^>]*?)(?:/>|>(.*?)</c>)#s', $row, $cm);
                $cells = array();
                foreach ($cm[1] as $j => $attr) {
                    $body = isset($cm[2][$j]) ? $cm[2][$j] : '';
                    if (preg_match('#t="s"#', $attr)) { $v = preg_match('#<v>(\d+)</v>#', $body, $vm) && isset($ss[(int)$vm[1]]) ? $ss[(int)$vm[1]] : ''; }
                    elseif (preg_match('#t="inlineStr"#', $attr)) $v = ai_xml_text($body);
                    else $v = preg_match('#<v>(.*?)</v>#s', $body, $vm) ? ai_xml_text($vm[1]) : '';
                    $v = trim($v);
                    if ($v !== '') $cells[] = $v;
                }
                if ($cells) $rows[] = implode("\t", $cells);
                if (count($rows) >= 30000) break;
            }
            if ($rows) $out[] = '【工作表：' . (isset($names[$i]) ? $names[$i] : ($i + 1)) . '】' . "\n" . implode("\n", $rows);
        }
        return implode("\n\n", $out);
    }
    return null;
}

function ai_clean($s) {
    $s = str_replace(array("\r\n", "\r", "\xC2\xA0", "\xE3\x80\x80"), array("\n", "\n", ' ', ' '), (string)$s);
    $s = preg_replace('/[ \t]{3,}/u', '  ', $s);
    $s = preg_replace("/\n{3,}/", "\n\n", $s);
    $s = trim((string)$s);
    return mb_substr($s, 0, 1500000, 'UTF-8');
}

/** 分段：約 700 字一段，段落過長時硬切並重疊 100 字 */
function ai_chunks($text) {
    $out = array();
    $buf = '';
    foreach (preg_split("/\n/", $text) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        while (mb_strlen($line, 'UTF-8') > 700) {
            if ($buf !== '') { $out[] = $buf; $buf = ''; }
            $out[] = mb_substr($line, 0, 700, 'UTF-8');
            $line = mb_substr($line, 600, null, 'UTF-8');
        }
        if ($buf !== '' && mb_strlen($buf, 'UTF-8') + mb_strlen($line, 'UTF-8') > 700) { $out[] = $buf; $buf = ''; }
        $buf .= ($buf === '' ? '' : "\n") . $line;
    }
    if ($buf !== '') $out[] = $buf;
    return $out;
}

/** 寫入索引：$text 為 null 時只記錄狀態（status 2 無文字 / 3 不支持 / 4 失敗） */
function ai_store($f, $text, $status = 1, $msg = '') {
    db_tx(function () use ($f, $text, $status, $msg) {
        $doc = db_row('SELECT id FROM pm_ai_docs WHERE disk_id = ?', array((int)$f['disk_id']));
        $row = array('file_id' => (int)$f['file_id'], 'name' => mb_substr($f['name'], 0, 250, 'UTF-8'), 'sig' => $f['sig'], 'status' => $status, 'msg' => $msg, 'indexed_at' => now(), 'chars' => 0);
        if ($doc) { $id = (int)$doc['id']; db_update('pm_ai_docs', $row, $id); db_q('DELETE FROM pm_ai_chunks WHERE doc_id = ?', array($id)); }
        else $id = (int)db_insert('pm_ai_docs', $row + array('disk_id' => (int)$f['disk_id']));
        if ($text === null || $status !== 1) return;
        $chunks = ai_chunks($text);
        foreach (array_chunk($chunks, 100, true) as $part) {
            $sql = array(); $args = array();
            foreach ($part as $i => $c) { $sql[] = '(?, ?, ?)'; array_push($args, $id, $i, $c); }
            db_q('INSERT INTO pm_ai_chunks (doc_id, seq, body) VALUES ' . implode(',', $sql), $args);
        }
        db_q('UPDATE pm_ai_docs SET chars = ? WHERE id = ?', array(mb_strlen($text, 'UTF-8'), $id));
    });
}

/** 公司文件列表（含簽名，文件替換或大小變化時重新索引） */
function ai_company_files() {
    $out = array();
    foreach (db_rows("SELECT d.id AS disk_id, d.name, f.id AS file_id, f.file_path, f.file_size FROM pm_disk d
                      JOIN pm_files f ON f.module = 'disk' AND f.ref_id = d.id WHERE d.space = 'company' AND d.is_dir = 0 ORDER BY d.id") as $r) {
        $kind = ai_ext_kind($r['name']);
        if ($kind === '') continue;
        $r['kind'] = $kind;
        $r['sig'] = $r['file_id'] . ':' . $r['file_size'];
        $out[(int)$r['disk_id']] = $r;
    }
    return $out;
}

/** 同步索引：刪除已不存在的文件，提取新增 / 修改的服務器格式文件（限時），返回待瀏覽器提取的 PDF */
function ai_sync($budget = 15) {
    $t0 = microtime(true);
    $files = ai_company_files();
    $docs = array();
    foreach (db_rows('SELECT id, disk_id, sig, status, name FROM pm_ai_docs') as $d) $docs[(int)$d['disk_id']] = $d;
    foreach ($docs as $did => $d) {
        if (!isset($files[$did])) {
            db_q('DELETE FROM pm_ai_chunks WHERE doc_id = ?', array($d['id']));
            db_q('DELETE FROM pm_ai_docs WHERE id = ?', array($d['id']));
            unset($docs[$did]);
        }
    }
    $pdf = array(); $more = false;
    foreach ($files as $did => $f) {
        $d = isset($docs[$did]) ? $docs[$did] : null;
        if ($d && $d['name'] !== $f['name']) db_q('UPDATE pm_ai_docs SET name = ? WHERE id = ?', array(mb_substr($f['name'], 0, 250, 'UTF-8'), $d['id']));
        if ($d && $d['sig'] === $f['sig'] && (int)$d['status'] > 0) continue;
        if ($f['kind'] === 'pdf') { $pdf[] = array('disk_id' => $did, 'file_id' => (int)$f['file_id'], 'name' => $f['name'], 'sig' => $f['sig']); continue; }
        if ($f['kind'] === 'old') { ai_store($f, null, 3, '舊版 Office 格式，請另存為 docx / xlsx / pptx 後重新上傳'); continue; }
        if (microtime(true) - $t0 > $budget) { $more = true; continue; }
        $path = UPLOAD_DIR . '/' . $f['file_path'];
        $text = is_file($path) ? ai_extract($path, $f['name']) : null;
        if ($text === null) ai_store($f, null, 4, is_file($path) ? '文件格式錯誤，無法讀取' : '文件不存在');
        else {
            $text = ai_clean($text);
            if (mb_strlen($text, 'UTF-8') < 5) ai_store($f, null, 2, '文件中沒有可讀取的文字');
            else ai_store($f, $text);
        }
    }
    return array('pdf' => $pdf, 'more' => $more);
}

function ai_summary() {
    $s = array('total' => 0, 'ok' => 0, 'bad' => 0, 'chars' => 0);
    foreach (db_rows('SELECT status, COUNT(*) AS n, SUM(chars) AS c FROM pm_ai_docs GROUP BY status') as $r) {
        $s['total'] += (int)$r['n'];
        if ((int)$r['status'] === 1) { $s['ok'] += (int)$r['n']; $s['chars'] += (int)$r['c']; } else $s['bad'] += (int)$r['n'];
    }
    return $s;
}

// ---------- 檢索 ----------
/** 繁簡對照（取自 pm.lang.js），用於檢索時同時匹配繁體 / 簡體寫法 */
function ai_ts_map() {
    static $m = null;
    if ($m !== null) return $m;
    $m = array(array(), array());
    $js = @file_get_contents(APP_ROOT . '/resource/js/pm.lang.js', false, null, 0, 200000);
    if ($js && preg_match("/var T = '([^']*)';/u", $js, $t) && preg_match("/var S = '([^']*)';/u", $js, $s)) {
        $T = preg_split('//u', $t[1], -1, PREG_SPLIT_NO_EMPTY);
        $S = preg_split('//u', $s[1], -1, PREG_SPLIT_NO_EMPTY);
        if (count($T) === count($S)) {
            foreach ($T as $i => $c) {
                $m[0][$c] = $S[$i];
                if (!isset($m[1][$S[$i]])) $m[1][$S[$i]] = $c;
            }
        }
    }
    return $m;
}

function ai_conv($s, $dir) {
    $m = ai_ts_map();
    return strtr($s, $m[$dir]);
}

/** 問題 → 檢索詞組（每組含繁 / 簡寫法） */
function ai_terms($q) {
    $q = mb_strtolower($q, 'UTF-8');
    $stop = array_flip(array('什麼', '甚麼', '什么', '怎麼', '怎么', '如何', '請問', '请问', '是否', '哪些', '多少', '可以', '我們', '我们', '你們', '你们', '這個', '这个', '那個', '那个',
        '有沒', '有没', '沒有', '没有', '一下', '告訴', '告诉', '關於', '关于', '需要', '的是', '是什', '麼是', '么是', '有哪', '是多', '有什', '嗎', '吗', '的', '了', '呢', '是', '在', '有', '和', '與', '与', '及'));
    $terms = array();
    preg_match_all('/[a-z0-9][a-z0-9._\-\/]*[a-z0-9]|[0-9]/u', $q, $m);
    foreach ($m[0] as $w) $terms[$w] = 2;
    preg_match_all('/[\x{3400}-\x{9fff}\x{f900}-\x{faff}]+/u', $q, $m);
    foreach ($m[0] as $run) {
        $ch = preg_split('//u', $run, -1, PREG_SPLIT_NO_EMPTY);
        $n = count($ch);
        if ($n === 1) { if (!isset($stop[$ch[0]])) $terms[$ch[0]] = 0.5; continue; }
        for ($i = 0; $i < $n - 1; $i++) {
            $b = $ch[$i] . $ch[$i + 1];
            if (!isset($stop[$b])) $terms[$b] = 1;
        }
    }
    $out = array();
    foreach (array_slice($terms, 0, 30, true) as $t => $w) {
        $t = (string)$t;
        $v = array_values(array_unique(array($t, ai_conv($t, 0), ai_conv($t, 1))));
        $out[] = array('v' => $v, 'w' => $w);
    }
    return $out;
}

/** 檢索最相關的段落 */
function ai_search($q, $limit = 8, $maxChars = 7000) {
    $groups = ai_terms($q);
    if (!$groups) return array();
    $likes = array(); $args = array();
    foreach ($groups as $g) foreach ($g['v'] as $v) { $likes[] = 'c.body LIKE ?'; $args[] = like_kw($v); $likes[] = 'd.name LIKE ?'; $args[] = like_kw($v); }
    $rows = db_rows('SELECT c.id, c.doc_id, c.seq, c.body, d.name, d.disk_id, d.file_id FROM pm_ai_chunks c JOIN pm_ai_docs d ON d.id = c.doc_id AND d.status = 1
                     WHERE ' . implode(' OR ', $likes) . ' LIMIT 5000', $args);
    if (!$rows) return array();
    $N = max(1, (int)db_val('SELECT COUNT(*) FROM pm_ai_chunks'));
    $df = array();
    foreach ($rows as $k => $r) {
        $b = mb_strtolower($r['body'], 'UTF-8');
        $nm = mb_strtolower($r['name'], 'UTF-8');
        $rows[$k]['tf'] = array();
        foreach ($groups as $gi => $g) {
            $tf = 0; $inName = false;
            foreach ($g['v'] as $v) { $tf += mb_substr_count($b, $v, 'UTF-8'); if (mb_strpos($nm, $v, 0, 'UTF-8') !== false) $inName = true; }
            $rows[$k]['tf'][$gi] = array($tf, $inName);
            if ($tf) $df[$gi] = (isset($df[$gi]) ? $df[$gi] : 0) + 1;
        }
    }
    foreach ($rows as $k => $r) {
        $s = 0; $hit = 0;
        foreach ($groups as $gi => $g) {
            list($tf, $inName) = $r['tf'][$gi];
            $idf = log(1 + $N / (isset($df[$gi]) ? $df[$gi] : 1));
            if ($tf) { $s += $g['w'] * $idf * (1 + log(1 + $tf)); $hit++; }
            if ($inName) $s += $g['w'] * $idf * 0.6;
        }
        $rows[$k]['score'] = $s * (1 + 0.3 * $hit);
    }
    usort($rows, function ($a, $b) { return $b['score'] < $a['score'] ? -1 : ($b['score'] > $a['score'] ? 1 : 0); });
    $out = array(); $len = 0; $perDoc = array();
    foreach ($rows as $r) {
        if ($r['score'] <= 0) break;
        $d = (int)$r['doc_id'];
        if (isset($perDoc[$d]) && $perDoc[$d] >= 3) continue;
        $l = mb_strlen($r['body'], 'UTF-8');
        if ($out && $len + $l > $maxChars) continue;
        $perDoc[$d] = (isset($perDoc[$d]) ? $perDoc[$d] : 0) + 1;
        $len += $l;
        $out[] = array('doc_id' => $d, 'seq' => (int)$r['seq'], 'body' => $r['body'], 'name' => $r['name'], 'disk_id' => (int)$r['disk_id'], 'file_id' => (int)$r['file_id']);
        if (count($out) >= $limit) break;
    }
    return $out;
}

// ---------- 調用 AI 接口 ----------
function ai_http($method, $url, $key, $body = null, $timeout = 100) {
    if (!function_exists('curl_init')) throw new PmError('服務器缺少 PHP curl 擴展，無法連接 AI 服務');
    $ch = curl_init($url);
    $h = array('Authorization: Bearer ' . $key, 'Accept: application/json');
    if ($body !== null) { $h[] = 'Content-Type: application/json'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE)); }
    curl_setopt_array($ch, array(CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h,
        CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => $timeout, CURLOPT_SSL_VERIFYPEER => true));
    $res = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($res === false) throw new PmError('無法連接 AI 服務：' . $err);
    $j = json_decode($res, true);
    if ($code >= 400 || !is_array($j)) {
        $m = is_array($j) && isset($j['error']['message']) ? (string)$j['error']['message'] : '';
        $known = array(401 => 'API Key 無效或已停用，請管理員在「控制面板 → AI識庫」檢查設置', 402 => 'AI 服務賬戶餘額不足，請充值後再試',
            429 => 'AI 服務請求太頻繁，請稍後再試', 404 => 'AI 接口地址或模型不存在，請檢查設置');
        throw new PmError(isset($known[$code]) ? $known[$code] : 'AI 服務返回錯誤（' . $code . '）' . ($m !== '' ? '：' . mb_substr($m, 0, 200, 'UTF-8') : ''));
    }
    return $j;
}

function ai_base($c) {
    return rtrim($c['url'], '/');
}

function ai_chat($messages, $maxTokens = 2000) {
    $c = ai_cfg();
    if ($c['key'] === '') throw new PmError('AI識庫尚未設置 API Key，請聯繫管理員在「控制面板 → AI識庫」設置');
    $body = array('model' => $c['model'], 'messages' => $messages, 'temperature' => 0.3, 'max_tokens' => $maxTokens, 'stream' => false);
    if ($c['track'] !== '') $body['user'] = $c['track'];
    $j = ai_http('POST', ai_base($c) . '/chat/completions', $c['key'], $body);
    $t = isset($j['choices'][0]['message']['content']) ? trim((string)$j['choices'][0]['message']['content']) : '';
    if ($t === '') throw new PmError('AI 沒有返回內容，請稍後再試');
    return $t;
}
