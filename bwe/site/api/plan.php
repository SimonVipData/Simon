<?php
/** 施工計劃（甘特圖）：每個計劃關聯一個工程；普通用戶只能查閱所屬工程的計劃，創建人、admin、xadmin 可修改 */
require_once __DIR__ . '/../inc/config.php';
$act = param('act', 'list');
api_guard(false, !in_array($act, array('opts', 'list', 'get', 'export', 'print'), true));
$me = current_user();
$uid = (int)$me['id'];
menu_guard('plan');

function plan_nowork($v) {
    $d = is_string($v) ? json_decode($v, true) : $v;
    if (!is_array($d)) $d = array('mo_legal' => 1, 'mo_public' => 1, 'cn' => 0, 'sun' => 1, 'extra' => array());
    $out = array();
    foreach (array('mo_legal', 'mo_public', 'cn', 'sat', 'sun') as $k) $out[$k] = empty($d[$k]) ? 0 : 1;
    $ex = array();
    foreach (isset($d['extra']) && is_array($d['extra']) ? $d['extra'] : array() as $x) {
        if (date_or_null($x)) $ex[$x] = true;
        if (count($ex) >= 500) break;
    }
    $ex = array_keys($ex);
    sort($ex);
    $out['extra'] = $ex;
    return $out;
}

function plan_cols($v) {
    $d = is_string($v) ? json_decode($v, true) : $v;
    $out = array();
    $seen = array();
    foreach (is_array($d) ? $d : array() as $c) {
        if (!is_array($c) || !isset($c['key'], $c['title'])) continue;
        $k = (string)$c['key'];
        $t = trim((string)$c['title']);
        if (!preg_match('/^c[0-9a-z]{1,12}$/', $k) || isset($seen[$k]) || $t === '') continue;
        $seen[$k] = true;
        $out[] = array('key' => $k, 'title' => mb_substr($t, 0, 30), 'w' => max(50, min(400, isset($c['w']) ? (int)$c['w'] : 100)));
        if (count($out) >= 20) break;
    }
    return $out;
}

function plan_row($id) {
    $p = db_row('SELECT * FROM pm_plans WHERE id = ?', array($id));
    if (!$p) throw new PmError('計劃不存在');
    if (!can_see_project((int)$p['project_id'])) throw new PmError('您不屬於該工程');
    return $p;
}

function plan_can_edit($p) {
    global $uid;
    return is_admin() || (int)$p['user_id'] === $uid;
}

function plan_out($p) {
    $proj = db_row('SELECT code, name FROM pm_projects WHERE id = ?', array($p['project_id']));
    return array(
        'id' => (int)$p['id'], 'project_id' => (int)$p['project_id'], 'project' => $proj ? trim($proj['code'] . ' ' . $proj['name']) : '',
        'name' => $p['name'], 'start_date' => $p['start_date'], 'manager' => $p['manager'], 'remark' => (string)$p['remark'],
        'nowork' => plan_nowork($p['nowork']), 'cols' => plan_cols($p['cols']), 'ver' => (int)$p['ver'],
        'user_id' => (int)$p['user_id'], 'creator' => (string)db_val('SELECT real_name FROM pm_users WHERE id = ?', array($p['user_id'])),
        'created_at' => $p['created_at'], 'updated_at' => $p['updated_at'], 'can_edit' => plan_can_edit($p),
    );
}

function plan_tasks($pid) {
    $out = array();
    foreach (db_rows('SELECT * FROM pm_plan_tasks WHERE plan_id = ? ORDER BY sort, id', array($pid)) as $t) {
        $ex = json_decode((string)$t['extra'], true);
        $out[] = array(
            'id' => (int)$t['id'], 'level' => (int)$t['level'], 'name' => $t['name'], 'progress' => (int)$t['progress'], 'duration' => (int)$t['duration'],
            'start' => $t['start_date'], 'end' => $t['end_date'], 'pred' => $t['pred'] === '' ? array() : array_map('intval', explode(',', $t['pred'])),
            'remark' => $t['remark'], 'extra' => is_array($ex) ? $ex : new stdClass(),
        );
    }
    return $out;
}

