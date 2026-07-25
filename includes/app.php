<?php
/**
 * پیکربندی برنامه + تنظیمات قابل ویرایش از پنل ادمین.
 *
 * تفاوت config و setting:
 *   config  = چیزهای زیرساختی (دیتابیس، کلیدها) — در فایل، بدون UI
 *   setting = چیزهای کاری (نرخ پورسانت، فعال/غیرفعال بخش‌ها) — در دیتابیس، با UI
 */

declare(strict_types=1);

final class App
{
    private static array $config   = [];
    private static ?array $settings = null;

    public static function boot(array $config): void
    {
        self::$config = $config;
    }

    /** App::config('db.host') */
    public static function config(string $path, $default = null)
    {
        $node = self::$config;
        foreach (explode('.', $path) as $seg) {
            if (!is_array($node) || !array_key_exists($seg, $node)) {
                return $default;
            }
            $node = $node[$seg];
        }
        return $node;
    }

    // -----------------------------------------------------------------
    // تنظیمات دیتابیسی
    // -----------------------------------------------------------------

    /** پیش‌فرض‌ها — مرجع واحد؛ هیچ مقدار کاری جای دیگری هاردکد نیست */
    public static function defaultSettings(): array
    {
        return [
            'company_name'            => 'شرکت پخش',

            // --- پورسانت ---
            // flat = نرخ ثابت به ازای هر امتیاز | tiered = جدول پله‌ای
            'commission_mode'         => 'flat',
            'commission_rate'         => '1000',   // تومان به ازای هر امتیاز

            // --- کنترل قیمت و تخفیف (پیش‌فرض غیرفعال، طبق درخواست) ---
            'enforce_price_floor'     => '0',
            'enforce_discount_cap'    => '0',
            // حداکثر درصد تخفیف بدون تایید سرپرست
            'discount_cap_percent'    => '10',
            // حداکثر مبلغ تخفیف بدون تایید سرپرست (۰ = بدون سقف مبلغی)
            'discount_cap_amount'     => '0',
            // کف قیمت به‌صورت درصدی از قیمت مرجع کالا؛ چون کالا قیمت ثابت ندارد،
            // مبنا میانگین قیمت فروش ۹۰ روز اخیر همان کالا است.
            'price_floor_percent'     => '80',

            // --- فعال/غیرفعال کردن بخش‌ها ---
            'feature_reports'         => '1',
            'feature_customers'       => '1',
            'feature_products'        => '1',
            'feature_loading'         => '1',
            'feature_offline'         => '1',
            'feature_debt_report'     => '1',

            // --- فاکتور ---
            'invoice_prefix'          => 'F',
            'loading_prefix'          => 'L',
            // اجازه ثبت ویزیت بدون هیچ قلم کالا (ویزیت بی‌نتیجه)
            'allow_empty_visit'       => '1',

            // --- بک‌آپ ---
            'backup_enabled'          => '1',
            'backup_keep'             => '14',
            'last_backup_at'          => '',

            // --- ظاهر ---
            'items_per_page'          => '25',
        ];
    }

    private static function load(): void
    {
        if (self::$settings !== null) {
            return;
        }
        self::$settings = self::defaultSettings();
        try {
            foreach (DB::all('SELECT setting_key, setting_value FROM settings') as $row) {
                self::$settings[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
            // اگر جدول هنوز ساخته نشده (قبل از نصب) با پیش‌فرض‌ها ادامه بده
        }
    }

    public static function get(string $key, $default = null)
    {
        self::load();
        return self::$settings[$key] ?? $default;
    }

    public static function getInt(string $key, int $default = 0): int
    {
        $v = self::get($key);
        return ($v === null || $v === '') ? $default : (int)$v;
    }

    public static function getFloat(string $key, float $default = 0.0): float
    {
        $v = self::get($key);
        return ($v === null || $v === '') ? $default : (float)$v;
    }

    public static function enabled(string $key): bool
    {
        return (string)self::get($key, '0') === '1';
    }

    public static function all(): array
    {
        self::load();
        return self::$settings;
    }

    public static function set(string $key, $value, ?int $userId = null): void
    {
        DB::run(
            'INSERT INTO settings (setting_key, setting_value, updated_by, updated_at)
             VALUES (?,?,?,NOW())
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value),
                                     updated_by    = VALUES(updated_by),
                                     updated_at    = VALUES(updated_at)',
            [$key, (string)$value, $userId]
        );
        self::load();
        self::$settings[$key] = (string)$value;
    }

    /**
     * آیا یک بخش از سیستم فعال است؟ ادمین همیشه دسترسی دارد تا بتواند
     * بخشِ خاموش‌شده را دوباره روشن کند.
     */
    public static function featureOn(string $feature): bool
    {
        if (self::enabled($feature)) {
            return true;
        }
        return Auth::isAdmin();
    }

    // -----------------------------------------------------------------
    // پورسانت
    // -----------------------------------------------------------------

    /** تبدیل امتیاز به مبلغ پورسانت طبق تنظیمات ادمین */
    public static function commissionFor(int $points): float
    {
        if ($points <= 0) {
            return 0.0;
        }

        if (self::get('commission_mode') !== 'tiered') {
            return round($points * self::getFloat('commission_rate'), 2);
        }

        // جدول پله‌ای: هر پله نرخ خودش را روی امتیازهای همان بازه اعمال می‌کند
        $tiers = DB::all(
            'SELECT min_points, max_points, rate_per_point
             FROM commission_tiers ORDER BY sort_order, min_points LIMIT 50'
        );
        if (!$tiers) {
            return round($points * self::getFloat('commission_rate'), 2);
        }

        $total = 0.0;
        foreach ($tiers as $t) {
            $min = (int)$t['min_points'];
            $max = $t['max_points'] === null ? PHP_INT_MAX : (int)$t['max_points'];
            if ($points <= $min) {
                continue;
            }
            $inTier = min($points, $max) - $min;
            if ($inTier > 0) {
                $total += $inTier * (float)$t['rate_per_point'];
            }
        }
        return round($total, 2);
    }
}
