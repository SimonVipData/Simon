<?php
/* 手機 App 下載及安裝說明（公開頁，無需登入） */
$apk = __DIR__ . '/pm-app.apk';
$size = is_file($apk) ? round(filesize($apk) / 1024) . ' KB' : '';
$ver = '1.0';
$ua = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
$dev = preg_match('/iPhone|iPad|iPod/i', $ua) ? 'ios' : (preg_match('/Android/i', $ua) ? 'android' : 'pc');
$ipa = is_file(__DIR__ . '/pm-app.ipa');
?><!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8"/>
<meta name="viewport" content="width=device-width,initial-scale=1"/>
<title>澳門工程管理 App 下載</title>
<link rel="apple-touch-icon" href="../resource/images/app/apple-touch-icon.png"/>
<link href="../favicon.ico" rel="SHORTCUT ICON"/>
<style>
body{margin:0;background:#EEF3FA;font-family:"Microsoft JhengHei","PingFang TC","Microsoft YaHei",Arial,sans-serif;color:#333;font-size:14px;}
.top{background:#1F5EA8;color:#fff;padding:14px 16px;font-size:18px;font-weight:bold;}
.wrap{max-width:860px;margin:0 auto;padding:12px;}
.box{background:#fff;border:1px solid #95B8E7;border-radius:4px;margin-bottom:12px;}
.box h3{margin:0;background:#E0ECFF;border-bottom:1px solid #95B8E7;padding:8px 12px;font-size:15px;color:#0E2D5F;}
.box .in{padding:12px 14px;line-height:24px;}
.head{display:flex;align-items:center;gap:16px;flex-wrap:wrap;}
.head img.icon{width:84px;height:84px;border-radius:18px;}
.qr{text-align:center;}
.qr img{width:170px;height:170px;border:1px solid #c9d9ee;}
.btn{display:inline-block;padding:9px 22px;margin:4px 6px 4px 0;background:#1F5EA8;color:#fff!important;border-radius:4px;text-decoration:none;font-size:15px;}
.btn.gray{background:#6c87a8;}
ol{margin:4px 0;padding-left:22px;}
.tip{background:#FFF8E1;border:1px solid #F2D58A;padding:6px 10px;border-radius:3px;margin-top:8px;}
.hl{outline:2px solid #F0A030;}
code{background:#f3f6fa;padding:1px 4px;border-radius:3px;}
</style>
</head>
<body>
<div class="top">澳門工程管理網站 · 手機 App</div>
<div class="wrap">
  <div class="box"><div class="in head">
    <img class="icon" src="../resource/images/app/icon-192.png" alt=""/>
    <div style="flex:1;min-width:220px">
      <div style="font-size:17px;font-weight:bold">澳門工程管理</div>
      <div>安卓版 v<?php echo $ver; ?><?php echo $size ? '（' . $size . '）' : ''; ?> · iPhone 網頁 App</div>
      <div style="color:#666">App 打開的就是系統網址 https://smopro.net/bwe/ ，登入帳號、功能與網頁版相同；網站更新後 App 無需重裝。</div>
      <div style="margin-top:6px">
        <a class="btn" href="pm-app.apk" download>下載安卓 APK</a>
        <a class="btn gray" href="#ios">iPhone 安裝方法</a>
      </div>
    </div>
    <div class="qr"><img src="qr.png" alt="二維碼"/><div>手機掃碼打開本頁</div></div>
  </div></div>

  <div class="box<?php echo $dev === 'android' ? ' hl' : ''; ?>" id="android"><h3>安卓手機安裝方法</h3><div class="in">
    <ol>
      <li>用手機瀏覽器（或微信「在瀏覽器打開」）掃描上方二維碼，打開本頁。</li>
      <li>按「下載安卓 APK」，下載 <code>pm-app.apk</code>。</li>
      <li>下載完成後點擊該文件安裝。如提示「禁止安裝未知來源應用」，按「設置」，允許該瀏覽器（或文件管理）「安裝未知應用」，返回後再按「安裝」。</li>
      <li>如手機提示「未經掃描 / 有風險」，選「繼續安裝」或「仍然安裝」（本 App 未上架應用商店，屬正常提示）。</li>
      <li>安裝完成後，桌面出現「澳門工程管理」圖標，打開後輸入系統帳號密碼登入。</li>
    </ol>
    <div class="tip">提示：App 內可上傳照片 / 文件、下載附件（保存在「下載」資料夾），按返回鍵返回上一頁。網絡斷開時會顯示「重試」。更新版本時，下載新 APK 直接覆蓋安裝即可，資料不會丟失。</div>
  </div></div>

  <div class="box<?php echo $dev === 'ios' ? ' hl' : ''; ?>" id="ios"><h3>iPhone 安裝方法（測試版，無需 App Store）</h3><div class="in">
    <div>因暫未申請蘋果開發者帳號，App 未上架 App Store。iPhone 有兩種安裝方法。<b>方法一（推薦）：網頁 App</b>，裝好後有桌面圖標、全屏打開，無需 Apple ID、不會過期。</div>
    <ol>
      <li>必須用 iPhone 自帶的 <b>Safari 瀏覽器</b>（微信內打開請按右上角「…」→「在 Safari 中打開」），按下方「打開系統登入頁」，或直接輸入 <code>https://smopro.net/bwe/</code>。</li>
      <li>在登入頁按 Safari 底部中間的「分享」按鈕（方框加向上箭頭）。</li>
      <li>向上滑動菜單，選「<b>加入主畫面</b>」（Add to Home Screen）。</li>
      <li>名稱保持「澳門工程管理」，按右上角「新增」。</li>
      <li>回到桌面，點「澳門工程管理」圖標打開，輸入帳號密碼登入。</li>
    </ol>
    <div style="margin-top:6px"><a class="btn" href="../index.php">打開系統登入頁</a></div>
    <div class="tip">提示：請在登入頁（不是本下載頁）按「加入主畫面」，否則圖標打開的是本頁。刪除方法：長按桌面圖標 →「移除 App」。</div>
<?php if ($ipa): ?>
    <div style="margin-top:12px"><b>方法二：IPA 測試版（原生 App，需要 Windows 電腦和免費 Apple ID）</b></div>
    <ol>
      <li>在電腦安裝蘋果官網版 iTunes 和 iCloud（不要用 Microsoft Store 版），再安裝 Sideloadly（https://sideloadly.io）。</li>
      <li>電腦下載 <a href="pm-app.ipa">pm-app.ipa</a>，用數據線連接 iPhone，在 iPhone 上按「信任此電腦」。</li>
      <li>打開 Sideloadly：把 pm-app.ipa 拖入窗口，Apple account 填您的 Apple ID（免費帳號即可），按「Start」，按提示輸入 Apple ID 密碼（開了雙重認證要輸入驗證碼）。</li>
      <li>iPhone：設定 → 一般 → VPN 與裝置管理 → 選您的 Apple ID →「信任」。</li>
      <li>iOS 16 或以上：設定 → 私隱與安全性 → 開發者模式 → 開啟，按提示重新啟動後再確認「開啟」。</li>
      <li>桌面點「澳門工程管理」打開，輸入帳號密碼登入。</li>
      <li>免費 Apple ID 的簽名 <b>7 天後失效</b>（打開會閃退）。到期前後用電腦再做一次第 3 步即可，資料不會丟失。免費 Apple ID 最多同時安裝 3 個自簽 App。</li>
    </ol>
<?php endif; ?>
  </div></div>

  <div class="box"><h3>常見問題</h3><div class="in">
    <ol>
      <li>電腦用戶：用手機掃描上方二維碼即可打開本頁。</li>
      <li>公司內網也可用瀏覽器打開 <code>http://192.168.195.116:1080/bwe/</code>。</li>
      <li>打不開或提示網絡中斷：請檢查手機網絡，稍後按「重試」。</li>
    </ol>
  </div></div>
</div>
</body>
</html>
