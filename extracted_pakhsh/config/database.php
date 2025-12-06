<?php
/**
 * پخش برادران ۳ - تنظیمات پایگاه داده
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'pakhsh_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// تنظیمات سایت
define('SITE_NAME', 'پخش برادران ۳');
define('SITE_URL', 'http://localhost/pakhsh');
define('UPLOAD_PATH', __DIR__ . '/../assets/uploads/');

// تنظیمات امنیتی
define('SESSION_LIFETIME', 86400); // 24 ساعت
define('HASH_COST', 12);

// تنظیمات تاریخ
date_default_timezone_set('Asia/Tehran');

// اتصال PDO
function getDB(): PDO {
    static $pdo = null;
    
    if ($pdo === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
            ];
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // نمایش صفحه خطا
            header('Content-Type: text/html; charset=utf-8');
            echo '<!DOCTYPE html><html dir="rtl"><head><meta charset="UTF-8"><title>خطا</title>
            <style>body{font-family:Tahoma,sans-serif;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;background:#f3f4f6;}
            .error{background:white;padding:2rem;border-radius:1rem;box-shadow:0 4px 6px rgba(0,0,0,0.1);text-align:center;max-width:400px;}
            h2{color:#ef4444;margin-bottom:1rem;}p{color:#6b7280;line-height:1.8;}code{background:#fee2e2;padding:0.25rem 0.5rem;border-radius:0.25rem;font-size:0.875rem;}</style></head>
            <body><div class="error"><h2>❌ خطا در اتصال به پایگاه داده</h2>
            <p>لطفاً موارد زیر را بررسی کنید:</p>
            <p>۱. فایل <code>config/database.php</code> را ویرایش کنید<br>
            ۲. نام دیتابیس، یوزر و پسورد را تنظیم کنید<br>
            ۳. فایل <code>database.sql</code> را import کنید</p>
            </div></body></html>';
            exit;
        }
    }
    
    return $pdo;
}

// تابع تبدیل تاریخ میلادی به شمسی
if (!function_exists('toJalali')) {
function toJalali($date, $format = 'Y/m/d') {
    if (empty($date)) return '';
    
    $timestamp = strtotime($date);
    $jdate = jdate($format, $timestamp);
    return $jdate;
}
}

// تابع تاریخ شمسی (جلالی)
if (!function_exists('jdate')) {
function jdate($format, $timestamp = null) {
    if ($timestamp === null) $timestamp = time();
    
    $g_d = date('j', $timestamp);
    $g_m = date('n', $timestamp);
    $g_y = date('Y', $timestamp);
    
    $g_days_in_month = [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    $j_days_in_month = [31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29];
    
    $gy = $g_y - 1600;
    $gm = $g_m - 1;
    $gd = $g_d - 1;
    
    $g_day_no = 365 * $gy + intval(($gy + 3) / 4) - intval(($gy + 99) / 100) + intval(($gy + 399) / 400);
    
    for ($i = 0; $i < $gm; ++$i) {
        $g_day_no += $g_days_in_month[$i];
    }
    
    if ($gm > 1 && (($gy % 4 == 0 && $gy % 100 != 0) || ($gy % 400 == 0))) {
        ++$g_day_no;
    }
    
    $g_day_no += $gd;
    
    $j_day_no = $g_day_no - 79;
    
    $j_np = intval($j_day_no / 12053);
    $j_day_no = $j_day_no % 12053;
    
    $jy = 979 + 33 * $j_np + 4 * intval($j_day_no / 1461);
    
    $j_day_no %= 1461;
    
    if ($j_day_no >= 366) {
        $jy += intval(($j_day_no - 1) / 365);
        $j_day_no = ($j_day_no - 1) % 365;
    }
    
    for ($i = 0; $i < 11 && $j_day_no >= $j_days_in_month[$i]; ++$i) {
        $j_day_no -= $j_days_in_month[$i];
    }
    
    $jm = $i + 1;
    $jd = $j_day_no + 1;
    
    $result = str_replace('Y', $jy, $format);
    $result = str_replace('m', str_pad($jm, 2, '0', STR_PAD_LEFT), $result);
    $result = str_replace('n', $jm, $result);
    $result = str_replace('d', str_pad($jd, 2, '0', STR_PAD_LEFT), $result);
    $result = str_replace('j', $jd, $result);
    $result = str_replace('H', date('H', $timestamp), $result);
    $result = str_replace('i', date('i', $timestamp), $result);
    $result = str_replace('s', date('s', $timestamp), $result);
    
    $weekdays = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'];
    $day_of_week = (date('w', $timestamp) + 1) % 7;
    $result = str_replace('l', $weekdays[$day_of_week], $result);
    
    $months = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
    $result = str_replace('F', $months[$jm - 1], $result);
    
    return $result;
}
}

// تبدیل شمسی به میلادی
if (!function_exists('jalaliToGregorian')) {
function jalaliToGregorian($jy, $jm, $jd) {
    $jy -= 979;
    $jm -= 1;
    $jd -= 1;
    
    $j_day_no = 365 * $jy + intval($jy / 33) * 8 + intval(($jy % 33 + 3) / 4);
    
    for ($i = 0; $i < $jm; ++$i) {
        $j_day_no += ($i < 6) ? 31 : 30;
    }
    
    $j_day_no += $jd;
    
    $g_day_no = $j_day_no + 79;
    
    $gy = 1600 + 400 * intval($g_day_no / 146097);
    $g_day_no = $g_day_no % 146097;
    
    $leap = true;
    if ($g_day_no >= 36525) {
        $g_day_no--;
        $gy += 100 * intval($g_day_no / 36524);
        $g_day_no = $g_day_no % 36524;
        
        if ($g_day_no >= 365) {
            $g_day_no++;
        } else {
            $leap = false;
        }
    }
    
    $gy += 4 * intval($g_day_no / 1461);
    $g_day_no %= 1461;
    
    if ($g_day_no >= 366) {
        $leap = false;
        $g_day_no--;
        $gy += intval($g_day_no / 365);
        $g_day_no = $g_day_no % 365;
    }
    
    $g_days_in_month = [31, ($leap ? 29 : 28), 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    
    for ($i = 0; $g_day_no >= $g_days_in_month[$i]; $i++) {
        $g_day_no -= $g_days_in_month[$i];
    }
    
    return [$gy, $i + 1, $g_day_no + 1];
}
}

// تابع لاگ کردن فعالیت - پشتیبانی از دو فرمت قدیم و جدید
function logActivity($pdoOrUserId, $actionOrUserId = null, $detailsOrAction = null, $maybeDetails = null) {
    $pdo = getDB();
    
    // اگر اولین پارامتر PDO باشد (فرمت قدیم با 4 پارامتر)
    if ($pdoOrUserId instanceof PDO) {
        $userId = $actionOrUserId;
        $action = $detailsOrAction;
        $details = $maybeDetails;
    } else {
        // فرمت جدید با 3 پارامتر
        $userId = $pdoOrUserId;
        $action = $actionOrUserId;
        $details = $detailsOrAction;
    }
    
    $stmt = $pdo->prepare("INSERT INTO activity_logs (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)");
    $stmt->execute([
        $userId,
        $action,
        is_array($details) ? json_encode($details, JSON_UNESCAPED_UNICODE) : $details,
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}

// تابع فرمت عدد فارسی
function formatNumber($number) {
    return toPersianNum(number_format($number, 0, '', ','));
}

// تابع تبدیل اعداد انگلیسی به فارسی
if (!function_exists('toPersianNum')) {
function toPersianNum($string) {
    $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    $english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    return str_replace($english, $persian, $string);
}
}

// ایجاد متغیر سراسری $pdo
$pdo = getDB();
