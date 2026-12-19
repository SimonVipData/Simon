<?php
/** 當天簽到（公開頁面，無需登入）：掃描主題二維碼後填寫姓名、手寫簽名提交 */
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/install.php';
pm_install_if_needed();
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: SAMEORIGIN');
$token = param('t');
$topic = preg_match('/^[0-9a-f]{32}$/', $token) ? db_row('SELECT t.*, p.code AS project_code, p.name AS project_name FROM pm_signin_topics t LEFT JOIN pm_projects p ON p.id = t.project_id WHERE t.token = ?', array($token)) : null;
$today = date('Y-m-d');
$closed = '';
if (!$topic) $closed = '簽到二維碼無效<br/>Invalid QR code';
elseif (!(int)$topic['active']) $closed = '本簽到已停用<br/>This sign-in is closed';
elseif ($topic['date_from'] && $today < $topic['date_from']) $closed = '簽到未開始（' . h($topic['date_from']) . ' 開始）<br/>Sign-in has not started';
elseif ($topic['date_to'] && $today > $topic['date_to']) $closed = '簽到已結束（' . h($topic['date_to']) . ' 結束）<br/>Sign-in has ended';
if (empty($_SESSION['pm_si_csrf'])) $_SESSION['pm_si_csrf'] = bin2hex(random_bytes(16));

