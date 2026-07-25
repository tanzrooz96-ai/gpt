<?php
/**
 * تقویم جلالی (شمسی) — تبدیل، قالب‌بندی و بازه‌های تاریخی.
 * الگوریتم تبدیل بر پایه پیاده‌سازی مرجعِ jdf است و برای بازه ۱۲۰۰ تا ۱۵۰۰ شمسی دقیق است.
 *
 * قرارداد مهم: همه تاریخ‌ها در دیتابیس میلادی و در منطقه زمانی تهران ذخیره می‌شوند؛
 * تبدیل به شمسی فقط لایه نمایش است.
 */

declare(strict_types=1);

final class Jalali
{
    public const MONTHS = [
        1 => 'فروردین', 2 => 'اردیبهشت', 3 => 'خرداد', 4 => 'تیر',
        5 => 'مرداد', 6 => 'شهریور', 7 => 'مهر', 8 => 'آبان',
        9 => 'آذر', 10 => 'دی', 11 => 'بهمن', 12 => 'اسفند',
    ];

    /** کلید = خروجی date('w') یعنی ۰ برای یکشنبه */
    public const WEEKDAYS = [
        0 => 'یکشنبه', 1 => 'دوشنبه', 2 => 'سه‌شنبه', 3 => 'چهارشنبه',
        4 => 'پنجشنبه', 5 => 'جمعه', 6 => 'شنبه',
    ];

    private const FA_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

    // ---------------------------------------------------------------
    // تبدیل پایه
    // ---------------------------------------------------------------

    /** @return array{0:int,1:int,2:int} [سال، ماه، روز] شمسی */
    public static function fromGregorian(int $gy, int $gm, int $gd): array
    {
        $gDayOfMonth = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $gy2  = ($gm > 2) ? ($gy + 1) : $gy;
        $days = 355666 + (365 * $gy) + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100)
              + intdiv($gy2 + 399, 400) + $gd + $gDayOfMonth[$gm - 1];

        $jy    = -1595 + (33 * intdiv($days, 12053));
        $days %= 12053;
        $jy   += 4 * intdiv($days, 1461);
        $days %= 1461;

