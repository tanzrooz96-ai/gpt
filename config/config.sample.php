<?php
/**
 * نمونه فایل پیکربندی.
 * نصب‌کننده (install/index.php) نسخه واقعی را با نام config.php می‌سازد.
 * اگر ترجیح می‌دهید دستی تنظیم کنید: این فایل را به config.php کپی کنید.
 */

return [
    // --- دیتابیس ---
    'db' => [
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'pakhsh',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
        // برای mysqldump در بک‌آپ خودکار؛ اگر روی هاست مسیر دیگری دارد تغییر دهید
        'mysqldump' => 'mysqldump',
    ],

    // --- برنامه ---
    'app' => [
        'name'      => 'سامانه پخش',
        // اگر برنامه در زیرپوشه نصب شده مثلا /pakhsh آن را اینجا بنویسید، وگرنه ''
        'base_path' => '',
        'timezone'  => 'Asia/Tehran',
        // در محیط واقعی حتماً false بماند (جزئیات خطا به کاربر نشان داده نمی‌شود)
        'debug'     => false,
    ],

    // --- امنیت ---
    'security' => [
        // کلید تصادفی ۶۴ کاراکتری؛ نصب‌کننده خودش می‌سازد
        'app_key'          => 'CHANGE_ME',
        // فقط روی HTTPS کوکی ارسال شود
        'cookie_secure'    => true,
        'session_name'     => 'PAKHSHSESS',
        // دقیقه — بعد از این مدت بی‌فعالیتی، خروج خودکار
        'session_lifetime' => 480,
        // قفل شدن حساب بعد از این تعداد تلاش ناموفق
        'max_login_attempts' => 8,
        'lockout_minutes'    => 15,
    ],

    // --- مسیر ذخیره‌سازی (باید قابل نوشتن باشد) ---
    'storage' => [
        'path' => __DIR__ . '/../storage',
        // تعداد بک‌آپ‌هایی که نگه داشته می‌شود
        'backup_keep' => 14,
    ],

    // --- توکن اجرای cron بک‌آپ شبانه از طریق URL (اگر cron واقعی ندارید) ---
    'cron_token' => 'CHANGE_ME',
];
