<?php
/**
 * بک‌آپ شبانه‌ی خودکار — دو راه اجرا:
 *
 * ۱) کرانِ cPanel (پیشنهادی):
 *    0 2 * * *  /usr/local/bin/php /home/USER/public_html/cron/backup.php
 *
 * ۲) فراخوانی وب با توکن (اگر کرانِ CLI ندارید):
 *    اول در تنظیمات ادمین «توکن کرانِ» دلخواه ست کنید، بعد:
 *    curl "https://SITE/cron/backup.php?token=TOKEN"
 */
require_once __DIR__ . '/../includes/backup.php';
require_once __DIR__ . '/../includes/helpers.php';

$isCli = php_sapi_name() === 'cli';
if (!$isCli) {
    $token = (string) ($_GET['token'] ?? '');
    $expected = (string) setting('cron_token', '');
    if ($expected === '' || !hash_equals($expected, $token)) {
        http_response_code(403);
        exit('forbidden');
    }
}

try {
    $res = backup_database();
    log_event('backup.auto', 'بک‌آپ خودکار گرفته شد: ' . $res['file'] . ' (' . round($res['size'] / 1024) . 'KB)');
    echo ($isCli ? '' : "") . 'OK ' . $res['file'] . "\n";
} catch (Throwable $e) {
    log_event('backup.error', 'خطای بک‌آپ خودکار: ' . $e->getMessage(), 'error');
    http_response_code(500);
    echo 'ERROR: ' . $e->getMessage() . "\n";
}