        if ($days > 365) {
            $jy  += intdiv($days - 1, 365);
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

    /** @return array{0:int,1:int,2:int} [سال، ماه، روز] میلادی */
    public static function toGregorian(int $jy, int $jm, int $jd): array
    {
        $jy  += 1595;
        $days = -355668 + (365 * $jy) + (intdiv($jy, 33) * 8) + intdiv(($jy % 33) + 3, 4)
              + $jd + (($jm < 7) ? ($jm - 1) * 31 : (($jm - 7) * 30) + 186);

        $gy    = 400 * intdiv($days, 146097);
        $days %= 146097;

        if ($days > 36524) {
            $days--;
            $gy   += 100 * intdiv($days, 36524);
            $days %= 36524;
            if ($days >= 365) {
                $days++;
            }
        }

        $gy   += 4 * intdiv($days, 1461);
        $days %= 1461;

        if ($days > 365) {
            $gy  += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }

        $gd     = $days + 1;
        $isLeap = (($gy % 4 === 0 && $gy % 100 !== 0) || ($gy % 400 === 0));
        $monthLen = [0, 31, $isLeap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];

        $gm = 0;
        while ($gm < 13 && $gd > $monthLen[$gm]) {
            $gd -= $monthLen[$gm];
            $gm++;
        }

        return [$gy, $gm, $gd];
    }

    public static function isLeapYear(int $jy): bool
    {
        return ((($jy + 12) % 33) % 4) === 1;
    }

    public static function daysInMonth(int $jy, int $jm): int
    {
        if ($jm <= 6) {
            return 31;
        }
        if ($jm <= 11) {
            return 30;
        }
        return self::isLeapYear($jy) ? 30 : 29;
    }

    // ---------------------------------------------------------------
    // قالب‌بندی
    // ---------------------------------------------------------------

    private static function ts($when): int
    {
        if ($when === null || $when === '' || $when === '0000-00-00 00:00:00') {
            return 0;
        }
        if (is_int($when)) {
            return $when;
        }
        if ($when instanceof DateTimeInterface) {
            return $when->getTimestamp();
        }
        $t = strtotime((string)$when);
        return $t === false ? 0 : $t;
    }

    /**
     * قالب‌بندی تاریخ شمسی.
     * الگوها: Y سال ۴رقمی، y دو رقمی، m ماه ۲رقمی، n ماه، M نام ماه،
     *          d روز ۲رقمی، j روز، l نام روز هفته، H ساعت، i دقیقه، s ثانیه
     */
    public static function format(string $pattern, $when = null, bool $faDigits = true): string
    {
        $ts = $when === null ? time() : self::ts($when);
        if ($ts === 0) {
            return '—';
        }

        [$jy, $jm, $jd] = self::fromGregorian(
            (int)date('Y', $ts), (int)date('n', $ts), (int)date('j', $ts)
        );

        $map = [
            'Y' => (string)$jy,
            'y' => substr((string)$jy, -2),
            'm' => str_pad((string)$jm, 2, '0', STR_PAD_LEFT),
            'n' => (string)$jm,
            'M' => self::MONTHS[$jm],
            'd' => str_pad((string)$jd, 2, '0', STR_PAD_LEFT),
            'j' => (string)$jd,
            'l' => self::WEEKDAYS[(int)date('w', $ts)],
            'H' => date('H', $ts),
            'i' => date('i', $ts),
            's' => date('s', $ts),
        ];

        $out = '';
        $len = strlen($pattern);
        for ($i = 0; $i < $len; $i++) {
            $ch = $pattern[$i];
            if ($ch === '\\' && $i + 1 < $len) {
                $out .= $pattern[++$i];
            } elseif (isset($map[$ch])) {
                $out .= $map[$ch];
            } else {
                $out .= $ch;
            }
        }

        return $faDigits ? self::faDigits($out) : $out;
    }

    /** ۱۴۰۳/۰۵/۱۲ */
    public static function date($when = null): string
    {
        return self::format('Y/m/d', $when);
    }

    /** ۱۴۰۳/۰۵/۱۲ ساعت ۱۴:۳۰ */
    public static function dateTime($when = null): string
    {
        return self::format('Y/m/d H:i', $when);
    }

    /** ۱۲ مرداد ۱۴۰۳ */
    public static function long($when = null): string
    {
        return self::format('j M Y', $when);
    }

    /** شنبه ۱۲ مرداد ۱۴۰۳ */
    public static function full($when = null): string
    {
        return self::format('l j M Y', $when);
    }

    /** «۳ دقیقه پیش» — برای لاگ‌ها و اعلان‌ها */
    public static function ago($when): string
    {
        $ts = self::ts($when);
        if ($ts === 0) {
            return '—';
        }
        $diff = time() - $ts;
        if ($diff < 0) {
            return self::dateTime($ts);
        }
        if ($diff < 60) {
            return 'همین الان';
        }
        if ($diff < 3600) {
            return self::faDigits((string)intdiv($diff, 60)) . ' دقیقه پیش';
        }
        if ($diff < 86400) {
            return self::faDigits((string)intdiv($diff, 3600)) . ' ساعت پیش';
        }
        if ($diff < 604800) {
            return self::faDigits((string)intdiv($diff, 86400)) . ' روز پیش';
        }
        return self::date($ts);
    }

    // ---------------------------------------------------------------
    // ارقام
    // ---------------------------------------------------------------

    public static function faDigits(string $s): string
    {
        return str_replace(['0','1','2','3','4','5','6','7','8','9'], self::FA_DIGITS, $s);
    }

    /** ارقام فارسی/عربی ورودی کاربر را به لاتین برمی‌گرداند */
    public static function enDigits(string $s): string
    {
        $fa = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
        $ar = ['٠','١','٢','٣','٤','٥','٦','٧','٨','٩'];
        $en = ['0','1','2','3','4','5','6','7','8','9'];
        return str_replace($ar, $en, str_replace($fa, $en, $s));
    }

    // ---------------------------------------------------------------
    // ورودی و بازه‌ها
    // ---------------------------------------------------------------

    /**
     * تبدیل «۱۴۰۳/۰۵/۱۲» یا «1403-5-12» به «2024-08-02».
     * در صورت نامعتبر بودن null برمی‌گرداند.
     */
    public static function parseToGregorian(?string $input): ?string
    {
        if ($input === null || trim($input) === '') {
            return null;
        }
        $s = self::enDigits(trim($input));
        if (!preg_match('/^(\d{4})[\/\-\.](\d{1,2})[\/\-\.](\d{1,2})$/', $s, $m)) {
            return null;
        }
        $jy = (int)$m[1];
        $jm = (int)$m[2];
        $jd = (int)$m[3];
        if ($jm < 1 || $jm > 12 || $jd < 1 || $jd > self::daysInMonth($jy, $jm)) {
            return null;
        }
        [$gy, $gm, $gd] = self::toGregorian($jy, $jm, $jd);
        return sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
    }

    /** امروز شمسی به‌صورت [سال، ماه، روز] */
    public static function today(): array
    {
        return self::fromGregorian((int)date('Y'), (int)date('n'), (int)date('j'));
    }

    /**
     * بازه‌های آماده گزارش‌گیری.
     * خروجی: ['from' => 'Y-m-d H:i:s', 'to' => 'Y-m-d H:i:s', 'label' => '...']
     *
     * توجه: هفته در تقویم ایران از شنبه شروع می‌شود.
     */
    public static function range(string $preset): array
    {
        [$jy, $jm, $jd] = self::today();

        switch ($preset) {
            case 'today':
                $start = mktime(0, 0, 0);
                $end   = $start + 86400;
                $label = 'امروز';
                break;

            case 'yesterday':
                $start = mktime(0, 0, 0) - 86400;
                $end   = $start + 86400;
                $label = 'دیروز';
                break;

            case 'week':
                // date('w'): 6 = شنبه → آغاز هفته
                $dow   = (int)date('w');
                $back  = ($dow + 1) % 7;
                $start = mktime(0, 0, 0) - ($back * 86400);
                $end   = $start + (7 * 86400);
                $label = 'این هفته';
                break;

            case 'month':
                [$gy, $gm, $gd] = self::toGregorian($jy, $jm, 1);
                $start = mktime(0, 0, 0, $gm, $gd, $gy);
                $end   = $start + (self::daysInMonth($jy, $jm) * 86400);
                $label = 'ماه ' . self::MONTHS[$jm];
                break;

            case 'last_month':
                $pm = $jm - 1;
                $py = $jy;
                if ($pm < 1) {
                    $pm = 12;
                    $py--;
                }
                [$gy, $gm, $gd] = self::toGregorian($py, $pm, 1);
                $start = mktime(0, 0, 0, $gm, $gd, $gy);
                $end   = $start + (self::daysInMonth($py, $pm) * 86400);
                $label = 'ماه ' . self::MONTHS[$pm];
                break;

            case 'year':
                [$gy, $gm, $gd] = self::toGregorian($jy, 1, 1);
                $start = mktime(0, 0, 0, $gm, $gd, $gy);
                [$ny, $nm, $nd] = self::toGregorian($jy + 1, 1, 1);
                $end   = mktime(0, 0, 0, $nm, $nd, $ny);
                $label = 'سال ' . self::faDigits((string)$jy);
                break;

            case 'last7':
                $start = mktime(0, 0, 0) - (6 * 86400);
                $end   = mktime(0, 0, 0) + 86400;
                $label = '۷ روز اخیر';
                break;

            case 'last30':
            default:
                $start = mktime(0, 0, 0) - (29 * 86400);
                $end   = mktime(0, 0, 0) + 86400;
                $label = '۳۰ روز اخیر';
                break;
        }

        return [
            'from'  => date('Y-m-d H:i:s', $start),
            // انتهای بازه انحصاری است (کوئری‌ها با  < to  نوشته می‌شوند)
            'to'    => date('Y-m-d H:i:s', $end),
            'label' => $label,
        ];
    }
}
