<?php
/** 工程量清單：每個項目的 BQ 清單（vo_id = 0）與 VO 變更清單；普通用戶只能查閱所屬項目 */
require_once __DIR__ . '/../inc/config.php';
$act = param('act', 'items');
api_guard(false, !in_array($act, array('opts', 'items', 'vo_list', 'summary', 'export'), true));
$me = current_user();
$uid = (int)$me['id'];
menu_guard('bq');

function bq_vo_status() { return array('draft' => '草擬', 'submitted' => '已提交', 'approved' => '已批准', 'rejected' => '不批准'); }

function bq_project($pid) {
    if (!$pid || !db_val('SELECT 1 FROM pm_projects WHERE id = ?', array($pid))) throw new PmError('請選擇項目');
    if (!can_see_project($pid)) throw new PmError('您不屬於該項目');
}

function bq_vo($id, $pid = 0) {
    $vo = db_row('SELECT * FROM pm_vo WHERE id = ?', array($id));
    if (!$vo || !can_see_project($vo['project_id']) || ($pid && (int)$vo['project_id'] !== $pid)) throw new PmError('VO 不存在');
    return $vo;
}

function bq_num($v, $dec, $label) {
    $v = str_replace(',', '', trim((string)$v));
    if ($v === '') return '0';
    if (!preg_match('/^-?\d{1,12}(\.\d{1,' . $dec . '})?$/', $v)) throw new PmError($label . '格式不正確（最多 ' . $dec . ' 位小數）');
    return $v;
}

/** 清理並校驗一行清單數據 */
function bq_item_data($src, $isVo) {
    $d = array(
        'section' => mb_substr(trim((string)$src['section']), 0, 100), 'item_no' => mb_substr(trim((string)$src['item_no']), 0, 50),
        'description' => mb_substr(trim((string)$src['description']), 0, 5000), 'unit' => mb_substr(trim((string)$src['unit']), 0, 20),
        'qty' => bq_num($src['qty'], 3, '數量'), 'rate' => bq_num($src['rate'], 2, '單價'), 'remarks' => mb_substr(trim((string)$src['remarks']), 0, 255),
    );
    if ($d['description'] === '') throw new PmError('請填寫項目描述');
    if (!$isVo && (float)$d['qty'] < 0) throw new PmError('BQ 數量不能為負數（減項請在 VO 中錄入）');
    if ((float)$d['rate'] < 0) throw new PmError('單價不能為負數');
    $d['amount'] = round((float)$d['qty'] * (float)$d['rate'], 2);
    return $d;
}

function bq_where() {
    $pid = param_int('project_id');
    bq_project($pid);
    $vo = param_int('vo_id');
    if ($vo) bq_vo($vo, $pid);
    $where = array('b.project_id = ?', 'b.vo_id = ?');
    $args = array($pid, $vo);
    if (($s = param('section')) !== '') { $where[] = 'b.section = ?'; $args[] = $s; }
    if (($kw = param('keyword')) !== '') { $where[] = '(b.item_no LIKE ? OR b.description LIKE ? OR b.remarks LIKE ?)'; array_push($args, like_kw($kw), like_kw($kw), like_kw($kw)); }
    return array(implode(' AND ', $where), $args);
}

