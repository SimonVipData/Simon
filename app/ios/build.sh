#!/bin/bash
# 打包未簽名 iOS IPA（供 Sideloadly + 免費 Apple ID 重簽名安裝）
set -euo pipefail
cd "$(dirname "$0")"

rm -rf build
mkdir -p build/Payload

xcodebuild \
  -project PMApp.xcodeproj \
  -scheme PMApp \
  -configuration Release \
  -sdk iphoneos \
  -derivedDataPath build/DerivedData \
  ARCHS=arm64 \
  ONLY_ACTIVE_ARCH=NO \
  CODE_SIGNING_ALLOWED=NO \
  CODE_SIGNING_REQUIRED=NO \
  CODE_SIGN_IDENTITY="" \
  DEVELOPMENT_TEAM="" \
  build

APP_PATH="build/DerivedData/Build/Products/Release-iphoneos/PMApp.app"
if [ ! -d "$APP_PATH" ]; then
  echo "Error: $APP_PATH not found" >&2
  exit 1
fi

cp -R "$APP_PATH" build/Payload/PMApp.app
(cd build && zip -r -y -q pm-app.ipa Payload)

ls -lh build/pm-app.ipa
unzip -l build/pm-app.ipa
