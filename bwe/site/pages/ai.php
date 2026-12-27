<?php
/** AI識庫：根據網盤「公司文件」進行 AI 對話 */
$v = function ($f) { return @filemtime(__DIR__ . '/../resource/js/' . $f); };
?>
<style>
.ai-root{position:absolute;left:0;top:0;right:0;bottom:0;display:flex;background:#f4f6f9;}
.ai-side{width:230px;flex:none;display:flex;flex-direction:column;border-right:1px solid #d5dbe3;background:#fff;}
.ai-side .ai-new{margin:8px;padding:7px 0;text-align:center;border:1px solid #1565c0;color:#1565c0;border-radius:4px;cursor:pointer;background:#fff;}
.ai-side .ai-new:hover{background:#e8f0fb;}
.ai-list{flex:1;overflow:auto;}
.ai-item{position:relative;padding:8px 28px 8px 10px;border-bottom:1px solid #eef1f5;cursor:pointer;line-height:18px;}
.ai-item:hover{background:#f3f7fc;}
.ai-item.on{background:#e3edf9;}
.ai-item .t{display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:#1f3b5c;}
.ai-item .d{font-size:11px;color:#999;}
.ai-item .x{position:absolute;right:6px;top:9px;color:#bbb;display:none;padding:0 4px;}
.ai-item:hover .x,.ai-item.on .x{display:block;}
.ai-item .x:hover{color:#d93025;}
.ai-main{flex:1;display:flex;flex-direction:column;min-width:0;}
.ai-top{padding:6px 10px;border-bottom:1px solid #d5dbe3;background:#f7f9fb;line-height:24px;}
.ai-top .ai-st{color:#555;}
.ai-top .ai-st b{color:#1565c0;}
.ai-top .ai-warn{color:#d93025;}
.ai-top .dv-btn{display:inline-block;padding:0 8px;margin-left:6px;border:1px solid #c9d1dc;border-radius:3px;background:#fff;cursor:pointer;}
.ai-top .ai-tog{display:none;}
.ai-msgs{flex:1;overflow:auto;padding:12px 16px;}
.ai-msg{display:flex;margin:0 0 14px 0;}
.ai-msg .b{max-width:82%;padding:9px 12px;border-radius:8px;line-height:1.65;word-break:break-word;box-shadow:0 1px 2px rgba(0,0,0,.08);}
.ai-msg.u{justify-content:flex-end;}
.ai-msg.u .b{background:#1565c0;color:#fff;white-space:pre-wrap;}
.ai-msg.a .b{background:#fff;color:#222;}
.ai-msg.a .b table{border-collapse:collapse;margin:6px 0;}
.ai-msg.a .b td,.ai-msg.a .b th{border:1px solid #d5dbe3;padding:3px 6px;}
.ai-msg.a .b th{background:#f3f5f8;}
.ai-msg.a .b code{background:#f3f5f8;padding:0 3px;border-radius:3px;}
.ai-msg.a .b sup a{color:#1565c0;text-decoration:none;cursor:pointer;}
.ai-msg .refs{margin-top:8px;padding-top:6px;border-top:1px dashed #d5dbe3;font-size:12px;color:#666;}
.ai-msg .refs a{color:#1565c0;margin-right:6px;}
.ai-msg.err .b{background:#fdecea;color:#b3261e;}
.ai-msg .wait{color:#888;}
.ai-empty{color:#888;text-align:center;margin-top:12%;line-height:2;}
.ai-empty b{color:#1f3b5c;font-size:16px;}
.ai-in{display:flex;padding:8px 10px;border-top:1px solid #d5dbe3;background:#fff;}
.ai-in textarea{flex:1;height:54px;resize:none;padding:6px 8px;border:1px solid #c9d1dc;border-radius:4px;font-size:14px;line-height:20px;}
.ai-in .ai-send{width:72px;margin-left:8px;border:0;border-radius:4px;background:#1565c0;color:#fff;font-size:14px;cursor:pointer;}
.ai-in .ai-send[disabled]{background:#9fb6d6;cursor:default;}
@media (max-width:767px){
 .ai-side{position:absolute;left:0;top:0;bottom:0;z-index:5;box-shadow:2px 0 8px rgba(0,0,0,.2);display:none;}
 .ai-root.side .ai-side{display:flex;}
 .ai-top .ai-tog{display:inline-block;margin:0 6px 0 0;}
 .ai-msg .b{max-width:92%;}
 .ai-msgs{padding:10px 8px;}
}
</style>
<div class="ai-root" id="<?php echo $uid; ?>_ai">
    <div class="ai-side">
        <div class="ai-new">＋ 新對話</div>
        <div class="ai-list"></div>
    </div>
    <div class="ai-main">
        <div class="ai-top"><span class="dv-btn ai-tog">對話記錄</span><span class="ai-st">正在讀取知識庫…</span>
            <?php if ($admin): ?><span class="dv-btn ai-docs" title="查看公司文件的索引狀態，或重建索引">索引管理</span><?php endif; ?></div>
        <div class="ai-msgs"></div>
        <div class="ai-in"><textarea placeholder="輸入問題，按 Enter 發送（Shift+Enter 換行）。AI 根據「網盤資料 → 公司文件」回答。" maxlength="2000"></textarea><button type="button" class="ai-send">發送</button></div>
    </div>
</div>
<script type="text/javascript" charset="utf-8" src="resource/js/pm.ai.js?v=<?php echo $v('pm.ai.js'); ?>"></script>
<script type="text/javascript">
$(function(){ PMAi.init('#<?php echo $uid; ?>_ai', {admin: <?php echo $admin ? 1 : 0; ?>}); });
</script>
