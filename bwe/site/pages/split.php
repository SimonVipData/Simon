<?php
/** 工程輔助 - 分屏：4 / 6 / 8 / 9 / 12 分屏工作台，每個分屏可選系統功能頁、天氣來源或自定義網址（用戶設置自動保存，管理員可設定默認） */
$srcs = array();
foreach (pm_menus() as $m) {
    if ($m['id'] === 'me') continue;
    foreach ($m['children'] as $c) {
        if ($c['page'] !== 'split') $srcs[] = array($c['page'], $c['title'], $m['title']);
    }
}
?>
<link rel="stylesheet" type="text/css" href="resource/css/pm.wall.css?v=<?php echo @filemtime(__DIR__ . '/../resource/css/pm.wall.css'); ?>"/>
<div class="wx-wall" id="<?php echo $uid; ?>_wall">
    <div class="wx-tools">
        <?php foreach (array(4, 6, 8, 9, 12) as $n): ?><span class="wx-lay" data-n="<?php echo $n; ?>"><?php echo $n; ?> 分屏</span><?php endforeach; ?>
        <a class="easyui-linkbutton" icon="icon-reload" plain="true" id="<?php echo $uid; ?>_reload">全部刷新</a>
        <a class="easyui-linkbutton" icon="icon-search" plain="true" id="<?php echo $uid; ?>_fs">全屏顯示</a>
        <a class="easyui-linkbutton" icon="icon-undo" plain="true" id="<?php echo $uid; ?>_reset">恢復默認</a>
        <?php if ($admin): ?>
        <a class="easyui-linkbutton" icon="icon-save" plain="true" id="<?php echo $uid; ?>_setdef">設為所有用戶默認</a>
        <a class="easyui-linkbutton" icon="icon-cancel" plain="true" id="<?php echo $uid; ?>_resetdef">清除管理員默認</a>
        <?php endif; ?>
        <span class="pm-note">每個分屏可點「設置」選擇菜單頁面或自定義網址；設置自動保存。</span>
    </div>
    <div class="wx-grid wx-l4" id="<?php echo $uid; ?>_grid"></div>
</div>
<script type="text/javascript" charset="utf-8" src="resource/js/pm.weather.js?v=<?php echo @filemtime(__DIR__ . '/../resource/js/pm.weather.js'); ?>"></script>
<script type="text/javascript" charset="utf-8" src="resource/js/pm.split.js?v=<?php echo @filemtime(__DIR__ . '/../resource/js/pm.split.js'); ?>"></script>
<script type="text/javascript">
$(function(){ PMSplit.init('#<?php echo $uid; ?>', <?php echo js_json($srcs); ?>); });
</script>
