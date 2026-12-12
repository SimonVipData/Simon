# 澳門工程管理 手機 App

- `android/`：WebView 外殼，打開 https://smopro.net/pm/ 。`./build.sh` 用 Android SDK build-tools 34 打包，簽名密鑰不入庫（`PM_KEYSTORE`、`PM_KS_PASS`）。產物複製到 `pm/app/pm-app.apk`。
- iPhone：使用網頁 App（`pm/manifest.json` + apple-touch-icon），Safari「加入主畫面」。
- 下載頁：`pm/app/index.php`，二維碼 `pm/app/qr.png`。
