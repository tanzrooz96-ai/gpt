<?php
/**
 * توابع کمکی سیستم پخش برادران ۳
 */

/**
 * تبدیل اعداد انگلیسی به فارسی
 */
function toPersianNum($num) {
    $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    $english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    return str_replace($english, $persian, $num);
}

/**
 * تبدیل اعداد فارسی به انگلیسی
 */
function toEnglishNum($num) {
    $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    $english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    return str_replace($persian, $english, $num);
}

/**
 * تبدیل تاریخ میلادی به شمسی
 * @param string $date تاریخ میلادی (Y-m-d یا timestamp)
 * @param string $format فرمت خروجی
 * @return string تاریخ شمسی
 */
function toJalali($date, $format = 'Y/m/d') {
    if (empty($date)) return '';
    
    // اگر timestamp است
    if (is_numeric($date)) {
        $timestamp = $date;
    } else {
        $timestamp = strtotime($date);
    }
    
    if ($timestamp === false) return '';
    
    $gy = (int)date('Y', $timestamp);
    $gm = (int)date('m', $timestamp);
    $gd = (int)date('d', $timestamp);
    
    // الگوریتم تبدیل
    $g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    
    $jy = ($gy <= 1600) ? 0 : 979;
    $gy -= ($gy <= 1600) ? 621 : 1600;
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = (365 * $gy) + ((int)(($gy2 + 3) / 4)) - ((int)(($gy2 + 99) / 100)) 
            + ((int)(($gy2 + 399) / 400)) - 80 + $gd + $g_d_m[$gm - 1];
    $jy += 33 * ((int)($days / 12053));
    $days %= 12053;
    $jy += 4 * ((int)($days / 1461));
    $days %= 1461;
    $jy += (int)(($days - 1) / 365);
    if ($days > 365) $days = ($days - 1) % 365;
    $jm = ($days < 186) ? 1 + (int)($days / 31) : 7 + (int)(($days - 186) / 30);
    $jd = 1 + (($days < 186) ? ($days % 31) : (($days - 186) % 30));
    
    // فرمت خروجی
    $result = $format;
    $result = str_replace('Y', str_pad($jy, 4, '0', STR_PAD_LEFT), $result);
    $result = str_replace('y', substr($jy, 2), $result);
    $result = str_replace('m', str_pad($jm, 2, '0', STR_PAD_LEFT), $result);
    $result = str_replace('n', $jm, $result);
    $result = str_replace('d', str_pad($jd, 2, '0', STR_PAD_LEFT), $result);
    $result = str_replace('j', $jd, $result);
    
    // روز هفته
    $dayOfWeek = date('w', $timestamp);
    $persianDays = ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه'];
    $result = str_replace('l', $persianDays[$dayOfWeek], $result);
    
    // ماه
    $persianMonths = ['', 'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 
                      'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
    $result = str_replace('F', $persianMonths[$jm], $result);
    
    // ساعت
    $result = str_replace('H', date('H', $timestamp), $result);
    $result = str_replace('i', date('i', $timestamp), $result);
    $result = str_replace('s', date('s', $timestamp), $result);
    
    return $result;
}

/**
 * تاریخ شمسی امروز
 */
function jalaliToday($format = 'Y/m/d') {
    return toJalali(time(), $format);
}

/**
 * تاریخ و ساعت شمسی الان
 */
function jalaliNow($format = 'Y/m/d H:i') {
    return toJalali(time(), $format);
}

/**
 * تاریخ شمسی با اعداد فارسی
 */
function toJalaliPersian($date, $format = 'Y/m/d') {
    return toPersianNum(toJalali($date, $format));
}

/**
 * فرمت تاریخ نسبی (مثلاً: ۲ روز پیش)
 */
function relativeTime($date) {
    if (empty($date)) return '';
    
    $timestamp = is_numeric($date) ? $date : strtotime($date);
    $diff = time() - $timestamp;
    
    if ($diff < 0) {
        return 'در آینده';
    }
    
    if ($diff < 60) {
        return 'لحظاتی پیش';
    }
    
    if ($diff < 3600) {
        $min = (int)($diff / 60);
        return toPersianNum($min) . ' دقیقه پیش';
    }
    
    if ($diff < 86400) {
        $hours = (int)($diff / 3600);
        return toPersianNum($hours) . ' ساعت پیش';
    }
    
    if ($diff < 604800) {
        $days = (int)($diff / 86400);
        return toPersianNum($days) . ' روز پیش';
    }
    
    if ($diff < 2592000) {
        $weeks = (int)($diff / 604800);
        return toPersianNum($weeks) . ' هفته پیش';
    }
    
    return toJalaliPersian($timestamp);
}

/**
 * فرمت قیمت با جداکننده
 */
function formatPrice($price, $suffix = ' تومان') {
    return toPersianNum(number_format($price)) . $suffix;
}

/**
 * نام روز هفته به فارسی
 */
function persianDayName($dayNumber) {
    $days = [
        0 => 'شنبه',
        1 => 'یکشنبه', 
        2 => 'دوشنبه',
        3 => 'سه‌شنبه',
        4 => 'چهارشنبه',
        5 => 'پنجشنبه',
        6 => 'جمعه'
    ];
    return $days[$dayNumber] ?? '';
}

/**
 * شماره روز هفته امروز (شنبه = 0)
 */
function persianDayOfWeek() {
    $day = date('w');
    // تبدیل: یکشنبه=0 در PHP به شنبه=0 در فارسی
    return ($day + 1) % 7;
}

/**
 * نام ماه فارسی
 */
function persianMonthName($monthNumber) {
    $months = [
        1 => 'فروردین',
        2 => 'اردیبهشت',
        3 => 'خرداد',
        4 => 'تیر',
        5 => 'مرداد',
        6 => 'شهریور',
        7 => 'مهر',
        8 => 'آبان',
        9 => 'آذر',
        10 => 'دی',
        11 => 'بهمن',
        12 => 'اسفند'
    ];
    return $months[$monthNumber] ?? '';
}

/**
 * تشخیص موبایل
 */
function isMobile() {
    return preg_match('/Mobile|Android|iPhone|iPad|iPod|webOS|BlackBerry|Opera Mini|IEMobile/i', 
                      $_SERVER['HTTP_USER_AGENT'] ?? '');
}

/**
 * ریدایرکت با پیام
 */
function redirect($url, $message = '', $type = 'success') {
    if ($message) {
        $_SESSION['flash_message'] = $message;
        $_SESSION['flash_type'] = $type;
    }
    header("Location: $url");
    exit;
}

/**
 * نمایش پیام فلش
 */
function showFlash() {
    if (isset($_SESSION['flash_message'])) {
        $message = $_SESSION['flash_message'];
        $type = $_SESSION['flash_type'] ?? 'info';
        unset($_SESSION['flash_message'], $_SESSION['flash_type']);
        return "<div class='alert alert-{$type}'>{$message}</div>";
    }
    return '';
}

/**
 * تولید شماره فاکتور
 */
function generateInvoiceNumber($pdo) {
    $date = date('Ymd');
    $stmt = $pdo->query("SELECT COUNT(*) FROM invoices WHERE DATE(created_at) = CURDATE()");
    $count = $stmt->fetchColumn() + 1;
    return "INV-{$date}-" . str_pad($count, 4, '0', STR_PAD_LEFT);
}

/**
 * محاسبه اختلاف روز
 */
function daysDiff($date1, $date2 = null) {
    $d1 = new DateTime($date1);
    $d2 = $date2 ? new DateTime($date2) : new DateTime();
    return $d1->diff($d2)->days;
}

/**
 * تعیین وضعیت رنگی مشتری
 */
function getCustomerColorStatus($lastOrderDate) {
    if (!$lastOrderDate) return 'white';
    
    $days = daysDiff($lastOrderDate);
    
    if ($days <= 7) return 'green';
    if ($days <= 14) return 'yellow';
    if ($days <= 30) return 'orange';
    return 'red';
}

/**
 * نام فارسی وضعیت رنگی
 */
function colorStatusName($status) {
    $names = [
        'white' => 'جدید',
        'green' => 'فعال',
        'yellow' => 'هشدار',
        'orange' => 'در خطر',
        'red' => 'از دست رفته',
        'purple' => 'VIP'
    ];
    return $names[$status] ?? $status;
}

/**
 * نام فارسی نقش کاربر
 */
function roleName($role) {
    $roles = [
        'admin' => 'مدیر سیستم',
        'supervisor' => 'سوپروایزر',
        'visitor' => 'ویزیتور'
    ];
    return $roles[$role] ?? $role;
}

/**
 * Escape خروجی HTML
 */
function e($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * بررسی AJAX request
 */
function isAjax() {
    return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
           strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

/**
 * پاسخ JSON
 */
function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