$act = param('act');
if ($act !== '') {
    if ($closed) fail(strip_tags(str_replace('<br/>', ' / ', $closed)));
    $t = isset($_POST['_csrf']) && is_string($_POST['_csrf']) ? $_POST['_csrf'] : '';
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals($_SESSION['pm_si_csrf'], $t)) fail('頁面已過期，請重新掃碼 / Page expired, please scan again', 403);
    $rl = isset($_SESSION['pm_si_rl']) ? array_filter((array)$_SESSION['pm_si_rl'], function ($x) { return $x > time() - 3600; }) : array();
    if (count($rl) >= 120) fail('操作過於頻繁，請稍後再試 / Too many requests');
    $rl[] = time();
    $_SESSION['pm_si_rl'] = array_values($rl);
    $name = trim(preg_replace('/\s+/u', ' ', param('name')));
    if ($act === 'match') {
        $out = array();
        if ($name !== '' && mb_strlen($name) <= 60) {
            foreach (db_rows('SELECT id, id_no, safety_card_no, company_name, phone FROM pm_labors WHERE name = ? ORDER BY id DESC LIMIT 5', array($name)) as $r) {
                $out[] = array('k' => (int)$r['id'], 'id_no' => signin_mask($r['id_no']), 'card' => signin_mask($r['safety_card_no']), 'company' => $r['company_name'], 'phone' => signin_mask($r['phone']));
            }
        }
        json_out(array('ok' => true, 'rows' => $out));
    }
    if ($act === 'submit') {
        if ($name === '') fail('請輸入姓名 / Please enter your name');
        if (mb_strlen($name) > 60) fail('姓名太長 / Name too long');
        $sig = isset($_POST['sign']) && is_string($_POST['sign']) ? $_POST['sign'] : '';
        $bin = preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $sig, $m) ? base64_decode($m[1], true) : false;
        if (!$bin || strlen($bin) > 400000 || substr($bin, 0, 8) !== "\x89PNG\r\n\x1a\n" || !@getimagesizefromstring($bin)) fail('請手寫姓名 / Please sign your name');
        $lab = null;
        if (($lid = param_int('labor_id')) > 0) $lab = db_row('SELECT id, id_no, safety_card_no, company_name, phone FROM pm_labors WHERE id = ? AND name = ?', array($lid, $name));
        $phone = trim(preg_replace('/\s+/u', ' ', param('phone')));
        if ($phone === '' && $lab) $phone = (string)$lab['phone'];
        if ($phone === '') fail('請輸入電話 / Please enter your phone number');
        if (!preg_match('/^[0-9+\-() ]{4,30}$/', $phone)) fail('電話格式不正確 / Invalid phone number');
        $d = array('topic_id' => (int)$topic['id'], 'sign_date' => $today, 'name' => $name, 'sign_img' => 'data:image/png;base64,' . base64_encode($bin), 'phone' => $phone, 'src' => 0, 'ip' => client_ip(), 'created_at' => now());
        if ($lab) {
            $d += array('labor_id' => (int)$lab['id'], 'id_no' => $lab['id_no'], 'safety_card_no' => $lab['safety_card_no'], 'company_name' => $lab['company_name']);
        } else {
            $d += array('labor_id' => 0, 'id_no' => mb_substr(param('id_no'), 0, 60), 'safety_card_no' => mb_substr(param('card'), 0, 100), 'company_name' => mb_substr(param('company'), 0, 255));
        }
        if (db_val('SELECT id FROM pm_signins WHERE topic_id = ? AND sign_date = ? AND name = ? AND id_no = ?', array($d['topic_id'], $today, $name, $d['id_no']))) {
            fail($name . ' 今天已簽到 / Already signed in today');
        }
        db_insert('pm_signins', $d);
        ok('簽到成功', array('name' => $name, 'time' => substr(now(), 0, 16)));
    }
    fail('未知操作');
}
$lg = site_logo_url();
header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html><head><meta charset="utf-8"/><meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no"/>
<title>當天簽到 - <?php echo h(site_name()); ?></title>
<link href="favicon.ico" rel="SHORTCUT ICON"/>
<style>
*{box-sizing:border-box;}
body{margin:0;background:#eef3f9;font-family:-apple-system,"PingFang TC","Microsoft JhengHei",sans-serif;font-size:16px;color:#222;}
.wrap{max-width:560px;margin:0 auto;padding:12px;}
.hd{background:#1F5EA8;color:#fff;border-radius:10px 10px 0 0;padding:14px 16px;text-align:center;}
.hd img{max-height:40px;max-width:160px;background:#fff;border-radius:4px;padding:2px;margin-bottom:4px;}
.hd .site{font-size:14px;opacity:.9;}
.hd h1{margin:4px 0 0;font-size:22px;}
.box{background:#fff;border-radius:0 0 10px 10px;padding:16px;box-shadow:0 2px 8px rgba(0,0,0,.08);}
.topic{border-left:4px solid #1F5EA8;padding:4px 10px;margin-bottom:14px;background:#f5f8fc;}
.topic b{font-size:18px;}
.topic div{color:#555;font-size:14px;margin-top:2px;}
label{display:block;font-weight:bold;margin:12px 0 6px;}
label small{font-weight:normal;color:#888;}
input[type=text],input[type=tel]{width:100%;font-size:17px;padding:10px;border:1px solid #bbb;border-radius:6px;}
input[readonly]{background:#f1f1f1;color:#555;}
.hint{font-size:13px;color:#1a7f37;margin-top:6px;}
.hint a{color:#1565c0;margin-left:8px;}
.pick label{font-weight:normal;margin:4px 0;padding:8px;border:1px solid #ddd;border-radius:6px;}
.pad{position:relative;border:2px dashed #9bb3d1;border-radius:8px;background:#fff;height:190px;touch-action:none;}
.pad canvas{width:100%;height:100%;display:block;}
.pad span{position:absolute;left:0;right:0;top:45%;text-align:center;color:#bbb;pointer-events:none;}
.btns{display:flex;justify-content:flex-end;margin-top:6px;}
.btn{border:0;border-radius:6px;font-size:17px;padding:12px;cursor:pointer;}
.btn.sub{width:100%;background:#1F5EA8;color:#fff;margin-top:18px;font-size:19px;}
.btn.sub:disabled{opacity:.6;}
.btn.clr{background:#eee;padding:6px 14px;font-size:14px;}
.err{color:#d93025;margin-top:10px;min-height:20px;}
.done{text-align:center;padding:30px 10px;}
.done .ok{font-size:60px;color:#1a7f37;}
.closed{text-align:center;padding:40px 10px;color:#b26a00;font-size:18px;line-height:1.6;}
.foot{text-align:center;color:#999;font-size:12px;margin:12px 0;}
</style></head><body><div class="wrap">
<div class="hd"><?php if ($lg): ?><img src="<?php echo h($lg); ?>" alt=""/><br/><?php endif; ?><div class="site"><?php echo h(site_name()); ?></div><h1>當天簽到 Daily Sign-in</h1></div>
<div class="box">
<?php if ($closed): ?>
<div class="closed"><?php echo $closed; ?></div>
<?php else: ?>
<div class="topic"><b><?php echo h($topic['title']); ?></b>
<?php if ($topic['project_name']): ?><div><?php echo h(trim($topic['project_code'] . ' ' . $topic['project_name'])); ?></div><?php endif; ?>
<?php if ($topic['location'] !== ''): ?><div>地點 Location：<?php echo h($topic['location']); ?></div><?php endif; ?>
<div>簽到日期 Date：<?php echo h($today); ?></div>
<?php if (trim((string)$topic['remark']) !== ''): ?><div><?php echo nl2br(h($topic['remark'])); ?></div><?php endif; ?></div>
<form id="f" onsubmit="return false;" autocomplete="off">
<label>姓名 <small>Name</small> <span style="color:red">*</span></label>
<input type="text" name="name" id="name" maxlength="60" placeholder="請輸入姓名 / Enter your name"/>
<div id="pick" class="pick"></div>
<div id="mhint" class="hint" style="display:none;">已根據勞工資料自動填寫 Auto-filled from labour records<a href="javascript:;" id="manual">不是我 / Not me</a></div>
<label>證件編號 <small>ID No.</small></label>
<input type="text" name="id_no" id="id_no" maxlength="60"/>
<label>職安卡編號 <small>Safety Card No.</small></label>
<input type="text" name="card" id="card" maxlength="100"/>
<label>手寫姓名 <small>Handwritten name</small> <span style="color:red">*</span></label>
<div class="pad" id="pad"><canvas id="cv"></canvas><span id="ph">請在此處手寫姓名 / Sign here</span></div>
<div class="btns"><button type="button" class="btn clr" id="clr">清除 Clear</button></div>
<label>電話 <small>Phone</small> <span style="color:red">*</span></label>
<input type="tel" name="phone" id="phone" maxlength="30" placeholder="請輸入電話 / Enter your phone number"/>
<div id="phint" class="hint" style="display:none;"></div>
<button type="button" class="btn sub" id="sub">提交 Submit</button>
<div class="err" id="err"></div>
</form>
<div class="done" id="done" style="display:none;"><div class="ok">✔</div><h2>簽到成功 Signed in</h2><div id="dinfo"></div><br/><button type="button" class="btn clr" onclick="location.reload()">為另一人簽到 Sign in another person</button></div>
<?php endif; ?>
</div>
<div class="foot"><?php echo h(site_copyright()); ?></div>
</div>
<?php if (!$closed): ?>
<script>
(function(){
    var csrf = <?php echo js_json($_SESSION['pm_si_csrf']); ?>, url = 'signin.php?t=' + <?php echo js_json($token); ?>;
    var $ = function(id){ return document.getElementById(id); }, laborId = 0, rows = [], timer = null, last = '';
    function post(data, cb) {
        var fd = new FormData(), x = new XMLHttpRequest();
        fd.append('_csrf', csrf);
        for (var k in data) fd.append(k, data[k]);
        x.open('POST', url + '&act=' + data.act);
        x.onload = function(){ var r; try { r = JSON.parse(x.responseText); } catch (e) { r = {ok: false, msg: '服務器錯誤 / Server error'}; } cb(r); };
        x.onerror = function(){ cb({ok: false, msg: '網絡連接失敗，請重試 / Network error, please retry'}); };
        x.send(fd);
    }
    function setLabor(r) {
        laborId = r ? r.k : 0;
        $('id_no').value = r ? r.id_no : ''; $('card').value = r ? r.card : '';
        $('id_no').readOnly = $('card').readOnly = !!r;
        $('mhint').style.display = r ? 'block' : 'none';
        var ph = r && r.phone ? r.phone : '';
        $('phone').placeholder = ph ? '已登記 Registered：' + ph : '請輸入電話 / Enter your phone number';
        $('phint').textContent = ph ? '留空則使用勞工資料中已登記的電話 / Leave blank to use the registered number' : '';
        $('phint').style.display = ph ? 'block' : 'none';
    }
    function showPick() {
        var p = $('pick'); p.innerHTML = '';
        if (rows.length < 2) return;
        rows.forEach(function(r, i){
            var l = document.createElement('label'), c = document.createElement('input');
            c.type = 'radio'; c.name = 'pk'; c.checked = r.k === laborId;
            c.onclick = function(){ setLabor(r); };
            l.appendChild(c); l.appendChild(document.createTextNode(' ' + (r.company || '') + '　' + r.id_no));
            p.appendChild(l);
        });
    }
    function match() {
        var n = $('name').value.replace(/\s+/g, ' ').trim();
        if (n === last) return;
        last = n; rows = []; setLabor(null); showPick();
        if (!n) return;
        post({act: 'match', name: n}, function(r){
            if (n !== last || !r.ok) return;
            rows = r.rows || [];
            if (rows.length) setLabor(rows[0]);
            showPick();
        });
    }
    $('name').oninput = function(){ clearTimeout(timer); timer = setTimeout(match, 500); };
    $('name').onblur = match;
    $('manual').onclick = function(){ rows = []; setLabor(null); showPick(); $('id_no').focus(); };

    var cv = $('cv'), ctx, ink = false, drawing = false, lx, ly, ratio = 1;
    function size() {
        var data = ink ? cv.toDataURL() : null, w = cv.clientWidth, h = cv.clientHeight;
        ratio = Math.max(window.devicePixelRatio || 1, 1);
        cv.width = w * ratio; cv.height = h * ratio;
        ctx = cv.getContext('2d'); ctx.scale(ratio, ratio);
        ctx.lineWidth = 2.6; ctx.lineCap = ctx.lineJoin = 'round'; ctx.strokeStyle = '#000';
        if (data) { var im = new Image(); im.onload = function(){ ctx.drawImage(im, 0, 0, w, h); }; im.src = data; }
    }
    size();
    window.addEventListener('resize', size);
    function pos(e) { var b = cv.getBoundingClientRect(), t = e.touches ? e.touches[0] : e; return [t.clientX - b.left, t.clientY - b.top]; }
    function down(e) { e.preventDefault(); drawing = true; var p = pos(e); lx = p[0]; ly = p[1]; ctx.beginPath(); ctx.arc(lx, ly, 1.2, 0, 7); ctx.fillStyle = '#000'; ctx.fill(); mark(); }
    function move(e) { if (!drawing) return; e.preventDefault(); var p = pos(e); ctx.beginPath(); ctx.moveTo(lx, ly); ctx.lineTo(p[0], p[1]); ctx.stroke(); lx = p[0]; ly = p[1]; mark(); }
    function up() { drawing = false; }
    function mark() { if (!ink) { ink = true; $('ph').style.display = 'none'; } }
    if (window.PointerEvent) { cv.addEventListener('pointerdown', down); cv.addEventListener('pointermove', move); window.addEventListener('pointerup', up); }
    else { cv.addEventListener('touchstart', down); cv.addEventListener('touchmove', move); window.addEventListener('touchend', up); cv.addEventListener('mousedown', down); cv.addEventListener('mousemove', move); window.addEventListener('mouseup', up); }
    $('clr').onclick = function(){ ctx.clearRect(0, 0, cv.width, cv.height); ink = false; $('ph').style.display = ''; };
    function sigData() {
        var w = cv.clientWidth, h = cv.clientHeight, o = document.createElement('canvas'), k = Math.min(1.5, ratio);
        o.width = Math.round(w * k); o.height = Math.round(h * k);
        o.getContext('2d').drawImage(cv, 0, 0, o.width, o.height);
        return o.toDataURL('image/png');
    }
    $('sub').onclick = function(){
        var n = $('name').value.replace(/\s+/g, ' ').trim();
        $('err').textContent = '';
        if (!n) { $('err').textContent = '請輸入姓名 / Please enter your name'; return $('name').focus(); }
        if (!ink) { $('err').textContent = '請手寫姓名 / Please sign your name'; return; }
        var ph = $('phone').value.trim(), reg = laborId && rows.some(function(x){ return x.k === laborId && x.phone; });
        if (!ph && !reg) { $('err').textContent = '請輸入電話 / Please enter your phone number'; return $('phone').focus(); }
        var b = this; b.disabled = true;
        post({act: 'submit', name: n, labor_id: laborId, id_no: laborId ? '' : $('id_no').value, card: laborId ? '' : $('card').value, phone: ph, sign: sigData()}, function(r){
            b.disabled = false;
            if (!r.ok) { $('err').textContent = r.msg || '提交失敗'; return; }
            $('f').style.display = 'none';
            $('dinfo').textContent = r.name + '　' + r.time;
            $('done').style.display = 'block';
            window.scrollTo(0, 0);
        });
    };
})();
</script>
<?php endif; ?>
</body></html>
