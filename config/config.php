<?php
/**
 * تنظیمات اتصال دیتابیس — این مقادیر را مطابق هاست خودتان ویرایش کنید.
 * در cPanel: از بخش MySQL Databases دیتابیس و کاربر بسازید و اینجا وارد کنید.
 *
 * اگر فایل config.local.php کنار همین فایل وجود داشته باشد، مقادیر آن
 * جایگزین می‌شود (برای محیط توسعه، بدون دست‌زدن به این فایل).
 */

$DB_HOST = 'localhost';
$DB_NAME = 'pakhsh';
$DB_USER = 'pakhsh';
$DB_PASS = 'pakhsh123';

// پیشوند آدرس اگر سایت داخل زیرپوشه است، مثلا '/app' — برای ریشه خالی بگذارید.
$BASE_URL = '';

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    require $local;
}

define('DB_HOST', $DB_HOST);
define('DB_NAME', $DB_NAME);
define('DB_USER', $DB_USER);
define('DB_PASS', $DB_PASS);
define('BASE_URL', rtrim($BASE_URL, '/'));
define('APP_ROOT', dirname(__DIR__));
define('BACKUP_DIR', APP_ROOT . '/backups');
define('UPLOAD_DIR', APP_ROOT . '/uploads');
