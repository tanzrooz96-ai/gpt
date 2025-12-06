<?php
/**
 * توابع تاریخ شمسی
 * تبدیل میلادی به شمسی و برعکس
 * با محافظت از تعریف تکراری
 */

/**
 * تبدیل تاریخ میلادی به شمسی
 */
if (!function_exists('gregorianToJalali')) {
    function gregorianToJalali($gy, $gm, $gd) {
        $g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
        $days = 355666 + (365 * $gy) + floor(($gy2 + 3) / 4) - floor(($gy2 + 99) / 100) + floor(($gy2 + 399) / 400) + $gd + $g_d_m[$gm - 1];
        $jy = -1595 + (33 * floor($days / 12053));
        $days %= 12053;
        $jy += 4 * floor($days / 1461);
        $days %= 1461;
        if ($days > 365) {
            $jy += floor(($days - 1) / 365);
            $days = ($days - 1) % 365;
        }
        if ($days < 186) {
            $jm = 1 + floor($days / 31);
            $jd = 1 + ($days % 31);
        } else {
            $jm = 7 + floor(($days - 186) / 30);
            $jd = 1 + (($days - 186) % 30);
        }
        return [$jy, $jm, $jd];
    }
}

/**
 * تبدیل تاریخ شمسی به میلادی
 */
