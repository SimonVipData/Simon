<?php
/**
 * 詢價報價：
 * - 報價：給客戶的報價單（現場考察記錄 + 報價明細），因設計變更等產生多個版本
 * - 詢價：按項目 BQ 向多家供應商 / 分包商詢價，每個版本記錄各家回覆單價並比價
 * 普通用戶只能查閱所屬項目的記錄（未指定項目的報價單僅創建人與管理員可見）；修改、刪除限創建人與管理員
 */
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/files.php';
$act = param('act', 'q_list');
api_guard(false, !in_array($act, array('opts', 'q_list', 'q_vers', 'qi_list', 'q_export', 'q_print', 'i_list', 'i_vers', 'ii_list', 'vd_list', 'compare', 'i_export', 'bq_items'), true));
$me = current_user();
$uid = (int)$me['id'];
menu_guard('quote');

function qt_status() { return array('draft' => '草擬', 'sent' => '已發出', 'accepted' => '已接受', 'rejected' => '已拒絕'); }
function qt_vd_status() { return array('pending' => '待回覆', 'replied' => '已回覆', 'declined' => '不報價'); }

function qt_num($v, $dec, $label, $neg = false) {
    $v = str_replace(',', '', trim((string)$v));
    if ($v === '') return '0';
    if (!preg_match('/^-?\d{1,12}(\.\d{1,' . $dec . '})?$/', $v)) throw new PmError($label . '格式不正確（最多 ' . $dec . ' 位小數）');
    if (!$neg && (float)$v < 0) throw new PmError($label . '不能為負數');
    return $v;
}

/** 年度流水編號：QT-202612-001 / IQ-202612-001，三位數每年重新計數 */
function qt_next_no($table, $col, $prefix) {
    $y = date('Y');
    $max = 0;
    foreach (db_rows("SELECT `$col` AS n FROM `$table` WHERE `$col` LIKE ?", array($prefix . '-' . $y . '%')) as $r) {
        if (preg_match('/-(\d+)$/', $r['n'], $m)) $max = max($max, (int)$m[1]);
    }
    return $prefix . '-' . date('Ym') . '-' . str_pad($max + 1, 3, '0', STR_PAD_LEFT);
}

function qt_can_see_quote($q) {
    return (int)$q['project_id'] ? can_see_project($q['project_id']) : ((int)$q['user_id'] === (int)current_user()['id'] || is_admin());
}

function qt_quote($id, $edit = false) {
    $q = db_row('SELECT * FROM pm_quote WHERE id = ?', array($id));
    if (!$q || !qt_can_see_quote($q)) throw new PmError('報價單不存在');
    if ($edit && (int)$q['user_id'] !== (int)current_user()['id'] && !is_admin()) throw new PmError('只有創建人或管理員可以修改');
    return $q;
}

function qt_inq($id, $edit = false) {
    $q = db_row('SELECT * FROM pm_inq WHERE id = ?', array($id));
    if (!$q || !can_see_project($q['project_id'])) throw new PmError('詢價單不存在');
    if ($edit && (int)$q['user_id'] !== (int)current_user()['id'] && !is_admin()) throw new PmError('只有創建人或管理員可以修改');
    return $q;
}

/** 版本：$t = 'q' 報價 / 'i' 詢價；返回 [版本, 主單, 是否最新版本] */
function qt_ver($t, $vid, $edit = false) {
    $vt = $t === 'q' ? 'pm_quote_ver' : 'pm_inq_ver';
    $fk = $t === 'q' ? 'quote_id' : 'inq_id';
    $v = db_row("SELECT * FROM `$vt` WHERE id = ?", array($vid));
    if (!$v) throw new PmError('版本不存在');
    $head = $t === 'q' ? qt_quote($v[$fk], $edit) : qt_inq($v[$fk], $edit);
    $latest = (int)db_val("SELECT MAX(ver) FROM `$vt` WHERE `$fk` = ?", array($v[$fk])) === (int)$v['ver'];
    return array($v, $head, $latest);
}

function qt_ver_latest_edit($t, $vid) {
    list($v, $head, $latest) = qt_ver($t, $vid, true);
    if (!$latest) throw new PmError('舊版本不能修改，請在最新版本上修改或新建版本');
    return array($v, $head);
}

function qt_item_data($src, $withRate) {
    $d = array(
        'section' => mb_substr(trim((string)(isset($src['section']) ? $src['section'] : '')), 0, 100),
        'item_no' => mb_substr(trim((string)(isset($src['item_no']) ? $src['item_no'] : '')), 0, 50),
        'description' => mb_substr(trim((string)(isset($src['description']) ? $src['description'] : '')), 0, 5000),
        'unit' => mb_substr(trim((string)(isset($src['unit']) ? $src['unit'] : '')), 0, 20),
        'qty' => qt_num(isset($src['qty']) ? $src['qty'] : '', 3, '數量', true),
        'remarks' => mb_substr(trim((string)(isset($src['remarks']) ? $src['remarks'] : '')), 0, 255),
    );
    if ($d['description'] === '') throw new PmError('請填寫項目描述');
    if ($withRate) {
        $d['rate'] = qt_num(isset($src['rate']) ? $src['rate'] : '', 2, '單價');
        $d['amount'] = round((float)$d['qty'] * (float)$d['rate'], 2);
    }
    return $d;
}

function qt_item_table($t) { return $t === 'q' ? 'pm_quote_item' : 'pm_inq_item'; }

function qt_next_sort($t, $vid) {
    return (int)db_val('SELECT COALESCE(MAX(sort), 0) FROM `' . qt_item_table($t) . '` WHERE ver_id = ?', array($vid)) + 10;
}

/** 報價版本金額：小計、管理費及利潤、折扣、總價 */
function qt_quote_total($v) {
    $sub = (float)db_val('SELECT COALESCE(SUM(amount), 0) FROM pm_quote_item WHERE ver_id = ?', array($v['id']));
    $mk = round($sub * (float)$v['markup_pct'] / 100, 2);
    return array('subtotal' => round($sub, 2), 'markup' => $mk, 'discount' => (float)$v['discount'], 'total' => round($sub + $mk - (float)$v['discount'], 2));
}