try {
    if ($act === 'opts') {
        $projects = db_rows('SELECT id, code, name FROM pm_projects p WHERE ' . project_scope_sql('p.id') . ' ORDER BY id DESC');
        json_out(array('ok' => true, 'projects' => $projects, 'admin' => is_admin()));
    }

    if ($act === 'list') {
        $w = project_scope_sql('pl.project_id');
        $args = array();
        $pid = param_int('project_id');
        if ($pid) {
            $w .= ' AND pl.project_id = ?';
            $args[] = $pid;
        }
        $kw = trim(param('kw'));
        if ($kw !== '') {
            $w .= ' AND (pl.name LIKE ? OR pl.manager LIKE ?)';
            $args[] = like_kw($kw);
            $args[] = like_kw($kw);
        }
        $rows = db_rows("SELECT pl.id, pl.project_id, pl.name, pl.start_date, pl.manager, pl.user_id, pl.updated_at, CONCAT(pr.code, ' ', pr.name) AS project, u.real_name AS creator,
            (SELECT MIN(start_date) FROM pm_plan_tasks t WHERE t.plan_id = pl.id) AS t_start, (SELECT MAX(end_date) FROM pm_plan_tasks t WHERE t.plan_id = pl.id) AS t_end,
            (SELECT COUNT(*) FROM pm_plan_tasks t WHERE t.plan_id = pl.id) AS n_tasks
            FROM pm_plans pl LEFT JOIN pm_projects pr ON pr.id = pl.project_id LEFT JOIN pm_users u ON u.id = pl.user_id WHERE $w ORDER BY pl.id DESC", $args);
        foreach ($rows as &$r) $r['can_edit'] = is_admin() || (int)$r['user_id'] === $uid;
        unset($r);
        json_out(array('ok' => true, 'rows' => $rows, 'total' => count($rows)));
    }

    if ($act === 'get') {
        $p = plan_row(param_int('id'));
        json_out(array('ok' => true, 'plan' => plan_out($p), 'tasks' => plan_tasks((int)$p['id'])));
    }

    if ($act === 'plan_save') {
        $id = param_int('id');
        $pid = param_int('project_id');
        if (!$pid || !db_val('SELECT 1 FROM pm_projects WHERE id = ?', array($pid))) throw new PmError('請選擇關聯工程');
        if (!can_see_project($pid)) throw new PmError('您不屬於該工程');
        $name = trim(param('name'));
        if ($name === '') throw new PmError('請填寫計劃名稱');
        $start = date_or_null(param('start_date'));
        if (!$start) throw new PmError('請填寫計劃開工日期');
        $data = array(
            'project_id' => $pid, 'name' => mb_substr($name, 0, 200), 'start_date' => $start, 'manager' => mb_substr(trim(param('manager')), 0, 100),
            'remark' => mb_substr(param('remark'), 0, 5000), 'nowork' => json_encode(plan_nowork(json_decode(param('nowork'), true)), JSON_UNESCAPED_UNICODE), 'updated_at' => now(),
        );
        if ($id) {
            $p = plan_row($id);
            if (!plan_can_edit($p)) throw new PmError('只有創建人或管理員可以修改');
            $data['ver'] = (int)$p['ver'] + 1;
            db_update('pm_plans', $data, $id);
        } else {
            $data['cols'] = '[]';
            $data['user_id'] = $uid;
            $data['created_at'] = now();
            $id = db_insert('pm_plans', $data);
        }
        ok('已保存', array('id' => (int)$id));
    }

    if ($act === 'plan_delete') {
        $p = plan_row(param_int('id'));
        if (!plan_can_edit($p)) throw new PmError('只有創建人或管理員可以刪除');
        db_tx(function () use ($p) {
            db_q('DELETE FROM pm_plan_tasks WHERE plan_id = ?', array($p['id']));
            db_q('DELETE FROM pm_plans WHERE id = ?', array($p['id']));
        });
        ok('已刪除');
    }

    if ($act === 'tasks_save') {
        $id = param_int('id');
        $p = plan_row($id);
        if (!plan_can_edit($p)) throw new PmError('只有創建人或管理員可以修改');
        $cols = plan_cols(json_decode(param('cols'), true));
        $colKeys = array();
        foreach ($cols as $c) $colKeys[$c['key']] = true;
        $in = json_decode(param('tasks'), true);
        if (!is_array($in)) throw new PmError('數據格式錯誤');
        if (count($in) > 3000) throw new PmError('任務數量不能超過 3000');
        $tasks = array();
        $keys = array();
        foreach ($in as $i => $t) {
            if (!is_array($t) || !isset($t['key'])) throw new PmError('數據格式錯誤');
            $k = (string)$t['key'];
            if (isset($keys[$k])) throw new PmError('數據格式錯誤');
            $keys[$k] = $i;
            $name = trim(isset($t['name']) ? (string)$t['name'] : '');
            $start = date_or_null(isset($t['start']) ? $t['start'] : '');
            $end = date_or_null(isset($t['end']) ? $t['end'] : '');
            if ($start && $end && $end < $start) throw new PmError('第 ' . ($i + 1) . ' 行：完成時間早於開始時間');
            $ex = array();
            if (isset($t['extra']) && is_array($t['extra'])) {
                foreach ($t['extra'] as $ck => $cv) if (isset($colKeys[$ck]) && is_scalar($cv) && (string)$cv !== '') $ex[$ck] = mb_substr((string)$cv, 0, 500);
            }
            $tasks[] = array(
                'key' => $k, 'id' => ctype_digit($k) ? (int)$k : 0, 'level' => max(0, min(9, isset($t['level']) ? (int)$t['level'] : 0)),
                'name' => mb_substr($name, 0, 255), 'progress' => max(0, min(100, isset($t['progress']) ? (int)$t['progress'] : 0)),
                'duration' => max(0, min(36500, isset($t['duration']) ? (int)$t['duration'] : 1)), 'start' => $start, 'end' => $end,
                'pred' => isset($t['pred']) && is_array($t['pred']) ? array_slice($t['pred'], 0, 50) : array(),
                'remark' => mb_substr(isset($t['remark']) ? (string)$t['remark'] : '', 0, 1000), 'extra' => $ex,
            );
        }
        $ver = param_int('ver');
        $newVer = db_tx(function () use ($p, $tasks, $keys, $cols, $ver) {
            $cur = (int)db_val('SELECT ver FROM pm_plans WHERE id = ? FOR UPDATE', array($p['id']));
            if ($ver && $ver !== $cur) throw new PmError('該計劃已被其他人修改，請重新打開後再編輯');
            $exist = array();
            foreach (db_rows('SELECT id FROM pm_plan_tasks WHERE plan_id = ?', array($p['id'])) as $r) $exist[(int)$r['id']] = true;
            $map = array();
            foreach ($tasks as $i => $t) {
                $row = array('plan_id' => $p['id'], 'sort' => $i + 1, 'level' => $t['level'], 'name' => $t['name'], 'progress' => $t['progress'], 'duration' => $t['duration'],
                    'start_date' => $t['start'], 'end_date' => $t['end'], 'pred' => '', 'remark' => $t['remark'], 'extra' => json_encode((object)$t['extra'], JSON_UNESCAPED_UNICODE));
                if ($t['id'] && isset($exist[$t['id']])) {
                    db_update('pm_plan_tasks', $row, $t['id']);
                    $map[$t['key']] = $t['id'];
                    unset($exist[$t['id']]);
                } else {
                    $map[$t['key']] = (int)db_insert('pm_plan_tasks', $row);
                }
            }
            foreach ($tasks as $t) {
                $pred = array();
                foreach ($t['pred'] as $pk) {
                    $pk = (string)$pk;
                    if (isset($map[$pk]) && $pk !== $t['key']) $pred[$map[$pk]] = true;
                }
                if ($pred) db_q('UPDATE pm_plan_tasks SET pred = ? WHERE id = ?', array(implode(',', array_keys($pred)), $map[$t['key']]));
            }
            if ($exist) db_q('DELETE FROM pm_plan_tasks WHERE plan_id = ? AND id IN (' . implode(',', array_map('intval', array_keys($exist))) . ')', array($p['id']));
            db_q('UPDATE pm_plans SET cols = ?, ver = ver + 1, updated_at = ? WHERE id = ?', array(json_encode($cols, JSON_UNESCAPED_UNICODE), now(), $p['id']));
            return $cur + 1;
        });
        ok('已保存', array('ver' => $newVer));
    }

    if ($act === 'export') {
        $p = plan_row(param_int('id'));
        $po = plan_out($p);
        $tasks = plan_tasks((int)$p['id']);
        $no = array();
        foreach ($tasks as $i => $t) $no[$t['id']] = $i + 1;
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header("Content-Disposition: attachment; filename=\"plan.xls\"; filename*=UTF-8''" . rawurlencode('施工計劃_' . $po['name'] . '_' . date('YmdHi') . '.xls'));
        $n = 8 + count($po['cols']);
        echo "\xEF\xBB\xBF<html><head><meta http-equiv=\"Content-Type\" content=\"text/html; charset=utf-8\"/></head><body><table border=\"1\">";
        echo '<tr><th colspan="' . $n . '">' . h($po['project'] . ' - ' . $po['name']) . '</th></tr>';
        echo '<tr><td colspan="' . $n . '">' . h('計劃開工：' . $po['start_date'] . '　負責人：' . $po['manager']) . '</td></tr><tr>';
        $heads = array('序', '任務名稱', '實際完成%', '工期(工作日)', '開始時間', '完成時間', '前置任務', '備註');
        foreach ($po['cols'] as $c) $heads[] = $c['title'];
        foreach ($heads as $x) echo '<th>' . h($x) . '</th>';
        echo '</tr>';
        $txt = '<td style="mso-number-format:\'\@\';">';
        foreach ($tasks as $i => $t) {
            $pr = array();
            foreach ($t['pred'] as $x) if (isset($no[$x])) $pr[] = $no[$x];
            echo '<tr><td>' . ($i + 1) . '</td>' . $txt . str_repeat('&#12288;', $t['level']) . h($t['name']) . '</td><td>' . $t['progress'] . '%</td><td>' . $t['duration'] . '</td>'
                . $txt . h($t['start']) . '</td>' . $txt . h($t['end']) . '</td>' . $txt . h(implode(',', $pr)) . '</td>' . $txt . h($t['remark']) . '</td>';
            $ex = (array)$t['extra'];
            foreach ($po['cols'] as $c) echo $txt . h(isset($ex[$c['key']]) ? $ex[$c['key']] : '') . '</td>';
            echo '</tr>';
        }
        echo '</table></body></html>';
        exit;
    }

    if ($act === 'print') {
        $p = plan_row(param_int('id'));
        $po = plan_out($p);
        $po['can_edit'] = false;
        $tasks = plan_tasks((int)$p['id']);
        $v = function ($f) { return @filemtime(__DIR__ . '/../resource/js/' . $f); };
        $paper = param('paper') === 'A3' ? 'A3' : 'A4';
        header('Content-Type: text/html; charset=utf-8');
        ?><!DOCTYPE html><html><head><meta charset="utf-8"/><title><?php echo h($po['name']); ?> 施工計劃</title>
<script src="../resource/js/jquery/jquery-1.10.2.js"></script>
<script src="../resource/js/pm.holiday.js?v=<?php echo $v('pm.holiday.js'); ?>"></script>
<script src="../resource/js/pm.gantt.js?v=<?php echo $v('pm.gantt.js'); ?>"></script>
<link rel="stylesheet" href="../resource/css/pm.gantt.css?v=<?php echo @filemtime(__DIR__ . '/../resource/css/pm.gantt.css'); ?>"/>
<style>
@page{size:<?php echo $paper; ?> landscape;margin:8mm;}
body{font-family:"Microsoft JhengHei","PingFang TC",Arial,sans-serif;font-size:12px;color:#000;margin:0;background:#eee;}
.page{margin:10px auto;background:#fff;padding:6mm;box-sizing:border-box;}
h1{font-size:18px;text-align:center;margin:0 0 4px;}.info{text-align:center;margin-bottom:6px;}
.bar{text-align:center;margin:10px;}@media print{body{background:#fff;}.page{margin:0;padding:0;}.bar{display:none;}}
</style></head><body><div class="bar"><button onclick="window.print()">打印 / 另存為 PDF</button>
紙張：<a href="?act=print&id=<?php echo (int)$p['id']; ?>&paper=A4">A4 橫向</a> | <a href="?act=print&id=<?php echo (int)$p['id']; ?>&paper=A3">A3 橫向</a></div>
<div class="page" id="pg"><h1><?php echo h($po['name']); ?></h1>
<div class="info"><?php echo h('工程：' . $po['project'] . '　計劃開工：' . $po['start_date'] . ($po['manager'] !== '' ? '　負責人：' . $po['manager'] : '') . '　打印日期：' . date('Y-m-d')); ?></div>
<div id="gt"></div></div>
<script>
var pageW = <?php echo $paper === 'A3' ? 1540 : 1080; ?>;
document.getElementById('pg').style.width = pageW + 'px';
var g = new PMGantt(document.getElementById('gt'), {print: true, width: pageW - 24});
g.load(<?php echo js_json($po); ?>, <?php echo js_json($tasks); ?>);
</script></body></html><?php
        exit;
    }
} catch (PmError $e) {
    fail($e->getMessage());
}
fail('未知操作');