if (!function_exists('jalaliToGregorian')) {
    function jalaliToGregorian($jy, $jm, $jd) {
        $jy += 1595;
        $days = -355668 + (365 * $jy) + (floor($jy / 33) * 8) + floor((($jy % 33) + 3) / 4) + $jd + (($jm < 7) ? ($jm - 1) * 31 : (($jm - 7) * 30) + 186);
        $gy = 400 * floor($days / 146097);
        $days %= 146097;
        if ($days > 36524) {
            $gy += 100 * floor(--$days / 36524);
            $days %= 36524;
            if ($days >= 365) $days++;
        }
        $gy += 4 * floor($days / 1461);
        $days %= 1461;
        if ($days > 365) {
            $gy += floor(($days - 1) / 365);
            $days = ($days - 1) % 365;
        }
        $gd = $days + 1;
        $sal_a = [0, 31, (($gy % 4 == 0 && $gy % 100 != 0) || ($gy % 400 == 0)) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
        for ($gm = 0; $gm < 13 && $gd > $sal_a[$gm]; $gm++) {
            $gd -= $sal_a[$gm];
        }
        return [$gy, $gm, $gd];
    }
}

/**
 * دریافت تاریخ شمسی امروز
 */
if (!function_exists('todayJalali')) {
    function todayJalali($format = 'Y/m/d') {
        return dateToJalali(date('Y-m-d'), $format);
    }
}

/**
 * تبدیل تاریخ میلادی به شمسی با فرمت دلخواه
 */
if (!function_exists('dateToJalali')) {
    function dateToJalali($date, $format = 'Y/m/d') {
        if (empty($date)) return '';
        
        $timestamp = is_numeric($date) ? $date : strtotime($date);
        if (!$timestamp) return '';
        
        $gy = (int)date('Y', $timestamp);
        $gm = (int)date('m', $timestamp);
        $gd = (int)date('d', $timestamp);
        
        list($jy, $jm, $jd) = gregorianToJalali($gy, $gm, $gd);
        
        $months = ['', 'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
        $days = ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه'];
        
        $result = $format;
        $result = str_replace('Y', $jy, $result);
        $result = str_replace('y', substr($jy, 2), $result);
        $result = str_replace('m', str_pad($jm, 2, '0', STR_PAD_LEFT), $result);
        $result = str_replace('n', $jm, $result);
        $result = str_replace('d', str_pad($jd, 2, '0', STR_PAD_LEFT), $result);
        $result = str_replace('j', $jd, $result);
        $result = str_replace('F', $months[$jm], $result);
        $result = str_replace('l', $days[(int)date('w', $timestamp)], $result);
        $result = str_replace('H', date('H', $timestamp), $result);
        $result = str_replace('i', date('i', $timestamp), $result);
        $result = str_replace('s', date('s', $timestamp), $result);
        
        return $result;
    }
}

/**
 * تبدیل تاریخ شمسی به میلادی
 */
if (!function_exists('jalaliToDate')) {
    function jalaliToDate($jalaliDate, $format = 'Y-m-d') {
        if (empty($jalaliDate)) return '';
        
        $parts = preg_split('/[\/\-]/', $jalaliDate);
        if (count($parts) < 3) return '';
        
        list($jy, $jm, $jd) = array_map('intval', $parts);
        list($gy, $gm, $gd) = jalaliToGregorian($jy, $jm, $jd);
        
        return date($format, mktime(0, 0, 0, $gm, $gd, $gy));
    }
}

/**
 * تبدیل اعداد به فارسی
 */
if (!function_exists('toPersianNum')) {
    function toPersianNum($num) {
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        return str_replace($english, $persian, (string)$num);
    }
}

/**
 * تبدیل اعداد فارسی به انگلیسی
 */
if (!function_exists('toEnglishNum')) {
    function toEnglishNum($num) {
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        return str_replace($persian, $english, (string)$num);
    }
}

/**
 * فرمت قیمت با جداکننده هزارگان فارسی
 */
if (!function_exists('formatPrice')) {
    function formatPrice($price, $suffix = ' تومان') {
        return toPersianNum(number_format($price)) . $suffix;
    }
}

/**
 * تاریخ و ساعت شمسی کامل
 */
if (!function_exists('jalaliDateTime')) {
    function jalaliDateTime($date = null, $format = 'l j F Y - H:i') {
        if ($date === null) {
            $date = date('Y-m-d H:i:s');
        }
        return dateToJalali($date, $format);
    }
}

/**
 * نمایش زمان گذشته به صورت نسبی
 */
if (!function_exists('timeAgo')) {
    function timeAgo($datetime) {
        $timestamp = is_numeric($datetime) ? $datetime : strtotime($datetime);
        $diff = time() - $timestamp;
        
        if ($diff < 60) {
            return 'لحظاتی پیش';
        } elseif ($diff < 3600) {
            $mins = floor($diff / 60);
            return toPersianNum($mins) . ' دقیقه پیش';
        } elseif ($diff < 86400) {
            $hours = floor($diff / 3600);
            return toPersianNum($hours) . ' ساعت پیش';
        } elseif ($diff < 604800) {
            $days = floor($diff / 86400);
            return toPersianNum($days) . ' روز پیش';
        } elseif ($diff < 2592000) {
            $weeks = floor($diff / 604800);
            return toPersianNum($weeks) . ' هفته پیش';
        } else {
            return dateToJalali($timestamp, 'j F Y');
        }
    }
}

/**
 * دریافت روز هفته به فارسی
 */
if (!function_exists('persianDayOfWeek')) {
    function persianDayOfWeek($date = null) {
        $days = ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه'];
        $timestamp = $date ? strtotime($date) : time();
        return $days[(int)date('w', $timestamp)];
    }
}

/**
 * دریافت نام ماه شمسی
 */
if (!function_exists('persianMonth')) {
    function persianMonth($month) {
        $months = ['', 'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
        return $months[(int)$month] ?? '';
    }
}

/**
 * دریافت شماره روز هفته فارسی (شنبه=1، جمعه=7)
 * برای استفاده در کوئری دیتابیس
 */
if (!function_exists('getPersianDayNumber')) {
    function getPersianDayNumber($date = null) {
        $timestamp = $date ? strtotime($date) : time();
        $dayOfWeek = (int)date('w', $timestamp); // 0=یکشنبه, 6=شنبه
        
        // تبدیل به فارسی: شنبه=1, یکشنبه=2, ..., جمعه=7
        $persianDay = $dayOfWeek + 2;
        if ($persianDay > 7) $persianDay -= 7;
        
        return $persianDay;
    }
}

/**
 * دریافت شماره روز هفته MySQL برای فارسی
 * DAYOFWEEK در MySQL: 1=یکشنبه, 7=شنبه
 * فارسی: 1=شنبه, 7=جمعه
 */
if (!function_exists('mysqlDayToPersian')) {
    function mysqlDayToPersian($mysqlDay) {
        // MySQL: 1=Sun, 2=Mon, 3=Tue, 4=Wed, 5=Thu, 6=Fri, 7=Sat
        // Persian: 1=Sat, 2=Sun, 3=Mon, 4=Tue, 5=Wed, 6=Thu, 7=Fri
        $map = [1=>2, 2=>3, 3=>4, 4=>5, 5=>6, 6=>7, 7=>1];
        return $map[$mysqlDay] ?? 1;
    }
}

/**
 * دریافت DAYOFWEEK MySQL برای روز فارسی
 */
if (!function_exists('persianDayToMysql')) {
    function persianDayToMysql($persianDay) {
        // Persian: 1=Sat, 2=Sun, 3=Mon, 4=Tue, 5=Wed, 6=Thu, 7=Fri
        // MySQL: 1=Sun, 2=Mon, 3=Tue, 4=Wed, 5=Thu, 6=Fri, 7=Sat
        $map = [1=>7, 2=>1, 3=>2, 4=>3, 5=>4, 6=>5, 7=>6];
        return $map[$persianDay] ?? 7;
    }
}
