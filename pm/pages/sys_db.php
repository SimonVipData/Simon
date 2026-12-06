<?php /** 數據庫管理：備份與恢復 */ ?>
<div id="<?php echo $uid; ?>_tb" class="search-div">
    <div class="search-toolbar">
        <span style="float:left;">
            <a class="easyui-linkbutton" icon="icon-save" plain="true" id="<?php echo $uid; ?>_backup">立即備份</a>
            <a class="easyui-linkbutton" icon="icon-undo" plain="true" id="<?php echo $uid; ?>_restore">恢復所選備份</a>
            <a class="easyui-linkbutton" icon="icon-redo" plain="true" id="<?php echo $uid; ?>_upload">上傳備份文件並恢復</a>
            <a class="easyui-linkbutton" icon="icon-print" plain="true" id="<?php echo $uid; ?>_down">下載</a>
            <a class="easyui-linkbutton" icon="icon-remove" plain="true" id="<?php echo $uid; ?>_del">刪除</a>
            <a class="easyui-linkbutton" icon="icon-reload" plain="true" id="<?php echo $uid; ?>_reload">刷新</a>
            <a class="easyui-linkbutton" icon="icon-edit" plain="true" id="<?php echo $uid; ?>_auto">設置自動</a>
            <span id="<?php echo $uid; ?>_autost" style="line-height:28px;padding-left:6px;"></span>
        </span>
        <span style="float:right;color:#888;line-height:28px;padding-right:8px;">備份範圍：本程序全部數據表（不含已上傳的附件文件）</span>
    </div>
