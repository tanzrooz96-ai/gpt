#!/usr/bin/env bash
# ساخت فایل APK نهایی
#
# پیش‌نیاز: Java 17+، Android SDK (متغیر ANDROID_HOME)
# اجرا:    ./build-apk.sh

set -e
cd "$(dirname "$0")"

: "${ANDROID_HOME:=/opt/android-sdk}"
export ANDROID_HOME
echo "sdk.dir=$ANDROID_HOME" > local.properties

# اگر کلید امضا وجود نداشت، ساخته می‌شود
KS="app/visittour.keystore"
if [ ! -f "$KS" ]; then
    echo "🔑 ساخت کلید امضا..."
    keytool -genkeypair -v -keystore "$KS" -alias visittour \
        -keyalg RSA -keysize 2048 -validity 10950 \
        -storepass visittour -keypass visittour \
        -dname "CN=Visit Tour, OU=Mobile, O=Visit Tour, L=Tehran, C=IR"
fi

echo "🔨 در حال ساخت APK..."
./gradlew assembleRelease --no-daemon

APK="app/build/outputs/apk/release/app-release.apk"
cp "$APK" ./visit-tour.apk
echo "✅ آماده شد: $(pwd)/visit-tour.apk"