/** 詢價版本比價數據 */
function qt_compare($vid) {
    $items = db_rows('SELECT * FROM pm_inq_item WHERE ver_id = ? ORDER BY sort, id', array($vid));
    $vendors = db_rows("SELECT v.*, p.name AS party_name, p.kind AS party_kind, p.contact, p.phone FROM pm_inq_vendor v LEFT JOIN pm_ledger_party p ON p.id = v.party_id
                        WHERE v.ver_id = ? ORDER BY v.id", array($vid));
    $prices = array();
    if ($vendors) {
        foreach (db_rows('SELECT * FROM pm_inq_price WHERE vendor_id IN (' . implode(',', array_map('intval', array_column($vendors, 'id'))) . ')') as $r) {
            $prices[(int)$r['vendor_id']][(int)$r['item_id']] = (float)$r['rate'];
        }
    }
    $low = array();
    foreach ($vendors as &$vd) {
        $vd['total'] = 0;
        $vd['priced'] = 0;
        foreach ($items as $it) {
            if (!isset($prices[(int)$vd['id']][(int)$it['id']])) continue;
            $vd['priced']++;
            $vd['total'] += round($prices[(int)$vd['id']][(int)$it['id']] * (float)$it['qty'], 2);
        }
        $vd['total'] = round($vd['total'], 2);
    }
    unset($vd);
    foreach ($items as $it) {
        $best = null;
        foreach ($vendors as $vd) {
            if ($vd['status'] !== 'replied' || !isset($prices[(int)$vd['id']][(int)$it['id']])) continue;
            $r = $prices[(int)$vd['id']][(int)$it['id']];
            if ($r > 0 && ($best === null || $r < $best)) $best = $r;
        }
        $low[(int)$it['id']] = $best;
    }
    $bestTotal = null;
    foreach ($vendors as $vd) {
        if ($vd['status'] === 'replied' && $vd['priced'] === count($items) && $vd['total'] > 0 && ($bestTotal === null || $vd['total'] < $bestTotal)) $bestTotal = $vd['total'];
    }
    return array('items' => $items, 'vendors' => $vendors, 'prices' => $prices, 'low' => $low, 'best_total' => $bestTotal);
}

function qt_xls_head($fname) {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header("Content-Disposition: attachment; filename=\"export.xls\"; filename*=UTF-8''" . rawurlencode($fname . '_' . date('YmdHi') . '.xls'));
    echo "\xEF\xBB\xBF<html><head><meta http-equiv=\"Content-Type\" content=\"text/html; charset=utf-8\"/></head><body><table border=\"1\">";
}

function qt_projects() {
    return db_rows('SELECT p.id, p.code, p.name FROM pm_projects p WHERE ' . project_scope_sql('p.id') . ' ORDER BY p.id');
}

/** 通用：明細增刪改、排序、批量錄入、從 BQ 導入 */
function qt_items_act($t, $act, $uid) {
    $tb = qt_item_table($t);
    $withRate = $t === 'q';
    if ($act === 'list') {
        $vid = param_int('ver_id');
        list($v, $head, $latest) = qt_ver($t, $vid);
        $rows = db_rows("SELECT * FROM `$tb` WHERE ver_id = ? ORDER BY sort, id", array($vid));
        $out = array('total' => count($rows), 'rows' => $rows, 'latest' => $latest);
        if ($withRate) {
            $tt = qt_quote_total($v);
            $out['footer'] = array(
                array('description' => '小計', 'amount' => $tt['subtotal']),
                array('description' => '管理費及利潤（' . (float)$v['markup_pct'] . '%）', 'amount' => $tt['markup']),
                array('description' => '折扣', 'amount' => -$tt['discount']),
                array('description' => '報價總額', 'amount' => $tt['total']));
        }
        json_out($out);
    }
    if ($act === 'save') {
        $vid = param_int('ver_id');
        qt_ver_latest_edit($t, $vid);
        $id = param_int('id');
        $d = qt_item_data($_POST, $withRate);
        if ($id) {
            if (!db_val("SELECT 1 FROM `$tb` WHERE id = ? AND ver_id = ?", array($id, $vid))) throw new PmError('記錄不存在');
            db_update($tb, $d, $id);
        } else {
            $id = db_insert($tb, $d + array('ver_id' => $vid, 'sort' => qt_next_sort($t, $vid)));
        }
        ok('保存成功', array('id' => $id));
    }
    if ($act === 'import') {
        $vid = param_int('ver_id');
        qt_ver_latest_edit($t, $vid);
        $items = array();
        foreach (preg_split('/\r\n|\r|\n/', param('text')) as $i => $line) {
            if (trim($line) === '') continue;
            $c = strpos($line, "\t") !== false ? explode("\t", $line) : explode('|', $line);
            $c = array_pad(array_map('trim', $c), 7, '');
            if ($i === 0 && (strpos($c[2], '描述') !== false || strpos($c[4], '數量') !== false)) continue;
            $src = $withRate
                ? array('section' => $c[0], 'item_no' => $c[1], 'description' => $c[2], 'unit' => $c[3], 'qty' => $c[4], 'rate' => $c[5], 'remarks' => $c[6])
                : array('section' => $c[0], 'item_no' => $c[1], 'description' => $c[2], 'unit' => $c[3], 'qty' => $c[4], 'remarks' => $c[5]);
            try { $items[] = qt_item_data($src, $withRate); } catch (PmError $e) { throw new PmError('第 ' . ($i + 1) . ' 行：' . $e->getMessage()); }
        }
        if (!$items) throw new PmError('沒有可錄入的數據');
        if (count($items) > 2000) throw new PmError('單次最多錄入 2000 行');
        db_tx(function () use ($items, $tb, $t, $vid) {
            $sort = qt_next_sort($t, $vid);
            foreach ($items as $d) { db_insert($tb, $d + array('ver_id' => $vid, 'sort' => $sort)); $sort += 10; }
        });
        ok('已錄入 ' . count($items) . ' 項', array('count' => count($items)));
    }
    if ($act === 'from_bq') {
        // 從項目 BQ（vo_id = 0）或指定 VO 導入；報價同時帶入單價
        $vid = param_int('ver_id');
        list($v, $head) = qt_ver_latest_edit($t, $vid);
        $pid = (int)$head['project_id'] ?: param_int('project_id');
        if (!$pid || !can_see_project($pid)) throw new PmError('請選擇項目');
        $ids = array_values(array_filter(array_map('intval', explode(',', param('bq_ids')))));
        if (!$ids) throw new PmError('請選擇 BQ 項目');
        $rows = db_rows('SELECT * FROM pm_bq_items WHERE project_id = ? AND id IN (' . implode(',', $ids) . ') ORDER BY vo_id, sort, id', array($pid));
        if (!$rows) throw new PmError('請選擇 BQ 項目');
        $rate = param_int('with_rate');
        db_tx(function () use ($rows, $tb, $t, $vid, $withRate, $rate) {
            $sort = qt_next_sort($t, $vid);
            foreach ($rows as $r) {
                $d = array('ver_id' => $vid, 'section' => $r['section'], 'item_no' => $r['item_no'], 'description' => (string)$r['description'], 'unit' => $r['unit'],
                    'qty' => $r['qty'], 'remarks' => $r['remarks'], 'sort' => $sort);
                if ($withRate) { $d['rate'] = $rate ? $r['rate'] : 0; $d['amount'] = $rate ? $r['amount'] : 0; } else { $d['bq_id'] = $r['id']; }
                db_insert($tb, $d);
                $sort += 10;
            }
        });
        ok('已導入 ' . count($rows) . ' 項', array('count' => count($rows)));
    }
    if ($act === 'delete') {
        $vid = param_int('ver_id');
        qt_ver_latest_edit($t, $vid);
        $ids = array_values(array_filter(array_map('intval', explode(',', param('ids')))));
        if (!$ids) throw new PmError('請選擇記錄');
        $in = implode(',', $ids);
        db_tx(function () use ($tb, $t, $in, $vid) {
            if ($t === 'i') db_q("DELETE pr FROM pm_inq_price pr JOIN pm_inq_item it ON it.id = pr.item_id WHERE it.ver_id = ? AND it.id IN ($in)", array($vid));
            db_q("DELETE FROM `$tb` WHERE ver_id = ? AND id IN ($in)", array($vid));
        });
        ok('刪除成功');
    }
    if ($act === 'move') {
        $vid = param_int('ver_id');
        qt_ver_latest_edit($t, $vid);
        $row = db_row("SELECT * FROM `$tb` WHERE id = ? AND ver_id = ?", array(param_int('id'), $vid));
        if (!$row) throw new PmError('記錄不存在');
        $up = param('dir') === 'up';
        $nb = db_row("SELECT id, sort FROM `$tb` WHERE ver_id = ? AND (sort " . ($up ? '<' : '>') . ' ? OR (sort = ? AND id ' . ($up ? '<' : '>') . ' ?))
                      ORDER BY sort ' . ($up ? 'DESC' : 'ASC') . ', id ' . ($up ? 'DESC' : 'ASC') . ' LIMIT 1', array($vid, $row['sort'], $row['sort'], $row['id']));
        if ($nb) {
            $a = (int)$row['sort']; $b = (int)$nb['sort'];
            if ($a === $b) $b = $up ? $a - 1 : $a + 1;
            db_update($tb, array('sort' => $b), $row['id']);
            db_update($tb, array('sort' => $a), $nb['id']);
        }
        ok('');
    }
}

try {
    if ($act === 'opts') {
        json_out(array('ok' => true, 'projects' => qt_projects(),
            'customers' => db_rows('SELECT id, company_name AS name FROM pm_customers ORDER BY company_name'),
            'parties' => db_rows("SELECT id, kind, name FROM pm_ledger_party WHERE kind IN ('supplier', 'sub') ORDER BY kind, name"),
            'status' => qt_status(), 'vd_status' => qt_vd_status(), 'admin' => is_admin(), 'uid' => $uid));
    }

    if ($act === 'bq_items') {
        $pid = param_int('project_id');
        if (!$pid || !can_see_project($pid)) throw new PmError('請選擇項目');
        json_out(array('ok' => true, 'rows' => db_rows("SELECT b.id, b.vo_id, COALESCE(v.vo_no, '') AS vo_no, b.section, b.item_no, b.description, b.unit, b.qty, b.rate
            FROM pm_bq_items b LEFT JOIN pm_vo v ON v.id = b.vo_id WHERE b.project_id = ? ORDER BY b.vo_id, b.sort, b.id", array($pid))));
    }

    /* ---------- 報價 ---------- */
    if ($act === 'q_list') {
        list($limit, $offset) = page_args();
        $where = array('((q.project_id = 0 AND (q.user_id = ? OR ?)) OR (q.project_id > 0 AND ' . project_scope_sql('q.project_id') . '))');
        $args = array($uid, is_admin() ? 1 : 0);
        if (($p = param_int('project_id')) > 0) { $where[] = 'q.project_id = ?'; $args[] = $p; }
        if (($c = param_int('customer_id')) > 0) { $where[] = 'q.customer_id = ?'; $args[] = $c; }
        if (($kw = param('keyword')) !== '') { $where[] = '(q.quote_no LIKE ? OR q.title LIKE ? OR q.customer_name LIKE ? OR c.company_name LIKE ?)'; array_push($args, like_kw($kw), like_kw($kw), like_kw($kw), like_kw($kw)); }
        $lv = '(SELECT MAX(v2.ver) FROM pm_quote_ver v2 WHERE v2.quote_id = q.id)';
        if (($s = param('status')) !== '') { $where[] = "EXISTS (SELECT 1 FROM pm_quote_ver v3 WHERE v3.quote_id = q.id AND v3.ver = $lv AND v3.status = ?)"; $args[] = $s; }
        $w = implode(' AND ', $where);
        $from = "FROM pm_quote q LEFT JOIN pm_customers c ON c.id = q.customer_id LEFT JOIN pm_projects p ON p.id = q.project_id LEFT JOIN pm_users u ON u.id = q.user_id WHERE $w";
        $rows = db_rows("SELECT q.*, COALESCE(c.company_name, q.customer_name) AS cust, p.code AS project_code, p.name AS project_name,
                                COALESCE(NULLIF(u.real_name, ''), u.username) AS creator_name, $lv AS ver $from ORDER BY q.id DESC LIMIT $limit OFFSET $offset", $args);
        $st = qt_status();
        foreach ($rows as &$r) {
            if ((string)$r['cust'] === '') $r['cust'] = $r['customer_name'];
            $v = db_row('SELECT * FROM pm_quote_ver WHERE quote_id = ? AND ver = ?', array($r['id'], $r['ver']));
            $r['ver_id'] = $v ? (int)$v['id'] : 0;
            $r['status'] = $v ? $v['status'] : '';
            $r['status_text'] = $v && isset($st[$v['status']]) ? $st[$v['status']] : '';
            $r['total'] = $v ? qt_quote_total($v)['total'] : 0;
            $r['can_edit'] = (int)$r['user_id'] === $uid || is_admin();
        }
        unset($r);
        $fmap = files_map('quote', array_column($rows, 'id'));
        foreach ($rows as &$r) $r['files'] = isset($fmap[(int)$r['id']]['att']) ? $fmap[(int)$r['id']]['att'] : array();
        unset($r);
        json_out(array('total' => (int)db_val("SELECT COUNT(*) $from", $args), 'rows' => $rows));
    }

    if ($act === 'q_save') {
        $id = param_int('id');
        $pid = param_int('project_id');
        if ($pid && !can_see_project($pid)) throw new PmError('您不屬於該項目');
        $cid = param_int('customer_id');
        $cname = mb_substr(trim(param('customer_name')), 0, 255);
        if ($cid) {
            $cn = db_val('SELECT company_name FROM pm_customers WHERE id = ?', array($cid));
            if ($cn === null) throw new PmError('客戶不存在');
            $cname = $cn;
        }
        if ($cname === '') throw new PmError('請選擇或填寫客戶');
        $d = array('customer_id' => $cid, 'customer_name' => $cname, 'project_id' => $pid, 'title' => mb_substr(trim(param('title')), 0, 255),
            'site_date' => date_or_null(param('site_date')), 'site_notes' => mb_substr(param('site_notes'), 0, 20000), 'updated_at' => now());
        if ($d['title'] === '') throw new PmError('請填寫報價標題');
        $files = files_collect('f_att');
        db_tx(function () use (&$id, $d, $uid, $files) {
            if ($id) {
                qt_quote($id, true);
                db_update('pm_quote', $d, $id);
                $ids = files_del_param();
                if ($ids) files_delete('quote', $id, $ids);
            } else {
                $id = db_insert('pm_quote', $d + array('quote_no' => qt_next_no('pm_quote', 'quote_no', 'QT'), 'user_id' => $uid, 'created_at' => now()));
                db_insert('pm_quote_ver', array('quote_id' => $id, 'ver' => 1, 'ver_date' => date('Y-m-d'), 'status' => 'draft', 'reason' => '初版',
                    'user_id' => $uid, 'created_at' => now(), 'updated_at' => now()));
            }
            files_store($files, 'quote', $id, 'att', $uid);
        });
        ok('保存成功', array('id' => $id));
    }

    if ($act === 'q_delete') {
        $id = param_int('id');
        qt_quote($id, true);
        db_tx(function () use ($id) {
            db_q('DELETE i FROM pm_quote_item i JOIN pm_quote_ver v ON v.id = i.ver_id WHERE v.quote_id = ?', array($id));
            db_q('DELETE FROM pm_quote_ver WHERE quote_id = ?', array($id));
            db_q('DELETE FROM pm_quote WHERE id = ?', array($id));
            files_delete('quote', $id);
        });
        ok('刪除成功');
    }

    if ($act === 'q_vers') {
        $q = qt_quote(param_int('quote_id'));
        $rows = db_rows("SELECT v.*, COALESCE(NULLIF(u.real_name, ''), u.username) AS creator_name, (SELECT COUNT(*) FROM pm_quote_item i WHERE i.ver_id = v.id) AS cnt
                         FROM pm_quote_ver v LEFT JOIN pm_users u ON u.id = v.user_id WHERE v.quote_id = ? ORDER BY v.ver", array($q['id']));
        $st = qt_status();
        $prev = null;
        foreach ($rows as &$r) {
            $r += qt_quote_total($r);
            $r['status_text'] = isset($st[$r['status']]) ? $st[$r['status']] : $r['status'];
            $r['diff'] = $prev === null ? null : round($r['total'] - $prev, 2);
            $prev = $r['total'];
        }
        unset($r);
        json_out(array('total' => count($rows), 'rows' => $rows, 'can_edit' => (int)$q['user_id'] === $uid || is_admin()));
    }

    if ($act === 'qv_save') {
        list($v) = qt_ver('q', param_int('id'), true);
        $st = param('status', 'draft');
        if (!isset(qt_status()[$st])) throw new PmError('狀態不正確');
        $mk = qt_num(param('markup_pct'), 2, '管理費及利潤百分比');
        if ((float)$mk > 1000) throw new PmError('管理費及利潤百分比不正確');
        db_update('pm_quote_ver', array('ver_date' => date_or_null(param('ver_date')), 'status' => $st, 'reason' => mb_substr(trim(param('reason')), 0, 500),
            'markup_pct' => $mk, 'discount' => qt_num(param('discount'), 2, '折扣'), 'remarks' => mb_substr(param('remarks'), 0, 5000), 'updated_at' => now()), $v['id']);
        ok('保存成功');
    }

    if ($act === 'qv_new' || $act === 'iv_new') {
        // 新建版本：複製最新版本的明細（詢價同時複製詢價單位，回覆清空）
        $t = $act === 'qv_new' ? 'q' : 'i';
        $hid = param_int($t === 'q' ? 'quote_id' : 'inq_id');
        $t === 'q' ? qt_quote($hid, true) : qt_inq($hid, true);
        $reason = mb_substr(trim(param('reason')), 0, 500);
        if ($reason === '') throw new PmError('請填寫變更原因');
        $vt = $t === 'q' ? 'pm_quote_ver' : 'pm_inq_ver';
        $fk = $t === 'q' ? 'quote_id' : 'inq_id';
        $nid = db_tx(function () use ($t, $hid, $reason, $uid, $vt, $fk) {
            $last = db_row("SELECT * FROM `$vt` WHERE `$fk` = ? ORDER BY ver DESC LIMIT 1 FOR UPDATE", array($hid));
            $d = array($fk => $hid, 'ver' => (int)$last['ver'] + 1, 'ver_date' => date('Y-m-d'), 'reason' => $reason, 'user_id' => $uid, 'created_at' => now(), 'updated_at' => now());
            if ($t === 'q') $d += array('status' => 'draft', 'markup_pct' => $last['markup_pct'], 'discount' => $last['discount'], 'remarks' => $last['remarks']);
            else $d += array('due_date' => null);
            $nid = db_insert($vt, $d);
            $tb = qt_item_table($t);
            $cols = $t === 'q' ? 'section, item_no, description, unit, qty, rate, amount, remarks, sort' : 'bq_id, section, item_no, description, unit, qty, remarks, sort';
            db_q("INSERT INTO `$tb` (ver_id, $cols) SELECT ?, $cols FROM `$tb` WHERE ver_id = ? ORDER BY sort, id", array($nid, $last['id']));
            if ($t === 'i') db_q("INSERT INTO pm_inq_vendor (ver_id, party_id, status, updated_at) SELECT ?, party_id, 'pending', ? FROM pm_inq_vendor WHERE ver_id = ?", array($nid, now(), $last['id']));
            return $nid;
        });
        ok('已新建版本', array('id' => $nid));
    }

    if ($act === 'qv_delete' || $act === 'iv_delete') {
        $t = $act === 'qv_delete' ? 'q' : 'i';
        list($v, $head, $latest) = qt_ver($t, param_int('id'), true);
        $vt = $t === 'q' ? 'pm_quote_ver' : 'pm_inq_ver';
        if (!$latest || (int)$v['ver'] === 1) throw new PmError('只能刪除最新版本，且不能刪除初版');
        db_tx(function () use ($t, $v, $vt) {
            if ($t === 'i') {
                foreach (db_rows('SELECT id FROM pm_inq_vendor WHERE ver_id = ?', array($v['id'])) as $vd) {
                    db_q('DELETE FROM pm_inq_price WHERE vendor_id = ?', array($vd['id']));
                    files_delete('inq_vendor', (int)$vd['id']);
                }
                db_q('DELETE FROM pm_inq_vendor WHERE ver_id = ?', array($v['id']));
            }
            db_q('DELETE FROM `' . qt_item_table($t) . '` WHERE ver_id = ?', array($v['id']));
            db_q("DELETE FROM `$vt` WHERE id = ?", array($v['id']));
        });
        ok('刪除成功');
    }

    if (preg_match('/^(q|i)i_(list|save|import|from_bq|delete|move)$/', $act, $m)) qt_items_act($m[1], $m[2], $uid);

    if ($act === 'q_export' || $act === 'q_print') {
        list($v, $q) = qt_ver('q', param_int('ver_id'));
        $items = db_rows('SELECT * FROM pm_quote_item WHERE ver_id = ? ORDER BY sort, id', array($v['id']));
        $tt = qt_quote_total($v);
        $p = (int)$q['project_id'] ? db_row('SELECT code, name FROM pm_projects WHERE id = ?', array($q['project_id'])) : null;
        $cust = $q['customer_id'] ? (db_val('SELECT company_name FROM pm_customers WHERE id = ?', array($q['customer_id'])) ?: $q['customer_name']) : $q['customer_name'];
        $verNo = 'V' . $v['ver'];
        $mf = function ($n) { return number_format((float)$n, 2); };
        if ($act === 'q_export') {
            qt_xls_head($q['quote_no'] . '_' . $verNo);
            echo '<tr><th colspan="7">' . h($q['quote_no'] . ' ' . $verNo . ' ' . $q['title']) . '</th></tr>';
            echo '<tr><td colspan="7">' . h('客戶：' . $cust . ($p ? '　項目：' . $p['code'] . ' ' . $p['name'] : '') . '　日期：' . $v['ver_date']) . '</td></tr><tr>';
            foreach (array('章節', '編號', '項目描述', '單位', '數量', '單價(MOP)', '合價(MOP)') as $c) echo '<th>' . h($c) . '</th>';
            echo '</tr>';
            $txt = '<td style="mso-number-format:\'\@\';">';
            $num = '<td style="mso-number-format:\'#,##0.00\';">';
            foreach ($items as $r) {
                echo '<tr>' . $txt . h($r['section']) . '</td>' . $txt . h($r['item_no']) . '</td>' . $txt . h($r['description']) . '</td>' . $txt . h($r['unit']) . '</td><td>'
                    . h((float)$r['qty']) . '</td>' . $num . h($r['rate']) . '</td>' . $num . h($r['amount']) . '</td></tr>';
            }
            foreach (array('小計' => $tt['subtotal'], '管理費及利潤（' . (float)$v['markup_pct'] . '%）' => $tt['markup'], '折扣' => -$tt['discount'], '報價總額' => $tt['total']) as $k => $n) {
                echo '<tr><td colspan="6" style="text-align:right;"><b>' . h($k) . '</b></td>' . $num . '<b>' . h($n) . '</b></td></tr>';
            }
            echo '</table></body></html>';
            exit;
        }
        header('Content-Type: text/html; charset=utf-8');
        ?><!DOCTYPE html><html><head><meta charset="utf-8"/><title><?php echo h($q['quote_no'] . ' ' . $verNo); ?> 報價單</title>
<style>
@page{size:A4 portrait;margin:12mm;}
body{font-family:"Microsoft JhengHei","PingFang TC",Arial,sans-serif;font-size:12px;color:#000;margin:0;background:#eee;}
.page{width:186mm;margin:10px auto;background:#fff;padding:10mm 12mm;box-sizing:border-box;}
h1{font-size:20px;text-align:center;margin:0 0 4px;}h2{font-size:13px;text-align:center;margin:0 0 10px;font-weight:normal;}
table{width:100%;border-collapse:collapse;margin-bottom:8px;}th,td{border:1px solid #000;padding:4px 5px;vertical-align:top;}
th{background:#f0f0f0;}.r{text-align:right;}.c{text-align:center;}.info td{border:none;padding:2px 0;}
.bar{text-align:center;margin:10px;}@media print{body{background:#fff;}.page{margin:0;width:auto;padding:0;}.bar{display:none;}}
</style></head><body><div class="bar"><button onclick="window.print()">打印 / 另存為 PDF</button></div><div class="page">
<h1>報價單 Quotation</h1><h2><?php echo h($q['title']); ?></h2>
<table class="info"><tr><td>報價編號：<?php echo h($q['quote_no']); ?>　版本：<?php echo h($verNo); ?></td><td class="r">日期：<?php echo h($v['ver_date']); ?></td></tr>
<tr><td>客戶：<?php echo h($cust); ?></td><td class="r"><?php echo $p ? h('項目：' . $p['code'] . ' ' . $p['name']) : ''; ?></td></tr></table>
<table><tr><th style="width:8%">編號</th><th>項目描述</th><th style="width:7%">單位</th><th style="width:9%">數量</th><th style="width:13%">單價(MOP)</th><th style="width:15%">合價(MOP)</th></tr>
<?php $sec = null; foreach ($items as $r): if ($r['section'] !== $sec && $r['section'] !== ''): $sec = $r['section']; ?>
<tr><td colspan="6"><b><?php echo h($sec); ?></b></td></tr>
<?php endif; ?>
<tr><td class="c"><?php echo h($r['item_no']); ?></td><td><?php echo nl2br(h($r['description'])); ?></td><td class="c"><?php echo h($r['unit']); ?></td>
<td class="r"><?php echo h((float)$r['qty']); ?></td><td class="r"><?php echo $mf($r['rate']); ?></td><td class="r"><?php echo $mf($r['amount']); ?></td></tr>
<?php endforeach; ?>
<tr><td colspan="5" class="r">小計 Subtotal</td><td class="r"><?php echo $mf($tt['subtotal']); ?></td></tr>
<?php if ((float)$v['markup_pct']): ?><tr><td colspan="5" class="r">管理費及利潤 OH&amp;P（<?php echo h((float)$v['markup_pct']); ?>%）</td><td class="r"><?php echo $mf($tt['markup']); ?></td></tr><?php endif; ?>
<?php if ((float)$v['discount']): ?><tr><td colspan="5" class="r">折扣 Discount</td><td class="r">-<?php echo $mf($tt['discount']); ?></td></tr><?php endif; ?>
<tr><td colspan="5" class="r"><b>報價總額 Total (MOP)</b></td><td class="r"><b><?php echo $mf($tt['total']); ?></b></td></tr></table>
<?php if (trim((string)$v['remarks']) !== ''): ?><table><tr><th style="text-align:left">備註 / 條款 Remarks</th></tr><tr><td><?php echo nl2br(h($v['remarks'])); ?></td></tr></table><?php endif; ?>
<table class="info" style="margin-top:30px;"><tr><td style="width:50%">報價人：____________________</td><td>客戶確認：____________________</td></tr></table>
</div></body></html><?php
        exit;
    }

    /* ---------- 詢價 ---------- */
    if ($act === 'i_list') {
        list($limit, $offset) = page_args();
        $where = array(project_scope_sql('q.project_id'));
        $args = array();
        if (($p = param_int('project_id')) > 0) { $where[] = 'q.project_id = ?'; $args[] = $p; }
        if (($kw = param('keyword')) !== '') { $where[] = '(q.inq_no LIKE ? OR q.title LIKE ?)'; array_push($args, like_kw($kw), like_kw($kw)); }
        $w = implode(' AND ', $where);
        $from = "FROM pm_inq q LEFT JOIN pm_projects p ON p.id = q.project_id LEFT JOIN pm_users u ON u.id = q.user_id WHERE $w";
        $rows = db_rows("SELECT q.*, p.code AS project_code, p.name AS project_name, COALESCE(NULLIF(u.real_name, ''), u.username) AS creator_name,
                                (SELECT MAX(v.ver) FROM pm_inq_ver v WHERE v.inq_id = q.id) AS ver $from ORDER BY q.id DESC LIMIT $limit OFFSET $offset", $args);
        foreach ($rows as &$r) {
            $v = db_row('SELECT * FROM pm_inq_ver WHERE inq_id = ? AND ver = ?', array($r['id'], $r['ver']));
            $r['ver_id'] = $v ? (int)$v['id'] : 0;
            $r['due_date'] = $v ? $v['due_date'] : null;
            $r['vendors'] = (int)db_val('SELECT COUNT(*) FROM pm_inq_vendor WHERE ver_id = ?', array($r['ver_id']));
            $r['replied'] = (int)db_val("SELECT COUNT(*) FROM pm_inq_vendor WHERE ver_id = ? AND status = 'replied'", array($r['ver_id']));
            $r['awarded'] = $v && $v['awarded_id'] ? db_val('SELECT p.name FROM pm_inq_vendor d JOIN pm_ledger_party p ON p.id = d.party_id WHERE d.id = ?', array($v['awarded_id'])) : '';
            $r['can_edit'] = (int)$r['user_id'] === $uid || is_admin();
        }
        unset($r);
        json_out(array('total' => (int)db_val("SELECT COUNT(*) $from", $args), 'rows' => $rows));
    }

    if ($act === 'i_save') {
        $id = param_int('id');
        $pid = param_int('project_id');
        if (!$pid || !db_val('SELECT 1 FROM pm_projects WHERE id = ?', array($pid))) throw new PmError('請選擇項目');
        if (!can_see_project($pid)) throw new PmError('您不屬於該項目');
        $d = array('project_id' => $pid, 'title' => mb_substr(trim(param('title')), 0, 255), 'remarks' => mb_substr(param('remarks'), 0, 5000), 'updated_at' => now());
        if ($d['title'] === '') throw new PmError('請填寫詢價標題');
        db_tx(function () use (&$id, $d, $uid) {
            if ($id) {
                $q = qt_inq($id, true);
                if ((int)$q['project_id'] !== $d['project_id'] && db_val('SELECT 1 FROM pm_inq_item i JOIN pm_inq_ver v ON v.id = i.ver_id WHERE v.inq_id = ? AND i.bq_id > 0 LIMIT 1', array($id))) {
                    throw new PmError('已從 BQ 導入項目的詢價單不能更換項目');
                }
                db_update('pm_inq', $d, $id);
            } else {
                $id = db_insert('pm_inq', $d + array('inq_no' => qt_next_no('pm_inq', 'inq_no', 'IQ'), 'user_id' => $uid, 'created_at' => now()));
                db_insert('pm_inq_ver', array('inq_id' => $id, 'ver' => 1, 'ver_date' => date('Y-m-d'), 'due_date' => date_or_null(param('due_date')), 'reason' => '初版',
                    'user_id' => $uid, 'created_at' => now(), 'updated_at' => now()));
            }
        });
        ok('保存成功', array('id' => $id));
    }

    if ($act === 'i_delete') {
        $id = param_int('id');
        qt_inq($id, true);
        db_tx(function () use ($id) {
            foreach (db_rows('SELECT d.id FROM pm_inq_vendor d JOIN pm_inq_ver v ON v.id = d.ver_id WHERE v.inq_id = ?', array($id)) as $vd) {
                db_q('DELETE FROM pm_inq_price WHERE vendor_id = ?', array($vd['id']));
                db_q('DELETE FROM pm_inq_vendor WHERE id = ?', array($vd['id']));
                files_delete('inq_vendor', (int)$vd['id']);
            }
            db_q('DELETE i FROM pm_inq_item i JOIN pm_inq_ver v ON v.id = i.ver_id WHERE v.inq_id = ?', array($id));
            db_q('DELETE FROM pm_inq_ver WHERE inq_id = ?', array($id));
            db_q('DELETE FROM pm_inq WHERE id = ?', array($id));
        });
        ok('刪除成功');
    }

    if ($act === 'i_vers') {
        $q = qt_inq(param_int('inq_id'));
        $rows = db_rows("SELECT v.*, COALESCE(NULLIF(u.real_name, ''), u.username) AS creator_name, (SELECT COUNT(*) FROM pm_inq_item i WHERE i.ver_id = v.id) AS cnt,
                                (SELECT COUNT(*) FROM pm_inq_vendor d WHERE d.ver_id = v.id) AS vendors, (SELECT COUNT(*) FROM pm_inq_vendor d WHERE d.ver_id = v.id AND d.status = 'replied') AS replied,
                                (SELECT p.name FROM pm_inq_vendor d JOIN pm_ledger_party p ON p.id = d.party_id WHERE d.id = v.awarded_id) AS awarded
                         FROM pm_inq_ver v LEFT JOIN pm_users u ON u.id = v.user_id WHERE v.inq_id = ? ORDER BY v.ver", array($q['id']));
        foreach ($rows as &$r) { $c = qt_compare($r['id']); $r['best_total'] = $c['best_total']; }
        unset($r);
        json_out(array('total' => count($rows), 'rows' => $rows, 'can_edit' => (int)$q['user_id'] === $uid || is_admin(), 'project_id' => (int)$q['project_id']));
    }

    if ($act === 'iv_save') {
        list($v) = qt_ver('i', param_int('id'), true);
        $aw = param_int('awarded_id');
        if ($aw && !db_val('SELECT 1 FROM pm_inq_vendor WHERE id = ? AND ver_id = ?', array($aw, $v['id']))) throw new PmError('選定單位不在本版本的詢價名單中');
        db_update('pm_inq_ver', array('ver_date' => date_or_null(param('ver_date')), 'due_date' => date_or_null(param('due_date')), 'reason' => mb_substr(trim(param('reason')), 0, 500),
            'awarded_id' => $aw, 'updated_at' => now()), $v['id']);
        ok('保存成功');
    }

    if ($act === 'vd_list' || $act === 'compare') {
        list($v, $q, $latest) = qt_ver('i', param_int('ver_id'));
        $c = qt_compare($v['id']);
        $st = qt_vd_status();
        $fmap = files_map('inq_vendor', array_column($c['vendors'], 'id'));
        foreach ($c['vendors'] as &$vd) {
            $vd['status_text'] = isset($st[$vd['status']]) ? $st[$vd['status']] : $vd['status'];
            $vd['files'] = isset($fmap[(int)$vd['id']]['att']) ? $fmap[(int)$vd['id']]['att'] : array();
            $vd['awarded'] = (int)$vd['id'] === (int)$v['awarded_id'];
        }
        unset($vd);
        if ($act === 'vd_list') json_out(array('total' => count($c['vendors']), 'rows' => $c['vendors'], 'latest' => $latest));
        $c['ok'] = true;
        $c['latest'] = $latest;
        $c['awarded_id'] = (int)$v['awarded_id'];
        $c['prices'] = (object)array_map(function ($a) { return (object)$a; }, $c['prices']);
        $c['low'] = (object)$c['low'];
        json_out($c);
    }

    if ($act === 'vd_add') {
        list($v) = qt_ver_latest_edit('i', param_int('ver_id'));
        $ids = array_values(array_filter(array_map('intval', explode(',', param('party_ids')))));
        if (!$ids) throw new PmError('請選擇供應商或分包商');
        $n = 0;
        foreach (db_rows("SELECT id FROM pm_ledger_party WHERE kind IN ('supplier', 'sub') AND id IN (" . implode(',', $ids) . ')') as $p) {
            if (db_val('SELECT 1 FROM pm_inq_vendor WHERE ver_id = ? AND party_id = ?', array($v['id'], $p['id']))) continue;
            db_insert('pm_inq_vendor', array('ver_id' => $v['id'], 'party_id' => $p['id'], 'status' => 'pending', 'updated_at' => now()));
            $n++;
        }
        ok('已加入 ' . $n . ' 家', array('count' => $n));
    }

    if ($act === 'vd_delete') {
        $vd = db_row('SELECT * FROM pm_inq_vendor WHERE id = ?', array(param_int('id')));
        if (!$vd) throw new PmError('記錄不存在');
        list($v) = qt_ver_latest_edit('i', $vd['ver_id']);
        db_tx(function () use ($vd, $v) {
            db_q('DELETE FROM pm_inq_price WHERE vendor_id = ?', array($vd['id']));
            db_q('DELETE FROM pm_inq_vendor WHERE id = ?', array($vd['id']));
            if ((int)$v['awarded_id'] === (int)$vd['id']) db_update('pm_inq_ver', array('awarded_id' => 0), $v['id']);
            files_delete('inq_vendor', (int)$vd['id']);
        });
        ok('刪除成功');
    }

    if ($act === 'vd_reply') {
        // 錄入回覆：rates 為 JSON {item_id: 單價}，空值表示未報價
        $vd = db_row('SELECT * FROM pm_inq_vendor WHERE id = ?', array(param_int('id')));
        if (!$vd) throw new PmError('記錄不存在');
        list($v) = qt_ver_latest_edit('i', $vd['ver_id']);
        $st = param('status', 'replied');
        if (!isset(qt_vd_status()[$st])) throw new PmError('狀態不正確');
        $rates = json_decode(param('rates', '{}'), true);
        if (!is_array($rates)) $rates = array();
        $valid = array_flip(array_map('intval', array_column(db_rows('SELECT id FROM pm_inq_item WHERE ver_id = ?', array($v['id'])), 'id')));
        $clean = array();
        foreach ($rates as $iid => $r) {
            if (!isset($valid[(int)$iid]) || trim((string)$r) === '') continue;
            $clean[(int)$iid] = qt_num($r, 2, '單價');
        }
        $files = files_collect('f_att');
        db_tx(function () use ($vd, $st, $clean, $files, $uid) {
            db_update('pm_inq_vendor', array('status' => $st, 'reply_date' => date_or_null(param('reply_date')) ?: ($st === 'pending' ? null : date('Y-m-d')),
                'remarks' => mb_substr(param('remarks'), 0, 500), 'updated_at' => now()), $vd['id']);
            db_q('DELETE FROM pm_inq_price WHERE vendor_id = ?', array($vd['id']));
            foreach ($clean as $iid => $r) db_insert('pm_inq_price', array('vendor_id' => $vd['id'], 'item_id' => $iid, 'rate' => $r));
            $ids = files_del_param();
            if ($ids) files_delete('inq_vendor', (int)$vd['id'], $ids);
            files_store($files, 'inq_vendor', (int)$vd['id'], 'att', $uid);
        });
        ok('保存成功');
    }

    if ($act === 'i_export') {
        list($v, $q) = qt_ver('i', param_int('ver_id'));
        $c = qt_compare($v['id']);
        $p = db_row('SELECT code, name FROM pm_projects WHERE id = ?', array($q['project_id']));
        $n = count($c['vendors']);
        qt_xls_head($q['inq_no'] . '_V' . $v['ver'] . '_比價');
        echo '<tr><th colspan="' . (6 + 2 * $n) . '">' . h($q['inq_no'] . ' V' . $v['ver'] . ' ' . $q['title'] . ' - ' . $p['code'] . ' ' . $p['name'] . ' 比價表') . '</th></tr><tr>';
        foreach (array('章節', '編號', '項目描述', '單位', '數量', '備註') as $t) echo '<th rowspan="2">' . h($t) . '</th>';
        foreach ($c['vendors'] as $vd) echo '<th colspan="2">' . h($vd['party_name'] . ((int)$vd['id'] === (int)$v['awarded_id'] ? '（選定）' : '')) . '</th>';
        echo '</tr><tr>';
        foreach ($c['vendors'] as $vd) echo '<th>單價</th><th>合價</th>';
        echo '</tr>';
        $txt = '<td style="mso-number-format:\'\@\';">';
        $num = 'mso-number-format:\'#,##0.00\';';
        foreach ($c['items'] as $it) {
            echo '<tr>' . $txt . h($it['section']) . '</td>' . $txt . h($it['item_no']) . '</td>' . $txt . h($it['description']) . '</td>' . $txt . h($it['unit']) . '</td><td>' . h((float)$it['qty']) . '</td>' . $txt . h($it['remarks']) . '</td>';
            foreach ($c['vendors'] as $vd) {
                $r = isset($c['prices'][(int)$vd['id']][(int)$it['id']]) ? $c['prices'][(int)$vd['id']][(int)$it['id']] : null;
                $lowc = $r !== null && $c['low'][(int)$it['id']] !== null && $r == $c['low'][(int)$it['id']] ? 'background:#d9f2d9;' : '';
                echo $r === null ? '<td></td><td></td>' : '<td style="' . $num . $lowc . '">' . h($r) . '</td><td style="' . $num . $lowc . '">' . h(round($r * (float)$it['qty'], 2)) . '</td>';
            }
            echo '</tr>';
        }
        echo '<tr><td colspan="6" style="text-align:right;"><b>總價</b></td>';
        foreach ($c['vendors'] as $vd) echo '<td></td><td style="' . $num . ($c['best_total'] !== null && $vd['total'] == $c['best_total'] ? 'background:#d9f2d9;' : '') . '"><b>' . h($vd['total']) . '</b></td>';
        echo '</tr></table></body></html>';
        exit;
    }
} catch (PmError $e) {
    fail($e->getMessage());
}
fail('未知操作');
