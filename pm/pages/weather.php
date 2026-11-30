<?php
/** 工程輔助 - 天氣預測：澳門天氣 4 / 6 / 8 分屏牆（每個分屏可選來源；用戶設置自動保存，管理員可設定默認）
 *  solo=來源代碼：只顯示單個來源（供「分屏」頁嵌入） */
$solo = preg_match('/^[a-z0-9_]{1,30}$/', param('solo')) ? param('solo') : '';
?>
<link rel="stylesheet" type="text/css" href="resource/css/pm.wall.css?v=<?php echo @filemtime(__DIR__ . '/../resource/css/pm.wall.css'); ?>"/>
<div class="wx-wall<?php echo $solo ? ' wx-solo' : ''; ?>" id="<?php echo $uid; ?>_wall">
    <div class="wx-tools">
        <span class="wx-lay" data-n="4">4 分屏</span><span class="wx-lay" data-n="6">6 分屏</span><span class="wx-lay" data-n="8">8 分屏</span>
        <a class="easyui-linkbutton" icon="icon-reload" plain="true" id="<?php echo $uid; ?>_reload">全部刷新</a>
        <a class="easyui-linkbutton" icon="icon-search" plain="true" id="<?php echo $uid; ?>_fs">全屏顯示</a>
        <a class="easyui-linkbutton" icon="icon-undo" plain="true" id="<?php echo $uid; ?>_reset">恢復默認</a>
        <?php if ($admin): ?>
        <a class="easyui-linkbutton" icon="icon-save" plain="true" id="<?php echo $uid; ?>_setdef">設為所有用戶默認</a>
        <a class="easyui-linkbutton" icon="icon-cancel" plain="true" id="<?php echo $uid; ?>_resetdef">清除管理員默認</a>
        <?php endif; ?>
        <span class="pm-note">每個分屏可點「設置」更換來源；設置自動保存。網頁無法顯示時請點「新窗口」。</span>
    </div>
    <div class="wx-grid wx-l4" id="<?php echo $uid; ?>_grid"></div>
</div>
<script type="text/javascript" charset="utf-8" src="resource/js/pm.weather.js?v=<?php echo @filemtime(__DIR__ . '/../resource/js/pm.weather.js'); ?>"></script>
<script type="text/javascript">
$(function(){ PMWeather.init('#<?php echo $uid; ?>', <?php echo js_json($solo); ?>); });
</script>
