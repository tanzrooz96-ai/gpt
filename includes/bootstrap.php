<?php
/**
 * نقطه شروع همه صفحات. هر فایل PHP در این پروژه با
 *   require __DIR__ . '/includes/bootstrap.php';
 * شروع می‌شود.
 */

declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('APP_VERSION', '1.1.0');
// با هر مهاجرت جدید یک واحد بالا برود
define('APP_SCHEMA_VERSION', '2');
define('APP_START', microtime(true));

// --- بارگذاری کلاس‌ها (بدون composer، ترتیب وابستگی رعایت شده) ---
require APP_ROOT . '/includes/db.php';
require APP_ROOT . '/includes/jalali.php';
require APP_ROOT . '/includes/app.php';
require APP_ROOT . '/includes/helpers.php';
require APP_ROOT . '/includes/audit.php';
require APP_ROOT . '/includes/auth.php';
require APP_ROOT . '/includes/csrf.php';
require APP_ROOT . '/includes/migrate.php';

// --- پیکربندی ---
$configFile = APP_ROOT . '/config/config.php';
if (!is_file($configFile)) {
    // هنوز نصب نشده
    if (!str_contains((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/install/')) {
        // rtrim لازم است: برای اسکریپت ریشه dirname مقدار '/' می‌دهد و
        // '/' . '/install/' یک آدرس protocol-relative («//install/») می‌سازد
        // که مرورگر آن را دامنه‌ای بیرونی تفسیر می‌کند.
        $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? ''))), '/');
        header('Location: ' . $dir . '/install/');
        exit;
    }
    $config = [];
} else {
    $config = require $configFile;
}

App::boot($config);
DB::configure(App::config('db', []));

date_default_timezone_set((string)App::config('app.timezone', 'Asia/Tehran'));
mb_internal_encoding('UTF-8');

// --- مدیریت خطا: کاربر پیام تمیز می‌بیند، جزئیات به error_log می‌رود ---
$debug = (bool)App::config('app.debug', false);
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');

set_error_handler(static function (int $no, string $str, string $file = '', int $line = 0): bool {
    if (!(error_reporting() & $no)) {
        return false;
    }
    $levels = [
        E_WARNING     => 'warning', E_NOTICE      => 'notice',
        E_USER_ERROR  => 'error',   E_USER_WARNING => 'warning',
        E_USER_NOTICE => 'notice',  E_DEPRECATED  => 'deprecated',
        E_USER_DEPRECATED => 'deprecated',
    ];
    Audit::error($levels[$no] ?? 'error', $str, $file, $line);
    return true;
});

set_exception_handler(static function (Throwable $e): void {
    Audit::error('exception', get_class($e) . ': ' . $e->getMessage(),
        $e->getFile(), $e->getLine(), $e->getTraceAsString());

    DB::rollback();

    if (Auth::wantsJson()) {
        jsonError(
            App::config('app.debug') ? $e->getMessage() : 'خطای غیرمنتظره‌ای رخ داد. موضوع ثبت شد.',
            500
        );
    }

    http_response_code(500);
    if (App::config('app.debug')) {
        echo '<pre style="direction:ltr;text-align:left;padding:1rem">'
           . htmlspecialchars((string)$e, ENT_QUOTES, 'UTF-8') . '</pre>';
    } elseif (is_file(APP_ROOT . '/pages/_500.php')) {
        require APP_ROOT . '/pages/_500.php';
    } else {
        echo '<!doctype html><meta charset="utf-8"><div style="font-family:sans-serif;direction:rtl;padding:2rem">'
           . 'خطای غیرمنتظره‌ای رخ داد. موضوع برای مدیر سیستم ثبت شد.</div>';
    }
    exit;
});

register_shutdown_function(static function (): void {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        Audit::error('fatal', $err['message'], $err['file'], $err['line']);
    }
});

/**
 * nonce یکبارمصرف برای اسکریپت‌های inline.
 * با این کار CSP می‌تواند سخت‌گیرانه بماند (بدون unsafe-inline) و در عین
 * حال اسکریپت‌های خودِ صفحه اجرا شوند. هر <script> بدون src باید
 * ویژگی nonce را با تابع nonceAttr() بگیرد، وگرنه مرورگر اجرایش نمی‌کند.
 */
define('APP_NONCE', base64_encode(random_bytes(16)));

// --- هدرهای امنیتی ---
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    // همه منابع خودی‌اند — هیچ CDN خارجی در پروژه استفاده نشده
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; "
        . "style-src 'self' 'unsafe-inline'; script-src 'self' 'nonce-" . APP_NONCE . "'; "
        . "font-src 'self'; connect-src 'self'; frame-ancestors 'self'; "
        . "base-uri 'self'; form-action 'self'");
}

// --- مهاجرت دیتابیس ---
// خواندن تنظیمات به‌هرحال یک‌بار انجام می‌شود، پس این مقایسه کوئری اضافه
// ندارد. فقط وقتی نسخه اسکیما عقب باشد مهاجرت‌ها اجرا می‌شوند.
if (is_file($configFile)) {
    try {
        if ((string)App::get('schema_version', '1') !== APP_SCHEMA_VERSION) {
            $mig = Migrate::run();
            if (!$mig['errors']) {
                App::set('schema_version', APP_SCHEMA_VERSION);
            }
        }
    } catch (Throwable $e) {
        // نبودِ دیتابیس نباید جلوی نمایش صفحه خطا را بگیرد
    }
}

// --- سشن ---
if (PHP_SAPI !== 'cli') {
    Auth::startSession();
}
