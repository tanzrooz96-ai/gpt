#!/usr/bin/env bash
# ساخت بسته قابل آپلود روی cPanel.
# اجرا:  bash tools/build-package.sh
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
# نام ثابت — هر بار ساخت جایگزین قبلی می‌شود تا مخزن با فایل‌های
# تاریخ‌دارِ تکراری سنگین نشود. تاریخ ساخت داخل build.txt نوشته می‌شود.
NAME="pakhsh.zip"
OUT="$ROOT/$NAME"

cd "$ROOT"
rm -f "$OUT"

zip -r -q "$OUT" . \
  -x '.git/*' \
  -x 'legacy/*' \
  -x 'android/*' \
  -x '*.apk' \
  -x 'config/config.php' \
  -x 'config/installed.lock' \
  -x 'storage/backups/*.sql*' \
  -x 'storage/logs/*.log' \
  -x 'uploads/products/*.jpg' \
  -x 'uploads/products/*.png' \
  -x 'uploads/products/*.webp' \
  -x '*.zip' \
  -x '.gitignore' \
  -x 'tools/build-package.sh'

echo "بسته ساخته شد: $NAME"
echo "تاریخ ساخت: $(date +%Y-%m-%d\ %H:%M)"
echo "حجم: $(du -h "$OUT" | cut -f1)"
echo ""
echo "برای نصب: محتویات را در public_html آپلود کنید و به /install/ بروید."
