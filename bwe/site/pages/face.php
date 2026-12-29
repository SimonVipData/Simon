<?php
/** 人臉打卡：所有用戶可核身打卡及查看本人記錄；admin / xadmin 可設置及維護用戶人像 */
?>
<div id="<?php echo $uid; ?>" class="pm-face-root" style="height:100%;">
<div class="easyui-tabs" fit="true" border="false" id="<?php echo $uid; ?>_tabs">
    <div title="人臉打卡">
        <div class="pm-box" style="max-width:920px;margin:auto;">
            <div class="alert alert-info" style="margin-bottom:10px;">
                僅與當前登入帳號已登記的人像作一對一比對。請在光線充足的環境下使用正面攝像頭；人臉運算在本機瀏覽器完成，現場抓拍僅保存到本系統供考勤稽核。
            </div>
            <div style="text-align:center;margin-bottom:8px;">
                <span class="pm-face-profile">正在讀取人像登記狀態…</span>
                <span class="pm-face-config" style="margin-left:15px;color:#666;"></span>
                <span class="pm-face-daily" style="margin-left:15px;color:#1565c0;font-weight:bold;">正在讀取今天打卡狀態…</span>
            </div>
            <div class="pm-face-stage" style="position:relative;width:100%;max-width:640px;height:360px;margin:0 auto;background:#111;border:1px solid #bbb;overflow:hidden;text-align:center;">
                <video class="pm-face-video" autoplay="autoplay" playsinline="playsinline" muted="muted" style="width:100%;height:100%;object-fit:contain;background:#111;"></video>
                <div class="pm-face-placeholder" style="position:absolute;left:0;right:0;top:145px;color:#ccc;pointer-events:none;">請先開啟攝像頭</div>
            </div>
            <div style="text-align:center;margin:10px 0;">
                <a class="easyui-linkbutton" icon="icon-search" data-f="camera">開啟攝像頭</a>
                <a class="easyui-linkbutton" icon="icon-ok" data-f="start" data-type="in">上班打卡</a>
                <a class="easyui-linkbutton" icon="icon-ok" data-f="start" data-type="out">落班打卡</a>
                <a class="easyui-linkbutton" icon="icon-cancel" data-f="stop">關閉攝像頭</a>
            </div>
            <div class="pm-face-status" role="status" aria-live="polite" style="min-height:30px;padding:8px;text-align:center;font-size:16px;font-weight:bold;background:#f5f5f5;border:1px solid #ddd;">尚未開始</div>
            <div class="pm-note" style="margin-top:8px;">活體檢測使用一次性隨機張口閉口／轉頭挑戰及連續畫面檢查，可降低相片、螢幕及影片冒充風險，但不能替代具硬件防偽能力的專業門禁設備。</div>
            <div class="pm-note" style="margin-top:5px;">每天須先完成上班打卡，才可落班打卡；上班後不能重複上班，落班後即完成當日打卡，兩項均不能重複。跨日會重新開放上班打卡。</div>
        </div>
    </div>
    <div title="打卡紀錄">
        <div id="<?php echo $uid; ?>_rtb" class="search-div">
            <form onsubmit="return datagridSearch(this,'<?php echo $uid; ?>_rdg');">
                <div class="search-content">
                    <span><label>日期：</label><input type="date" name="date_from" style="width:135px;"/> -- <input type="date" name="date_to" style="width:135px;"/></span>
                    <span><label>結果：</label><select name="result" style="width:110px;"><option value="">全部</option><option value="pass">打卡通過</option><option value="fail">打卡失敗</option></select></span>
                    <span><label>類型：</label><select name="clock_type" style="width:110px;"><option value="">全部</option><option value="in">上班打卡</option><option value="out">落班打卡</option></select></span>
                    <span><label>關鍵字：</label><input type="text" name="keyword" style="width:150px;" placeholder="帳號 / 姓名 / 原因"/></span>
                </div>
                <div class="search-toolbar">
                    <span style="float:left;"><a class="easyui-linkbutton" icon="icon-print" data-r="export">導出 XLS</a><?php if ($admin): ?><a class="easyui-linkbutton" icon="icon-remove" data-r="delete">刪除記錄</a><?php endif; ?><a class="easyui-linkbutton" icon="icon-reload" data-r="reload">刷新</a></span>
                    <span style="float:right;"><button class="btn btn-primary btn-small" type="submit">查詢</button>&nbsp;<button class="btn btn-small clear" type="button">清空</button></span>
                </div>
            </form>
        </div>
        <table id="<?php echo $uid; ?>_rdg" toolbar="#<?php echo $uid; ?>_rtb"></table>
    </div>
    <?php if ($admin): ?>
    <div title="設置">
        <div class="easyui-layout" fit="true">
            <div region="north" border="false" style="height:116px;padding:10px 15px;background:#fafafa;border-bottom:1px solid #ddd;overflow:auto;">
                <form id="<?php echo $uid; ?>_cfg" onsubmit="return false;" style="margin:0;">
                    <b>辨識與活體設置</b>&nbsp;&nbsp;
                    <label>相似度閾值：</label><input name="threshold" type="number" min="50" max="99" step="0.1" required="required" style="width:70px;"/> %
                    <label style="margin-left:18px;">活體防偽偵測：</label><select name="liveness" style="width:100px;"><option value="1">啟用</option><option value="0">停用</option></select>
                    <a class="easyui-linkbutton" icon="icon-save" data-s="config" style="margin-left:12px;">保存設置</a>
                    <div class="pm-note" style="margin-top:7px;">數值越高越安全但可能增加重試次數；數值越低通行越快。默認 80%，可設置 50–99%。活體檢測啟用時，每次打卡均須完成一次性隨機動作。</div>
                </form>
            </div>
            <div region="center" border="false">
                <div id="<?php echo $uid; ?>_utb" class="search-div">
                    <form onsubmit="return datagridSearch(this,'<?php echo $uid; ?>_udg');">
                        <div class="search-content">
                            <span><label>用戶：</label><input type="text" name="keyword" style="width:170px;" placeholder="帳號 / 姓名 / 單位"/></span>
                            <span><label>人像：</label><select name="enrolled" style="width:110px;"><option value="">全部</option><option value="1">已登記</option><option value="0">未登記</option></select></span>
                        </div>
                        <div class="search-toolbar">
                            <span style="float:left;"><a class="easyui-linkbutton" icon="icon-add" data-u="enroll">上傳 / 更換人像</a><a class="easyui-linkbutton" icon="icon-remove" data-u="delete">刪除登記人像</a><a class="easyui-linkbutton" icon="icon-reload" data-u="reload">刷新</a></span>
                            <span style="float:right;"><button class="btn btn-primary btn-small" type="submit">查詢</button>&nbsp;<button class="btn btn-small clear" type="button">清空</button></span>
                        </div>
                    </form>
                </div>
                <table id="<?php echo $uid; ?>_udg" toolbar="#<?php echo $uid; ?>_utb"></table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
</div>
<script type="text/javascript" src="resource/js/face/face.js?v=<?php echo @filemtime(__DIR__ . '/../resource/js/face/face.js'); ?>"></script>
<script type="text/javascript">
$(function(){ PMFace.init(<?php echo js_json(array('id' => $uid, 'api' => 'api/face.php', 'admin' => $admin, 'library' => 'resource/js/face/face-api.min.js', 'models' => 'resource/js/face/models')); ?>); });
</script>