</div>
<table id="<?php echo $uid; ?>_dg" toolbar="#<?php echo $uid; ?>_tb"></table>
<script type="text/javascript">
$(function(){
    var U = '#<?php echo $uid; ?>', dg = U + '_dg';
    PM.grid(dg, {
        url: 'api/db.php?act=list', pagination: false,
        columns: [[
            {field: 'name', title: '備份文件', width: 340},
            {field: 'size', title: '大小', width: 100, align: 'center', formatter: PM.fileSize},
            {field: 'time', title: '備份時間', width: 160, align: 'center'},
            {field: 'remark', title: '備註', width: 200, align: 'center'}
        ]]
    });
    function afterRestore() {
        $.messager.alert('提示', '數據恢復成功，頁面將重新載入。', 'info', function(){ window.location.reload(); });
    }
    $(U + '_backup').click(function(){
        PM.post('api/db.php?act=backup', {}, function(){ PM.reload(dg); });
    });
    $(U + '_restore').click(function(){
        var r = PM.selected(dg);
        if (r) PM.confirm('確定將數據庫恢復到備份「' + r.name + '」嗎？當前數據將被覆蓋（恢復前會自動備份當前數據）。', function(){
            PM.post('api/db.php?act=restore', {name: r.name}, afterRestore);
        });
    });
    $(U + '_upload').click(function(){
        PM.form({
            title: '上傳備份文件並恢復', width: 560, okText: '上傳並恢復', url: 'api/db.php?act=restore',
            fields: [{name: 'file', label: '備份文件', type: 'file', accept: '.sql', required: true, hint: '僅支持本程序生成的 .sql 備份文件；恢復將覆蓋當前數據（恢復前會自動備份）。'}],
            onOk: afterRestore
        });
    });
    $(U + '_down').click(function(){
        var r = PM.selected(dg);
        if (r) window.location.href = 'api/db.php?act=download&name=' + encodeURIComponent(r.name);
    });
    $(U + '_del').click(function(){
        var r = PM.selected(dg);
        if (r) PM.confirm('確定刪除備份「' + r.name + '」嗎？', function(){
            PM.post('api/db.php?act=delete', {name: r.name}, function(){ PM.reload(dg); });
        });
    });
    $(U + '_reload').click(function(){ PM.reload(dg); loadAuto(); });
    var WD = '日一二三四五六', auto = null;
    function autoText(c) {
        if (c.mode === 'week') return '每星期' + $.map(c.wdays, function (d) { return WD.charAt(d); }).join('、') + ' ' + c.time;
        if (c.mode === 'month') return '每月 ' + c.mdays.join('、') + ' 號 ' + c.time;
        return '每 ' + c.every + (c.unit === 'hour' ? ' 小時' : ' 天');
    }
    function loadAuto() {
        $.getJSON('api/db.php', {act: 'auto_get'}, function (r) {
            if (!r || !r.ok) return;
            auto = r;
            var c = r.cfg, $s = $(U + '_autost').empty();
            if (+c.on) {
                $s.append($('<b style="color:#2e8b57;"/>').text('自動備份：開（' + autoText(c) + '）'))
                  .append(document.createTextNode('　下次：' + (r.next || '-') + '　上次：' + (r.last || '-')));
            } else {
                $s.append($('<b style="color:#888;"/>').text('自動備份：關（手動備份）'));
            }
        });
    }
    loadAuto();
    $(U + '_auto').click(function(){
        if (!auto) return;
        var c = auto.cfg, $w;
        function chk(cls, v, text, on) {
            return $('<label style="display:inline-block;min-width:44px;margin:0 6px 2px 0;font-weight:normal;"/>')
                .append($('<input type="checkbox" style="margin:0 3px 0 0;"/>').addClass(cls).val(v).prop('checked', on)).append(document.createTextNode(text));
        }
        PM.form({
            title: '設置自動備份', width: 620, url: 'api/db.php?act=auto_save',
            fields: [{name: 'cfg', label: '自動備份', type: 'custom', render: function ($el) {
                $w = $('<div class="pm-autobk"/>').appendTo($el);
                var radio = function (name, v, text, on) {
                    return $('<label style="margin-right:14px;font-weight:normal;"/>').append($('<input type="radio" style="margin:0 3px 0 0;"/>').attr('name', name).val(v).prop('checked', on)).append(document.createTextNode(text));
                };
                $('<div style="margin-bottom:8px;"/>').append(radio('ab_on', '0', '關：手動備份', !+c.on)).append(radio('ab_on', '1', '開：自動備份', !!+c.on)).appendTo($w);
                var $set = $('<div class="pm-ab-set" style="border:1px solid #ddd;padding:8px;"/>').appendTo($w);
                var $wk = $('<div style="padding:4px 0 2px 20px;"/>'), $mo = $('<div style="padding:4px 0 2px 20px;"/>'), $ev = $('<div style="padding:4px 0 2px 20px;"/>');
                for (var d = 1; d <= 7; d++) chk('ab-wd', d % 7, '星期' + WD.charAt(d % 7), $.inArray(d % 7, c.wdays) >= 0).appendTo($wk);
                for (var m = 1; m <= 31; m++) chk('ab-md', m, m + '號', $.inArray(m, c.mdays) >= 0).appendTo($mo);
                $('<div class="pm-form-hint"/>').text('選 29–31 號時，沒有這一天的月份在當月最後一天備份。').appendTo($mo);
                $ev.append('每 ').append($('<input type="number" class="ab-every" min="1" style="width:70px;"/>').val(c.every))
                   .append(' ').append($('<select class="ab-unit"><option value="hour">小時</option><option value="day">天</option></select>').val(c.unit))
                   .append(' 自動備份一次（從保存設置或上次自動備份起計）');
                $set.append($('<div/>').append(radio('ab_mode', 'week', '每星期幾', c.mode === 'week'))).append($wk)
                    .append($('<div/>').append(radio('ab_mode', 'month', '每月幾號', c.mode === 'month'))).append($mo)
                    .append($('<div/>').append(radio('ab_mode', 'every', '自定義頻率', c.mode === 'every'))).append($ev);
                $('<div class="ab-timerow" style="margin-top:8px;"/>').append('備份時間（時:分）：').append($('<input type="time" class="ab-time" style="width:110px;"/>').val(c.time)).appendTo($set);
                $('<div style="margin-top:8px;"/>').append('保留最近 ').append($('<input type="number" class="ab-keep" min="0" style="width:70px;"/>').val(c.keep))
                    .append(' 份自動備份（0 = 全部保留；手動備份不會被自動刪除）').appendTo($set);
                $('<div class="pm-form-hint" style="margin-top:6px;"/>').text('到時間後，在有用戶使用系統時自動執行備份（備註為「自動備份」）；如需在無人使用時也準時備份，可在寶塔「計劃任務」中每 5 分鐘執行一次：php ' + <?php echo js_json(APP_ROOT . '/cron.php'); ?>).appendTo($set);
                function sync() {
                    var on = $w.find('[name=ab_on]:checked').val() === '1', mode = $w.find('[name=ab_mode]:checked').val();
                    $set.toggle(on);
                    $wk.toggle(mode === 'week'); $mo.toggle(mode === 'month'); $ev.toggle(mode === 'every');
                    $w.find('.ab-timerow').toggle(mode !== 'every');
                }
                $w.on('change', 'input[type=radio]', sync);
                sync();
            }, getValue: function () {
                var g = function (cls) { return $w.find(cls + ':checked').map(function () { return +this.value; }).get(); };
                return JSON.stringify({
                    on: $w.find('[name=ab_on]:checked').val() === '1' ? 1 : 0, mode: $w.find('[name=ab_mode]:checked').val(),
                    wdays: g('.ab-wd'), mdays: g('.ab-md'), time: $w.find('.ab-time').val(),
                    every: +$w.find('.ab-every').val(), unit: $w.find('.ab-unit').val(), keep: +$w.find('.ab-keep').val()
                });
            }}],
            onOk: loadAuto
        });
    });
});
</script>
