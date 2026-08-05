#!/usr/bin/env bash
# =====================================================================
#  ساخت APK سامانه پخش
#
#  عمداً مستقیم با ابزارهای Android SDK ساخته می‌شود (aapt2/javac/d8/
#  apksigner) و نه با Gradle، چون این اپ هیچ وابستگی بیرونی ندارد؛
#  این‌طور ساخت کاملاً آفلاین و در چند ثانیه انجام می‌شود.
#
#  پیش‌نیاز:
#    • JDK 17 یا بالاتر
#    • Android SDK با platforms;android-34 و build-tools;35.0.0
#    • ANDROID_HOME (یا ANDROID_SDK_ROOT) تنظیم شده باشد
#
#  اجرا:  bash android/build-apk.sh
# =====================================================================
set -euo pipefail

HERE="$(cd "$(dirname "$0")" && pwd)"
SDK="${ANDROID_HOME:-${ANDROID_SDK_ROOT:-/opt/android-sdk}}"

API=34
ANDROID_JAR="$SDK/platforms/android-$API/android.jar"

# نسخه ۳۵ لازم است: d8 نسخه ۳۴ روی JDK 21 هنگام تبدیل کلاس‌های ناشناس
# با خطای داخلی می‌افتد.
BT_DIR="$SDK/build-tools"
BT=""
for v in 35.0.0 35.0.1 36.0.0 34.0.0; do
  if [ -x "$BT_DIR/$v/d8" ]; then BT="$BT_DIR/$v"; break; fi
done

VERSION_CODE=2
VERSION_NAME="1.1.0"

SRC="$HERE/app/src/main"
OUT="$HERE/build"
KEYSTORE="$HERE/keystore/pakhsh.jks"
KS_PASS="${PAKHSH_KS_PASS:-pakhsh-release}"
KS_ALIAS="pakhsh"

# --- بررسی پیش‌نیازها ---
[ -n "$BT" ] || { echo "خطا: build-tools پیدا نشد در $BT_DIR"; exit 1; }
for f in "$BT/aapt2" "$BT/d8" "$BT/apksigner" "$BT/zipalign" "$ANDROID_JAR"; do
  [ -e "$f" ] || { echo "خطا: پیدا نشد → $f"; exit 1; }
done
command -v javac >/dev/null || { echo "خطا: javac پیدا نشد (JDK لازم است)."; exit 1; }
command -v zip   >/dev/null || { echo "خطا: zip پیدا نشد."; exit 1; }

echo "ساخت APK — build-tools $(basename "$BT")"
rm -rf "$OUT"
mkdir -p "$OUT"/{res,classes,dex,apk}

# --- ۱. کامپایل منابع ---
echo "  [۱/۶] کامپایل منابع"
"$BT/aapt2" compile --dir "$SRC/res" -o "$OUT/res/resources.zip"

# --- ۲. لینک منابع + تولید R.java ---
echo "  [۲/۶] لینک منابع"
"$BT/aapt2" link \
  -o "$OUT/apk/base.apk" \
  -I "$ANDROID_JAR" \
  --manifest "$SRC/AndroidManifest.xml" \
  --java "$OUT/classes" \
  --min-sdk-version 21 \
  --target-sdk-version "$API" \
  --version-code "$VERSION_CODE" \
  --version-name "$VERSION_NAME" \
  "$OUT/res/resources.zip"

# --- ۳. کامپایل جاوا ---
# --release 17 : d8 با بایت‌کدِ JDK 21 (major 65) کار نمی‌کند
echo "  [۳/۶] کامپایل جاوا"
find "$SRC/java" "$OUT/classes" -name '*.java' > "$OUT/sources.txt"
javac --release 17 -nowarn -classpath "$ANDROID_JAR" -d "$OUT/classes" @"$OUT/sources.txt"

CLASS_COUNT=$(find "$OUT/classes" -name '*.class' | wc -l)
[ "$CLASS_COUNT" -gt 0 ] || { echo "خطا: هیچ کلاسی کامپایل نشد."; exit 1; }
echo "        $CLASS_COUNT کلاس"

# --- ۴. تبدیل به dex ---
echo "  [۴/۶] ساخت dex"
find "$OUT/classes" -name '*.class' > "$OUT/classes.txt"
"$BT/d8" --lib "$ANDROID_JAR" --min-api 21 --release \
  --output "$OUT/dex" @"$OUT/classes.txt"

# اگر این نباشد، APK بدون کد ساخته می‌شود و روی گوشی بلافاصله می‌بندد —
# دقیقاً همان اشتباهی که یک‌بار رخ داد.
[ -f "$OUT/dex/classes.dex" ] || { echo "خطا: classes.dex ساخته نشد."; exit 1; }
echo "        classes.dex — $(stat -c%s "$OUT/dex/classes.dex") بایت"

# --- ۵. بسته‌بندی و هم‌ترازی ---
echo "  [۵/۶] بسته‌بندی"
cp "$OUT/apk/base.apk" "$OUT/apk/unsigned.apk"
( cd "$OUT/dex" && zip -q "$OUT/apk/unsigned.apk" classes.dex )
unzip -l "$OUT/apk/unsigned.apk" | grep -q classes.dex \
  || { echo "خطا: classes.dex وارد APK نشد."; exit 1; }

"$BT/zipalign" -f -p 4 "$OUT/apk/unsigned.apk" "$OUT/apk/aligned.apk"

# --- ۶. امضا ---
echo "  [۶/۶] امضا"
if [ ! -f "$KEYSTORE" ]; then
  echo "        ساخت کلید امضای جدید…"
  mkdir -p "$(dirname "$KEYSTORE")"
  keytool -genkeypair -v \
    -keystore "$KEYSTORE" \
    -storepass "$KS_PASS" -keypass "$KS_PASS" \
    -alias "$KS_ALIAS" \
    -keyalg RSA -keysize 2048 -validity 10950 \
    -dname "CN=Pakhsh, OU=Operations, O=Pakhsh, L=Tehran, C=IR" >/dev/null 2>&1
  echo "        کلید: $KEYSTORE"
  echo "        این فایل را نگه دارید — به‌روزرسانی‌های بعدی باید با"
  echo "        همین کلید امضا شوند وگرنه روی گوشی نصب نمی‌شوند."
fi

FINAL="$HERE/pakhsh.apk"
"$BT/apksigner" sign \
  --ks "$KEYSTORE" --ks-pass "pass:$KS_PASS" --key-pass "pass:$KS_PASS" \
  --ks-key-alias "$KS_ALIAS" \
  --min-sdk-version 21 \
  --out "$FINAL" \
  "$OUT/apk/aligned.apk"

"$BT/apksigner" verify --min-sdk-version 21 "$FINAL" >/dev/null \
  || { echo "خطا: امضا معتبر نیست."; exit 1; }

echo ""
echo "APK ساخته شد: $FINAL  ($(du -h "$FINAL" | cut -f1))"
echo "نسخه $VERSION_NAME (کد $VERSION_CODE) — اندروید ۵ به بالا"
