<?php
/**
 * بک‌آپ خودکار شبانه.
 *
 * دو راه اجرا:
 *   ۱) خط فرمان (ترجیح):  php /path/to/cron/backup.php
 *   ۲) آدرس وب:           cron/backup.php?token=XXXX
 *      (توکن در config/config.php ذخیره شده است)
 */
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/backup.php';

$isCli = PHP_SAPI === 'cli';

if (!$isCli) {
    $expected = (string)App::config('cron_token', '');
    $given    = (string)($_GET['token'] ?? '');

    if ($expected === '' || $expected === 'CHANGE_ME' || !hash_equals($expected, $given)) {
        http_response_code(403);
        Audit::log('cron_unauthorized', 'backup');
        exit('forbidden');
    }
    header('Content-Type: text/plain; charset=utf-8');
}

if (!App::enabled('backup_enabled')) {
    echo "بک‌آپ خودکار در تنظیمات غیرفعال است.\n";
    exit(0);
}

// جلوگیری از اجرای دوباره در همان روز (اگر cron دوبار صدا زده شود)
$last = (string)App::get('last_backup_at', '');
if ($last !== '' && strtotime($last) > (time() - 3600 * 20)) {
    echo "بک‌آپ امروز قبلاً گرفته شده است: {$last}\n";
    exit(0);
}

// نظافت: توکن‌های ورود منقضی‌شده انباشته نشوند
try {
    $gone = DB::run('DELETE FROM auth_tokens WHERE expires_at < NOW()')->rowCount();
    if ($gone > 0) {
        echo "توکن ورود منقضی حذف‌شده: {$gone}\n";
    }
} catch (Throwable $e) {
    // جدول ممکن است هنوز ساخته نشده باشد
}

$result = Backup::create('auto', null);

if ($result['ok']) {
    echo "بک‌آپ ساخته شد: {$result['file']} — " . Backup::humanSize((int)$result['size']) . "\n";
    exit(0);
}

fwrite($isCli ? STDERR : STDOUT, "بک‌آپ ناموفق: {$result['error']}\n");
exit(1);
