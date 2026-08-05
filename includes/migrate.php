<?php
/**
 * مهاجرت‌های دیتابیس.
 *
 * فایل‌های db/migrations/*.sql به ترتیب نام اجرا می‌شوند و نامشان در جدول
 * migrations ثبت می‌شود تا دوباره اجرا نشوند. این کار به‌روزرسانی نسخه‌های
 * بعدی را بدون دست‌کاری دستی دیتابیس ممکن می‌کند.
 */

declare(strict_types=1);

final class Migrate
{
    private static function ensureTable(): void
    {
        DB::run(
            'CREATE TABLE IF NOT EXISTS migrations (
               name       VARCHAR(160) NOT NULL,
               applied_at DATETIME     NOT NULL,
               PRIMARY KEY (name)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    /** @return string[] نام فایل‌های اجرانشده */
    public static function pending(): array
    {
        self::ensureTable();

        $dir   = APP_ROOT . '/db/migrations';
        $files = is_dir($dir) ? (glob($dir . '/*.sql') ?: []) : [];
        sort($files);

        $applied = array_flip(DB::column('SELECT name FROM migrations LIMIT 500'));

        $out = [];
        foreach ($files as $f) {
            $name = basename($f);
            if (!isset($applied[$name])) {
                $out[] = $name;
            }
        }
        return $out;
    }

    /**
     * اجرای مهاجرت‌های باقی‌مانده.
     * @return array{applied:string[], errors:string[]}
     */
    public static function run(): array
    {
        self::ensureTable();

        $applied = [];
        $errors  = [];

        foreach (self::pending() as $name) {
            $path = APP_ROOT . '/db/migrations/' . $name;
            $sql  = file_get_contents($path);
            if ($sql === false) {
                $errors[] = $name . ': فایل خوانده نشد';
                continue;
            }

            // حذف کامنت‌های خطی، سپس اجرای دستور به دستور
            $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;

            try {
                foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
                    DB::run($stmt);
                }
                DB::run(
                    'INSERT INTO migrations (name, applied_at) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE applied_at = VALUES(applied_at)',
                    [$name, date('Y-m-d H:i:s')]
                );
                $applied[] = $name;
                Audit::log('migration_applied', 'migration', null, ['name' => $name]);
            } catch (Throwable $e) {
                $errors[] = $name . ': ' . $e->getMessage();
                Audit::error('migration', $name . ' — ' . $e->getMessage());
                // مهاجرت بعدی ممکن است به این یکی وابسته باشد، پس متوقف می‌شویم
                break;
            }
        }

        return ['applied' => $applied, 'errors' => $errors];
    }
}
