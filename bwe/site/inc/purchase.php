<?php
/** 材料采購共享邏輯 */

/**
 * 生成指定月份的下一張采購單號（PO-YYYYMM-NNN）。
 * 必須在數據庫事務中調用；pm_purchase.sn 的唯一索引同時防止並發重號。
 * $month 僅用於內部調用與回歸測試，留空時使用當前月份。
 */
function po_next_no($month = null) {
    $month = $month === null || $month === '' ? date('Ym') : (string)$month;
    if (!preg_match('/^\d{6}$/', $month)) throw new PmError('采購單月份無效');
    $prefix = 'PO-' . $month . '-';
    $max = 0;
    foreach (db_rows('SELECT sn FROM pm_purchase WHERE sn LIKE ? FOR UPDATE', array($prefix . '%')) as $r) {
        if (preg_match('/-(\d+)$/', $r['sn'], $m)) $max = max($max, (int)$m[1]);
    }
    return $prefix . str_pad($max + 1, 3, '0', STR_PAD_LEFT);
}