function bq_rows($w, $args, $limit, $offset) {
    return db_rows("SELECT b.*, COALESCE(NULLIF(u.real_name, ''), u.username) AS creator_name FROM pm_bq_items b LEFT JOIN pm_users u ON u.id = b.user_id
                    WHERE $w ORDER BY b.sort, b.id LIMIT $limit OFFSET $offset", $args);
}

function bq_next_sort($pid, $vo) {
    return (int)db_val('SELECT COALESCE(MAX(sort), 0) FROM pm_bq_items WHERE project_id = ? AND vo_id = ?', array($pid, $vo)) + 10;
}

try {
    if ($act === 'opts') {
        $projects = db_rows('SELECT p.id, p.code, p.name FROM pm_projects p WHERE ' . project_scope_sql('p.id') . ' ORDER BY p.id');
        json_out(array('ok' => true, 'projects' => $projects, 'status' => bq_vo_status(), 'admin' => is_admin()));
    }

    if ($act === 'items') {
        list($limit, $offset) = page_args();
        list($w, $args) = bq_where();
        $rows = bq_rows($w, $args, $limit, $offset);
        foreach ($rows as &$r) $r['can_edit'] = (int)$r['user_id'] === $uid || is_admin();
        unset($r);
        $sum = db_row("SELECT COUNT(*) AS c, COALESCE(SUM(b.amount), 0) AS a FROM pm_bq_items b WHERE $w", $args);
        $sections = array_column(db_rows("SELECT DISTINCT section FROM pm_bq_items WHERE project_id = ? AND vo_id = ? AND section <> '' ORDER BY section", array($args[0], $args[1])), 'section');
        json_out(array('total' => (int)$sum['c'], 'rows' => $rows, 'sections' => $sections,
            'footer' => array(array('description' => '合計（' . $sum['c'] . ' 項）', 'amount' => $sum['a']))));
    }

    if ($act === 'item_save') {
        $id = param_int('id');
        $pid = param_int('project_id');
        $vo = param_int('vo_id');
        bq_project($pid);
        if ($vo) bq_vo($vo, $pid);
        $d = bq_item_data($_POST, $vo > 0);
        $d['updated_at'] = now();
        db_tx(function () use (&$id, $pid, $vo, $d, $uid) {
            if ($id) {
                $row = db_row('SELECT * FROM pm_bq_items WHERE id = ? AND project_id = ? AND vo_id = ?', array($id, $pid, $vo));
                if (!$row) throw new PmError('記錄不存在');
                if ((int)$row['user_id'] !== $uid && !is_admin()) throw new PmError('只有錄入人或管理員可以修改');
                db_update('pm_bq_items', $d, $id);
            } else {
                $id = db_insert('pm_bq_items', $d + array('project_id' => $pid, 'vo_id' => $vo, 'sort' => bq_next_sort($pid, $vo), 'user_id' => $uid, 'created_at' => now()));
            }
        });
        ok('保存成功', array('id' => $id));
    }

    if ($act === 'item_import') {
        // 批量錄入：每行一項，以 Tab（從 Excel 複製）或 | 分隔：章節、編號、描述、單位、數量、單價、備註
        $pid = param_int('project_id');
        $vo = param_int('vo_id');
        bq_project($pid);
        if ($vo) bq_vo($vo, $pid);
        $lines = preg_split('/\r\n|\r|\n/', param('text'));
        $items = array();
        foreach ($lines as $i => $line) {
            if (trim($line) === '') continue;
            $c = strpos($line, "\t") !== false ? explode("\t", $line) : explode('|', $line);
            $c = array_pad(array_map('trim', $c), 7, '');
            if ($i === 0 && (strpos($c[2], '描述') !== false || strpos($c[4], '數量') !== false)) continue;
            try {
                $items[] = bq_item_data(array('section' => $c[0], 'item_no' => $c[1], 'description' => $c[2], 'unit' => $c[3], 'qty' => $c[4], 'rate' => $c[5], 'remarks' => $c[6]), $vo > 0);
            } catch (PmError $e) {
                throw new PmError('第 ' . ($i + 1) . ' 行：' . $e->getMessage());
            }
        }
        if (!$items) throw new PmError('沒有可錄入的數據');
        if (count($items) > 2000) throw new PmError('單次最多錄入 2000 行');
        db_tx(function () use ($items, $pid, $vo, $uid) {
            $sort = bq_next_sort($pid, $vo);
            foreach ($items as $d) {
                db_insert('pm_bq_items', $d + array('project_id' => $pid, 'vo_id' => $vo, 'sort' => $sort, 'user_id' => $uid, 'created_at' => now(), 'updated_at' => now()));
                $sort += 10;
            }
        });
        ok('已錄入 ' . count($items) . ' 項', array('count' => count($items)));
    }

    if ($act === 'item_delete') {
        $ids = array_values(array_filter(array_map('intval', explode(',', param('ids')))));
        if (!$ids) throw new PmError('請選擇記錄');
        db_tx(function () use ($ids, $uid) {
            foreach (db_rows('SELECT id, project_id, user_id FROM pm_bq_items WHERE id IN (' . implode(',', $ids) . ')') as $r) {
                if (!can_see_project($r['project_id'])) throw new PmError('記錄不存在');
                if ((int)$r['user_id'] !== $uid && !is_admin()) throw new PmError('只能刪除自己錄入的項目');
            }
            db_q('DELETE FROM pm_bq_items WHERE id IN (' . implode(',', $ids) . ')');
        });
        ok('刪除成功');
    }

    if ($act === 'item_move') {
        // 上移 / 下移：與相鄰項目交換排序
        $row = db_row('SELECT * FROM pm_bq_items WHERE id = ?', array(param_int('id')));
        if (!$row || !can_see_project($row['project_id'])) throw new PmError('記錄不存在');
        $up = param('dir') === 'up';
        $nb = db_row('SELECT id, sort FROM pm_bq_items WHERE project_id = ? AND vo_id = ? AND (sort ' . ($up ? '<' : '>') . ' ? OR (sort = ? AND id ' . ($up ? '<' : '>') . ' ?))
                      ORDER BY sort ' . ($up ? 'DESC' : 'ASC') . ', id ' . ($up ? 'DESC' : 'ASC') . ' LIMIT 1',
            array($row['project_id'], $row['vo_id'], $row['sort'], $row['sort'], $row['id']));
        if ($nb) {
            $a = (int)$row['sort']; $b = (int)$nb['sort'];
            if ($a === $b) $b = $up ? $a - 1 : $a + 1;
            db_update('pm_bq_items', array('sort' => $b), $row['id']);
            db_update('pm_bq_items', array('sort' => $a), $nb['id']);
        }
        ok('');
    }

    if ($act === 'vo_list') {
        $pid = param_int('project_id');
        bq_project($pid);
        $rows = db_rows("SELECT v.*, COALESCE(NULLIF(u.real_name, ''), u.username) AS creator_name,
                                (SELECT COUNT(*) FROM pm_bq_items b WHERE b.vo_id = v.id) AS cnt, (SELECT COALESCE(SUM(b.amount), 0) FROM pm_bq_items b WHERE b.vo_id = v.id) AS amount
                         FROM pm_vo v LEFT JOIN pm_users u ON u.id = v.user_id WHERE v.project_id = ? ORDER BY v.id", array($pid));
        $st = bq_vo_status();
        $tot = 0; $ok = 0;
        foreach ($rows as &$r) {
            $r['status_text'] = isset($st[$r['status']]) ? $st[$r['status']] : $r['status'];
            $r['can_edit'] = (int)$r['user_id'] === $uid || is_admin();
            $tot += $r['amount'];
            if ($r['status'] === 'approved') $ok += $r['amount'];
        }
        unset($r);
        json_out(array('total' => count($rows), 'rows' => $rows, 'footer' => array(array('title' => '合計（已批准 ' . number_format($ok, 2) . '）', 'amount' => $tot))));
    }

    if ($act === 'vo_save') {
        $id = param_int('id');
        $pid = param_int('project_id');
        bq_project($pid);
        $no = trim(param('vo_no'));
        if ($no === '') throw new PmError('請填寫 VO 編號');
        $status = param('status', 'draft');
        if (!isset(bq_vo_status()[$status])) throw new PmError('狀態不正確');
        $d = array('vo_no' => mb_substr($no, 0, 50), 'title' => mb_substr(trim(param('title')), 0, 255), 'vo_date' => date_or_null(param('vo_date')),
            'status' => $status, 'remarks' => mb_substr(param('remarks'), 0, 500), 'updated_at' => now());
        if ($d['title'] === '') throw new PmError('請填寫變更內容');
        if (db_val('SELECT id FROM pm_vo WHERE project_id = ? AND vo_no = ? AND id <> ?', array($pid, $d['vo_no'], $id))) throw new PmError('該項目已有相同的 VO 編號');
        if ($id) {
            $vo = bq_vo($id, $pid);
            if ((int)$vo['user_id'] !== $uid && !is_admin()) throw new PmError('只有創建人或管理員可以修改');
            db_update('pm_vo', $d, $id);
        } else {
            $id = db_insert('pm_vo', $d + array('project_id' => $pid, 'user_id' => $uid, 'created_at' => now()));
        }
        ok('保存成功', array('id' => $id));
    }

    if ($act === 'vo_delete') {
        $id = param_int('id');
        db_tx(function () use ($id, $uid) {
            $vo = bq_vo($id);
            if ((int)$vo['user_id'] !== $uid && !is_admin()) throw new PmError('只有創建人或管理員可以刪除');
            db_q('DELETE FROM pm_bq_items WHERE vo_id = ?', array($id));
            db_q('DELETE FROM pm_vo WHERE id = ?', array($id));
        });
        ok('刪除成功');
    }

    if ($act === 'summary') {
        // 匯總：BQ 原合同額（按章節）、VO 按狀態、修訂合同額 = BQ + 已批准 VO
        $pid = param_int('project_id');
        bq_project($pid);
        $sec = db_rows("SELECT section, COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS amount FROM pm_bq_items WHERE project_id = ? AND vo_id = 0 GROUP BY section ORDER BY section", array($pid));
        $vo = array();
        foreach (db_rows("SELECT v.status, COUNT(DISTINCT v.id) AS cnt, COALESCE(SUM(b.amount), 0) AS amount FROM pm_vo v LEFT JOIN pm_bq_items b ON b.vo_id = v.id
                          WHERE v.project_id = ? GROUP BY v.status", array($pid)) as $r) $vo[$r['status']] = $r;
        $bq = array_sum(array_column($sec, 'amount'));
        $approved = isset($vo['approved']) ? (float)$vo['approved']['amount'] : 0;
        json_out(array('ok' => true, 'sections' => $sec, 'vo' => $vo, 'status' => bq_vo_status(), 'bq' => round($bq, 2), 'approved' => round($approved, 2),
            'revised' => round($bq + $approved, 2)));
    }

    if ($act === 'export') {
        list($w, $args) = bq_where();
        $rows = bq_rows($w, $args, 20000, 0);
        $p = db_row('SELECT code, name FROM pm_projects WHERE id = ?', array($args[0]));
        $vo = $args[1] ? db_row('SELECT vo_no, title FROM pm_vo WHERE id = ?', array($args[1])) : null;
        $title = $p['code'] . ' ' . $p['name'] . ($vo ? ' - ' . $vo['vo_no'] . ' ' . $vo['title'] : ' - BQ 工程量清單');
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header("Content-Disposition: attachment; filename=\"bq.xls\"; filename*=UTF-8''" . rawurlencode(($vo ? $vo['vo_no'] : 'BQ') . '_' . $p['code'] . '_' . date('YmdHi') . '.xls'));
        echo "\xEF\xBB\xBF<html><head><meta http-equiv=\"Content-Type\" content=\"text/html; charset=utf-8\"/></head><body><table border=\"1\">";
        echo '<tr><th colspan="8">' . h($title) . '</th></tr><tr>';
        foreach (array('章節', '編號', '項目描述', '單位', '數量', '單價(MOP)', '合價(MOP)', '備註') as $t) echo '<th>' . h($t) . '</th>';
        echo '</tr>';
        $tot = 0;
        $txt = '<td style="mso-number-format:\'\@\';">';
        foreach ($rows as $r) {
            $tot += $r['amount'];
            echo '<tr>' . $txt . h($r['section']) . '</td>' . $txt . h($r['item_no']) . '</td>' . $txt . h($r['description']) . '</td>' . $txt . h($r['unit']) . '</td>'
                . '<td>' . h($r['qty']) . '</td><td style="mso-number-format:\'#,##0.00\';">' . h($r['rate']) . '</td><td style="mso-number-format:\'#,##0.00\';">' . h($r['amount']) . '</td>'
                . $txt . h($r['remarks']) . '</td></tr>';
        }
        echo '<tr><td colspan="6" style="text-align:right;"><b>合計</b></td><td style="mso-number-format:\'#,##0.00\';"><b>' . h(round($tot, 2)) . '</b></td><td></td></tr>';
        echo '</table></body></html>';
        exit;
    }
} catch (PmError $e) {
    fail($e->getMessage());
}
fail('未知操作');
