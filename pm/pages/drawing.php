<?php
/** 工程管理 - 查看圖紙：打開系統中或本機的 PDF / DWG，支持放大縮小、平移、翻頁，單屏 / 左右 / 上下分屏對照 */
$files = array();
foreach (explode(',', param('f')) as $f) if (preg_match('/^(file|doc|docf):\d+$/', $f)) $files[] = $f;
$v = function ($f) { return @filemtime(__DIR__ . '/../resource/js/' . $f); };
?>
<style>
.dv-root{position:absolute;left:0;top:0;right:0;bottom:0;display:flex;flex-direction:column;background:#eef1f5;}
.dv-root:fullscreen{width:100%;height:100%;}
.dv-top{padding:4px 6px;border-bottom:1px solid #d5dbe3;background:#f7f9fb;line-height:26px;}
.dv-top .dv-lb{display:inline-block;padding:0 10px;margin-right:4px;border:1px solid #c9d1dc;border-radius:3px;cursor:pointer;background:#fff;}
.dv-top .dv-lb.on{background:#1565c0;color:#fff;border-color:#1565c0;}
.dv-top .pm-note{margin-left:8px;color:#888;}
.dv-panes{flex:1;display:flex;min-height:0;}
.dv-panes.dv-lv{flex-direction:column;}
.dv-panes.dv-l1 .dv-pane:nth-child(n+2){display:none;}
.dv-pane{flex:1;display:flex;flex-direction:column;min-width:0;min-height:0;border:1px solid #c9d1dc;margin:2px;background:#fff;}
.dv-bar{padding:3px 4px;background:#f3f5f8;border-bottom:1px solid #d5dbe3;line-height:24px;white-space:nowrap;overflow-x:auto;overflow-y:hidden;}
.dv-bar .dv-b{display:inline-block;padding:0 7px;margin:0 2px;border:1px solid #c9d1dc;border-radius:3px;background:#fff;cursor:pointer;color:#333;text-decoration:none;font-weight:normal;}
.dv-bar .dv-b:hover{background:#e3edf9;}
.dv-bar .dv-name{display:inline-block;max-width:260px;overflow:hidden;text-overflow:ellipsis;vertical-align:top;margin:0 6px;font-weight:bold;color:#1f3b5c;}
.dv-bar .dv-zoom{display:inline-block;min-width:46px;text-align:center;color:#555;}
.dv-bar .dv-pg{width:34px;text-align:center;padding:0 2px;height:20px;margin:0 2px;}
.dv-bar .dv-lay{height:24px;max-width:150px;margin:0 2px;}
.dv-view{flex:1;position:relative;overflow:hidden;min-height:0;background:#525659;}
.dv-view canvas{position:absolute;left:0;top:0;cursor:grab;}
.dv-view canvas:active{cursor:grabbing;}
.dv-msg{position:absolute;left:50%;top:40%;transform:translate(-50%,-50%);max-width:86%;padding:14px 18px;background:rgba(255,255,255,.94);border-radius:6px;color:#333;text-align:center;line-height:24px;box-shadow:0 2px 8px rgba(0,0,0,.25);}
.dv-msg span{color:#888;font-size:12px;}
@media (max-width:767px){.dv-top .pm-note{display:none;}.dv-bar .dv-name{max-width:120px;}}
</style>
<div class="dv-root" id="<?php echo $uid; ?>_dv">
    <div class="dv-top">
        <span class="dv-lb" data-lay="1">單屏</span><span class="dv-lb" data-lay="h">左右分屏</span><span class="dv-lb" data-lay="v">上下分屏</span>
        <span class="dv-lb" data-dv="fs">全屏</span>
        <span class="pm-note">支持 PDF、DWG（AutoCAD R14–2018 以上格式）；滾輪或雙指縮放，拖動平移，雙擊適合窗口。DWG 為網頁解析顯示，字體、填充圖案、外部參照可能與 AutoCAD 略有不同。</span>
    </div>
    <div class="dv-panes dv-l1"></div>
</div>
<script type="text/javascript" charset="utf-8" src="resource/js/pm.cad.js?v=<?php echo $v('pm.cad.js'); ?>"></script>
<script type="text/javascript" charset="utf-8" src="resource/js/pm.drawing.js?v=<?php echo $v('pm.drawing.js'); ?>"></script>
<script type="text/javascript">
$(function(){ PMDraw.init('#<?php echo $uid; ?>_dv', {files: <?php echo js_json($files); ?>, ver: '<?php echo $v('pm.cad.js') . '-' . $v('pm.dwg.worker.js'); ?>'}); });
</script>
