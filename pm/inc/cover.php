<?php
/**
 * 自定義封面模板：按審批類型代碼，定義封面標題、類型專屬欄位與聲明。
 * 欄位：key、label、type(text|textarea|date|check)、options（check 的選項）、wide（1 = 整行）
 * 固定欄位（工程、編號、日期、專業、致/由/副本、事由、內容、申報人、審批意見、結論）不在模板中。
 */
function cover_field_types() { return array('text' => '單行文字', 'textarea' => '多行文字', 'date' => '日期', 'check' => '勾選項'); }

/** 封面固定欄位（文件封面 JSON 中的鍵） */
function cover_fixed_keys() { return array('to', 'from', 'cc', 'subject', 'issue_date', 'contents', 'signer', 'sign_date', 'statement', 'remarks'); }

function cover_tpl_defaults() {
    $cat = array('key' => 'category', 'label' => '專業 Category', 'type' => 'check', 'wide' => 1,
        'options' => array('土木 Civil', '建築 Architectural', '機電 E&M', '屋宇設備 BS', '一般 General', '其它 Others'));
    $for = array('key' => 'submit_for', 'label' => '呈交以供 Submit For', 'type' => 'check', 'wide' => 1,
        'options' => array('備案 Record', '參考 Reference', '審批 Approval', '評論 Comment', '確認 Confirmation', '其它 Others'));
    $att = array('key' => 'attach', 'label' => '附件 Attachments', 'type' => 'check', 'wide' => 1,
        'options' => array('圖紙 Drawings', '文件 Documents', '技術資料 Technical data', '產品目錄 Catalogues', '計算書 Calculations', '樣板 Samples', '其它 Others'));
    $t = function ($key, $label, $type = 'text', $wide = 0, $options = array()) {
        return array('key' => $key, 'label' => $label, 'type' => $type, 'wide' => $wide, 'options' => $options);
    };
    $st = '茲證明以上資料符合合約及規範要求。We certify that the above complies with the contract and specification.';
    return array(
        'MST' => array('Method Statement', '施工方案呈交表', array($cat, $for, $att), $st),
        'MAT' => array('Materials Approval Form', '材料報審表', array($cat,
            $t('brand', '品牌 Brand'), $t('model', '型號 Model'), $t('origin', '產地 Origin'), $t('other_info', '其它資料 Others'),
            $t('compliance', '與規範比較 Compliance', 'check', 1, array('與規範相同 Same as specified', '未有規範 Not specified', '等同 Equivalent', '替代 Alternative')),
            $t('spec_ref', '規範條款 Spec. Clause', 'text', 1), $t('quantity', '數量 Quantity'), $t('delivery', '交貨日期 Delivery'), $att), $st),
        'RFI' => array('Request For Information', '資料申請表', array($cat,
            $t('doc_ref', '參考文件 Document Referred', 'text', 1), $t('enquiry', '查詢詳情 Details of Enquiry', 'textarea', 1),
            $t('rfi_impact', '備註 Remarks', 'check', 1, array('涉及費用增加 Cost Increase', '涉及工期增加 Time Increase', '其它 Others'))), $st),
        'RIN' => array('Request For Site Inspection Of Work', '現場工序驗收申請表', array($cat,
            $t('work_desc', '待檢查工程描述 Work Description', 'textarea', 1), $t('ready_time', '完成及待檢日期時間 Ready for Inspection'),
            $t('location', '工程位置 Location'), $t('drawing', '圖紙或示意圖 Drawing / Sketch', 'text', 1),
            $t('rin_check', '其它資料 Others', 'check', 1, array('施工過程中使用了重型機械或特殊設備 Heavy / special equipment used', '有配套施工方案和檢驗測試計劃 Method statement & ITP provided')),
            $t('next_act', '下一道工序 Next Activity', 'text', 1)), '承攬人已完成自檢（附自檢記錄）。The contractor has completed the self-inspection (records attached).'),
        'SUB' => array('Submittal', '文件呈交表', array($cat, $for, $att), $st),
        'DWG' => array('Drawing Submission', '圖則報審表', array($cat,
            $t('doc_kind', '參考文件 Document Referred', 'check', 1, array('圖則 Drawing', '計算 Calculation', '施工方案 Method Statement', '其它 Others')), $for, $att), $st),
        'TST' => array('Testing Report', '測試報告表', array($cat,
            $t('test_item', '檢測項目 Test Item', 'text', 1), $t('test_lab', '檢測機構 Laboratory'), $t('test_date', '檢測日期 Test Date', 'date'),
            $t('test_desc', '說明 Description', 'textarea', 1), $t('test_result', '檢測結果 Result', 'check', 1, array('合格 Pass', '不合格 Fail'))),
            '我方人員已經完成自檢，符合規範及相關要求。We have completed the self-inspection and the works comply with the specification.'),
    );
}

