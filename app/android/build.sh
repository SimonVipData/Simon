#!/bin/bash
# 不依賴 Gradle 的最小打包：aapt2 + javac + d8 + zipalign + apksigner
set -e
cd "$(dirname "$0")"
SDK=${ANDROID_HOME:-$HOME/android-sdk}; BT=$SDK/build-tools/34.0.0; JAR=$SDK/platforms/android-34/android.jar
KS=${PM_KEYSTORE:-$HOME/android-keys/pm.keystore}
rm -rf build && mkdir -p build/res build/gen build/classes build/dex
$BT/aapt2 compile --dir res -o build/res/res.zip
$BT/aapt2 link -I $JAR --manifest AndroidManifest.xml -o build/base.apk --java build/gen build/res/res.zip --auto-add-overlay
javac --release 8 -encoding UTF-8 -classpath $JAR -d build/classes $(find src build/gen -name '*.java') 2>&1 | grep -v "^warning\|bootstrap\|^1 warning\|JDK_JAVA_OPTIONS" || true
$BT/d8 --release --min-api 21 --lib $JAR --output build/dex $(find build/classes -name '*.class')
cp build/base.apk build/unsigned.apk && (cd build/dex && zip -q ../unsigned.apk classes.dex)
$BT/zipalign -f -p 4 build/unsigned.apk build/aligned.apk
$BT/apksigner sign --ks "$KS" --ks-pass env:PM_KS_PASS --out build/pm-app.apk build/aligned.apk
$BT/apksigner verify build/pm-app.apk && ls -la build/pm-app.apk
