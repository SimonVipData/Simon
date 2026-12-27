<?php
/** 工程實務 - 查看圖紙：打開系統中或本機的 PDF / DWG / SketchUp SKP / Revit RVT，支持放大縮小、平移、翻頁，1–16 分屏對照，標注、測量 */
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
.dv-top .dv-g{display:inline-block;white-space:nowrap;margin-right:8px;}
.dv-top .dv-gt{color:#666;margin-right:2px;}
.dv-top .dv-col{width:30px;height:22px;padding:0 1px;vertical-align:middle;border:1px solid #c9d1dc;background:#fff;cursor:pointer;}
.dv-top .dv-lw{height:24px;vertical-align:middle;}
.dv-top .dv-hint{display:block;color:#1565c0;font-size:12px;line-height:18px;min-height:18px;}
.dv-panes{flex:1;display:grid;grid-template-columns:minmax(0,1fr);grid-template-rows:minmax(0,1fr);min-height:0;}
.dv-pane{display:flex;flex-direction:column;min-width:0;min-height:0;border:1px solid #c9d1dc;margin:2px;background:#fff;}
.dv-pane.on{border-color:#1565c0;box-shadow:0 0 0 1px #1565c0;}
.dv-panes.dv-many .dv-pane{margin:1px;}
.dv-panes.dv-many .dv-bar{padding:1px 2px;line-height:20px;font-size:12px;}
.dv-panes.dv-many .dv-bar .dv-b{padding:0 4px;margin:0 1px;}
.dv-panes.dv-many .dv-bar .dv-name{max-width:110px;margin:0 3px;}
.dv-bar{padding:3px 4px;background:#f3f5f8;border-bottom:1px solid #d5dbe3;line-height:24px;white-space:nowrap;overflow-x:auto;overflow-y:hidden;}
.dv-bar .dv-b{display:inline-block;padding:0 7px;margin:0 2px;border:1px solid #c9d1dc;border-radius:3px;background:#fff;cursor:pointer;color:#333;text-decoration:none;font-weight:normal;}
.dv-bar .dv-b:hover{background:#e3edf9;}
.dv-bar .dv-name{display:inline-block;max-width:260px;overflow:hidden;text-overflow:ellipsis;vertical-align:top;margin:0 6px;font-weight:bold;color:#1f3b5c;}
.dv-bar .dv-zoom{display:inline-block;min-width:46px;text-align:center;color:#555;}
.dv-bar .dv-pg{width:34px;text-align:center;padding:0 2px;height:20px;margin:0 2px;}
.dv-bar .dv-lay,.dv-bar .dv-sv,.dv-bar .dv-sc{height:24px;max-width:150px;margin:0 2px;}
.dv-view{flex:1;position:relative;overflow:hidden;min-height:0;background:#525659;}
.dv-view canvas{position:absolute;left:0;top:0;}
.dv-view .dv-3d{position:absolute;left:0;top:0;width:100%;height:100%;border:0;display:block;background:#fff;}
.dv-msg{position:absolute;left:50%;top:40%;transform:translate(-50%,-50%);max-width:86%;padding:14px 18px;background:rgba(255,255,255,.94);border-radius:6px;color:#333;text-align:center;line-height:24px;box-shadow:0 2px 8px rgba(0,0,0,.25);}
.dv-msg span{color:#888;font-size:12px;}
@media (max-width:767px){.dv-top .pm-note{display:none;}.dv-bar .dv-name{max-width:120px;}.dv-top .dv-lb{padding:0 7px;margin-bottom:3px;}.dv-top{white-space:nowrap;overflow-x:auto;-webkit-overflow-scrolling:touch;}.dv-top .dv-hint{white-space:normal;}.dv-top br{display:none;}.dv-bar{white-space:nowrap;overflow-x:auto;}}
</style>
<div class="dv-root" id="<?php echo $uid; ?>_dv">
    <div class="dv-top">
        <span class="dv-g"><span class="dv-gt">分屏：</span><span class="dv-lb" data-lay="1">單屏</span><span class="dv-lb" data-lay="h">左右</span><span class="dv-lb" data-lay="v">上下</span><span class="dv-lb" data-lay="4">4</span><span class="dv-lb" data-lay="8">8</span><span class="dv-lb" data-lay="9">9</span><span class="dv-lb" data-lay="16">16</span><span class="dv-lb" data-dv="fs">全屏</span></span>
        <span class="dv-g"><span class="dv-lb" data-t="pan" title="拖動平移">平移</span><span class="dv-lb" data-t="sel" title="選中標注或測量">選擇</span></span>
        <span class="dv-g"><span class="dv-gt">標注：</span><span class="dv-lb" data-t="arrow">箭頭</span><span class="dv-lb" data-t="line">直線</span><span class="dv-lb" data-t="rect">矩形</span><span class="dv-lb" data-t="ellipse">圓</span><span class="dv-lb" data-t="cloud">雲線</span><span class="dv-lb" data-t="pen">畫筆</span><span class="dv-lb" data-t="text">文字</span><input type="color" class="dv-col" value="#e53935" title="標注顏色"/>
            <select class="dv-lw" title="線寬"><option value="1">細</option><option value="2" selected="selected">中</option><option value="4">粗</option></select></span>
        <span class="dv-g"><span class="dv-gt">測量：</span><span class="dv-lb" data-t="dist">距離</span><span class="dv-lb" data-t="area">面積</span><span class="dv-lb" data-t="angle">角度</span><span class="dv-lb" data-t="cal" title="用一段已知長度校準比例">比例</span><span class="dv-lb" data-x="mclr">清除測量</span></span>
        <span class="dv-g"><span class="dv-lb" data-x="undo" title="撤銷（Ctrl+Z）">撤銷</span><span class="dv-lb" data-x="del" title="刪除選中的標注或測量（Delete）">刪除</span><span class="dv-lb" data-x="png" title="把當前窗格的畫面連同標注、測量下載為 PNG 圖片">導出圖片</span></span>
        <span class="dv-hint"></span>
        <span class="pm-note">標注、測量作用於藍框窗格。系統文件上的標注自動保存，有權查看該圖紙的用戶都能看到；本地文件的標注不保存。DWG、SKP、RVT 為網頁解析顯示，字體、填充圖案、外部參照、貼圖可能與 AutoCAD / SketchUp 略有不同；RVT 只顯示主要構件的 3D 外形，不含材質和平面 / 立面視圖；SKP、RVT 3D 模型只支持距離、角度測量，不支持標注。</span>
    </div>
    <div class="dv-panes"></div>
</div>
<script type="text/javascript" charset="utf-8" src="resource/js/pm.cad.js?v=<?php echo $v('pm.cad.js'); ?>"></script>
<script type="text/javascript" charset="utf-8" src="resource/js/pm.drawing.js?v=<?php echo $v('pm.drawing.js'); ?>"></script>
<script type="text/javascript">
$(function(){ PMDraw.init('#<?php echo $uid; ?>_dv', {files: <?php echo js_json($files); ?>, ver: '<?php echo $v('pm.cad.js') . '-' . $v('pm.dwg.worker.js') . '-' . $v('pm.skp.view.js') . '-' . $v('pm.skp.worker.js') . '-' . $v('pm.rvt.worker.js'); ?>', user: <?php echo js_json(user_label(current_user())); ?>}); });
</script>