/** 寫入默認模板；$code 為 null 時寫入全部未存在的模板，否則恢復該模板為默認 */
function cover_tpl_seed($code = null) {
    $sort = 0;
    foreach (cover_tpl_defaults() as $c => $d) {
        $sort += 10;
        if ($code !== null && $c !== $code) continue;
        $data = array('title_en' => $d[0], 'title_cn' => $d[1], 'fields' => json_encode($d[2], JSON_UNESCAPED_UNICODE), 'statement' => $d[3], 'updated_at' => now());
        $id = db_val('SELECT id FROM pm_cover_tpl WHERE type_code = ?', array($c));
        if ($id && $code !== null) db_update('pm_cover_tpl', $data, $id);
        elseif (!$id) db_insert('pm_cover_tpl', $data + array('type_code' => $c, 'status' => 1, 'sort' => $sort));
    }
}

/** 校驗並清理模板欄位 JSON */
function cover_fields_clean($json) {
    $in = json_decode((string)$json, true);
    if (!is_array($in)) throw new PmError('模板欄位格式不正確');
    if (count($in) > 40) throw new PmError('模板欄位最多 40 個');
    $out = array(); $keys = array();
    foreach ($in as $f) {
        if (!is_array($f)) continue;
        $label = mb_substr(trim((string)(isset($f['label']) ? $f['label'] : '')), 0, 100);
        if ($label === '') throw new PmError('欄位名稱不能為空');
        $type = isset($f['type']) && isset(cover_field_types()[$f['type']]) ? $f['type'] : 'text';
        $key = isset($f['key']) ? preg_replace('/[^a-z0-9_]/', '', strtolower((string)$f['key'])) : '';
        if ($key === '' || in_array($key, cover_fixed_keys(), true) || isset($keys[$key])) {
            $n = 1;
            while (isset($keys['f' . $n]) || in_array('f' . $n, array_column($in, 'key'), true)) $n++;
            $key = 'f' . $n;
        }
        $key = substr($key, 0, 30);
        $keys[$key] = true;
        $opts = array();
        if ($type === 'check') {
            foreach ((array)(isset($f['options']) ? $f['options'] : array()) as $o) {
                $o = mb_substr(trim(str_replace(',', '，', (string)$o)), 0, 100);
                if ($o !== '' && !in_array($o, $opts, true)) $opts[] = $o;
            }
            if (!$opts) throw new PmError('勾選項「' . $label . '」至少須有一個選項');
            if (count($opts) > 20) throw new PmError('勾選項「' . $label . '」最多 20 個選項');
        }
        $out[] = array('key' => $key, 'label' => $label, 'type' => $type, 'wide' => !empty($f['wide']) || $type === 'check' || $type === 'textarea' ? 1 : 0, 'options' => $opts);
    }
    return $out;
}

/** 審批類型的封面模板（已停用或不存在返回 null） */
function cover_tpl_for($typeCode) {
    if ($typeCode === '' || $typeCode === null) return null;
    $t = db_row('SELECT * FROM pm_cover_tpl WHERE type_code = ? AND status = 1', array($typeCode));
    if (!$t) return null;
    $t['fields'] = json_decode((string)$t['fields'], true);
    if (!is_array($t['fields'])) $t['fields'] = array();
    return $t;
}
