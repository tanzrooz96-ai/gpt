<?php
/** توابع تقویم جلالی — تبدیل میلادی↔شمسی و قالب‌بندی فارسی */

function gregorian_to_jalali(int $gy, int $gm, int $gd): array
{
    $g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = 355666 + (365 * $gy) + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100)
          + intdiv($gy2 + 399, 400) + $gd + $g_d_m[$gm - 1];
    $jy = -1595 + (33 * intdiv($days, 12053));
    $days %= 12053;
    $jy += 4 * intdiv($days, 1461);
    $days %= 1461;
    if ($days > 365) {
        $jy += intdiv($days - 1, 365);
        $days = ($days - 1) % 365;
    }
    if ($days < 186) {
        $jm = 1 + intdiv($days, 31);
        $jd = 1 + ($days % 31);
    } else {
        $jm = 7 + intdiv($days - 186, 30);
        $jd = 1 + (($days - 186) % 30);
    }
    return [$jy, $jm, $jd];
}

function jalali_to_gregorian(int $jy, int $jm, int $jd): array
{
    $jy += 1595;
    $days = -355668 + (365 * $jy) + (intdiv($jy, 33) * 8) + intdiv(($jy % 33) + 3, 4)
          + $jd + (($jm < 7) ? ($jm - 1) * 31 : (($jm - 7) * 30) + 186);
    $gy = 400 * intdiv($days, 146097);
    $days %= 146097;
    if ($days > 36524) {
        $gy += 100 * intdiv(--$days, 36524);
        $days %= 36524;
        if ($days >= 365) {
            $days++;
        }
    }
    $gy += 4 * intdiv($days, 1461);
    $days %= 1461;
    if ($days > 365) {
        $gy += intdiv($days - 1, 365);
        $days = ($days - 1) % 365;
    }
    $gd = $days + 1;
    $leap = (($gy % 4 === 0) && ($gy % 100 !== 0)) || ($gy % 400 === 0);
    $sal_a = [0, 31, $leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    $gm = 0;
    while ($gm < 13 && $gd > $sal_a[$gm]) {
        $gd -= $sal_a[$gm];
        $gm++;
    }
    return [$gy, $gm, $gd];
}

const JALALI_MONTHS = ['', 'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور',
                       'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
const JALALI_DAYS = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'];

/** تبدیل ارقام لاتین به فارسی */
function fa_digits($str): string
{
    return str_replace(
        ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
        ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'],
        (string) $str
    );
}

/** قالب‌بندی مبلغ: ۱٬۲۳۴٬۵۶۷ */
function fa_money($amount): string
{
    return fa_digits(number_format((float) $amount, 0, '.', '٬'));
}

/** «۱۴۰۵/۰۵/۰۲» از یک DATETIME میلادی */
function jdate_short(?string $datetime): string
{
    if (!$datetime) {
        return '—';
    }
    $ts = strtotime($datetime);
    [$jy, $jm, $jd] = gregorian_to_jalali((int) date('Y', $ts), (int) date('n', $ts), (int) date('j', $ts));
    return fa_digits(sprintf('%04d/%02d/%02d', $jy, $jm, $jd));
}

/** «شنبه ۲ مرداد ۱۴۰۵ — ۱۴:۳۰» */
function jdate_full(?string $datetime): string
{
    if (!$datetime) {
        return '—';
    }
    $ts = strtotime($datetime);
    [$jy, $jm, $jd] = gregorian_to_jalali((int) date('Y', $ts), (int) date('n', $ts), (int) date('j', $ts));
    $dow = JALALI_DAYS[(int) date('w', $ts) === 6 ? 0 : (int) date('w', $ts) + 1];
    return $dow . ' ' . fa_digits($jd) . ' ' . JALALI_MONTHS[$jm] . ' ' . fa_digits($jy)
         . ' — ' . fa_digits(date('H:i', $ts));
}

/** «۱۴:۳۰» */
function jtime(?string $datetime): string
{
    return $datetime ? fa_digits(date('H:i', strtotime($datetime))) : '—';
}

/** تاریخ شمسیِ امروز به صورت [y, m, d] */
function jtoday(): array
{
    return gregorian_to_jalali((int) date('Y'), (int) date('n'), (int) date('j'));
}

/** بازه‌ی میلادی (Y-m-d) برای «امروزِ» شمسی، «این هفته» (شنبه‌مبنا)، «این ماهِ» شمسی */
function jrange(string $period): array
{
    $today = date('Y-m-d');
    if ($period === 'today') {
        return [$today, $today];
    }
    if ($period === 'week') {
        // هفته‌ی شمسی از شنبه شروع می‌شود
        $w = (int) date('w'); // 0=Sun..6=Sat
        $sinceSat = ($w + 1) % 7;
        return [date('Y-m-d', strtotime("-{$sinceSat} days")), $today];
    }
    if ($period === 'month') {
        [$jy, $jm, ] = jtoday();
        [$gy, $gm, $gd] = jalali_to_gregorian($jy, $jm, 1);
        return [sprintf('%04d-%02d-%02d', $gy, $gm, $gd), $today];
    }
    // 30 روز اخیر به عنوان پیش‌فرض
    return [date('Y-m-d', strtotime('-29 days')), $today];
}
