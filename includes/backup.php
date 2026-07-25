<?php
/**
 * بک‌آپ کامل دیتابیس.
 *
 * دو مسیر دارد چون روی شِیرد-هاستینگ همیشه exec در دسترس نیست:
 *   ۱) mysqldump (سریع‌تر، ترجیح اول)
 *   ۲) خروجی گرفتن با PHP خالص (همیشه کار می‌کند)
 */

declare(strict_types=1);

final class Backup
{
    public static function dir(): string
    {
        $dir = rtrim((string)App::config('storage.path', APP_ROOT . '/storage'), '/') . '/backups';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }

    /**
     * ساخت بک‌آپ.
     * @return array{ok:bool, file?:string, size?:int, error?:string, method?:string}
     */
    public static function create(string $kind = 'manual', ?int $userId = null): array
    {
        $dir = self::dir();
        if (!is_writable($dir)) {
            return self::record($kind, $userId, '', 0, false, 'پوشه بک‌آپ قابل نوشتن نیست.');
        }

        [$jy, $jm, $jd] = Jalali::today();
        $name = sprintf('backup-%04d%02d%02d-%s-%s.sql', $jy, $jm, $jd, date('His'), bin2hex(random_bytes(3)));
        $path = $dir . '/' . $name;

        $method = 'php';
        $ok = false;

        // --- مسیر ۱: mysqldump ---
        if (self::canExec()) {
            $ok = self::viaMysqldump($path);
            if ($ok) {
                $method = 'mysqldump';
            }
        }

        // --- مسیر ۲: PHP خالص ---
        if (!$ok) {
            try {
                self::viaPhp($path);
                $ok = is_file($path) && filesize($path) > 0;
            } catch (Throwable $e) {
                @unlink($path);
                return self::record($kind, $userId, $name, 0, false, $e->getMessage());
            }
        }

        if (!$ok) {
            @unlink($path);
            return self::record($kind, $userId, $name, 0, false, 'ساخت فایل بک‌آپ ناموفق بود.');
        }

        // فشرده‌سازی در صورت وجود zlib — حجم بک‌آپ SQL معمولاً ۸ تا ۱۰ برابر کم می‌شود
        if (function_exists('gzencode')) {
            $raw = file_get_contents($path);
            if ($raw !== false) {
                $gz = gzencode($raw, 6);
                if ($gz !== false && file_put_contents($path . '.gz', $gz) !== false) {
                    @unlink($path);
                    $path .= '.gz';
                    $name .= '.gz';
                }
            }
        }

        @chmod($path, 0640);
        $size = (int)filesize($path);

        self::prune();
        App::set('last_backup_at', date('Y-m-d H:i:s'), $userId);

        return self::record($kind, $userId, $name, $size, true, null, $method);
    }

    private static function canExec(): bool
    {
        if (!function_exists('exec')) {
            return false;
        }
        $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
        return !in_array('exec', $disabled, true);
    }

    private static function viaMysqldump(string $path): bool
    {
        $c   = App::config('db', []);
        $bin = (string)($c['mysqldump'] ?? 'mysqldump');

        // رمز از طریق متغیر محیطی می‌رود تا در لیست پروسه‌ها دیده نشود
        $cmd = sprintf(
            'MYSQL_PWD=%s %s --host=%s --port=%d --user=%s --default-character-set=utf8mb4 '
            . '--single-transaction --quick --skip-lock-tables --routines --no-tablespaces %s 2>&1',
            escapeshellarg((string)($c['pass'] ?? '')),
            escapeshellcmd($bin),
            escapeshellarg((string)($c['host'] ?? 'localhost')),
            (int)($c['port'] ?? 3306),
            escapeshellarg((string)($c['user'] ?? '')),
            escapeshellarg((string)($c['name'] ?? ''))
        );

        $out  = [];
        $code = 0;
        @exec($cmd . ' > ' . escapeshellarg($path), $out, $code);

        return $code === 0 && is_file($path) && filesize($path) > 100;
    }

    /** خروجی گرفتن با PHP — ردیف‌ها دسته‌ای خوانده می‌شوند تا حافظه پر نشود */
    private static function viaPhp(string $path): void
    {
        $fh = fopen($path, 'wb');
        if (!$fh) {
            throw new RuntimeException('ساخت فایل بک‌آپ ممکن نشد.');
        }

        $pdo = DB::pdo();
        $db  = (string)App::config('db.name');

        fwrite($fh, "-- بک‌آپ سامانه پخش\n");
        fwrite($fh, '-- دیتابیس: ' . $db . "\n");
        fwrite($fh, '-- تاریخ: ' . Jalali::dateTime() . ' (' . date('c') . ")\n\n");
        fwrite($fh, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

        $tables = DB::column('SHOW TABLES');

        foreach ($tables as $table) {
            $create = DB::one('SHOW CREATE TABLE `' . str_replace('`', '', $table) . '`');
            $ddl    = $create['Create Table'] ?? ($create['Create View'] ?? null);
            if ($ddl === null) {
                continue;
            }

            fwrite($fh, "\n-- ---------- $table ----------\n");
            fwrite($fh, "DROP TABLE IF EXISTS `$table`;\n");
            fwrite($fh, $ddl . ";\n\n");

            // خواندن صفحه‌به‌صفحه تا جدول‌های بزرگ حافظه را پر نکنند
            $offset = 0;
            $chunk  = 500;

            while (true) {
                $rows = DB::all("SELECT * FROM `$table` LIMIT $chunk OFFSET $offset");
                if (!$rows) {
                    break;
                }

                $cols = '`' . implode('`,`', array_keys($rows[0])) . '`';
                $vals = [];
                foreach ($rows as $row) {
                    $parts = [];
                    foreach ($row as $v) {
                        if ($v === null) {
                            $parts[] = 'NULL';
                        } elseif (is_int($v) || is_float($v)) {
                            $parts[] = (string)$v;
                        } else {
                            $parts[] = $pdo->quote((string)$v);
                        }
                    }
                    $vals[] = '(' . implode(',', $parts) . ')';
                }

                fwrite($fh, "INSERT INTO `$table` ($cols) VALUES\n" . implode(",\n", $vals) . ";\n");

                if (count($rows) < $chunk) {
                    break;
                }
                $offset += $chunk;
            }
        }

        fwrite($fh, "\nSET FOREIGN_KEY_CHECKS=1;\n");
        fclose($fh);
    }

    /** حذف بک‌آپ‌های قدیمی طبق تنظیم نگهداری */
    public static function prune(): int
    {
        $keep = max(1, App::getInt('backup_keep', (int)App::config('storage.backup_keep', 14)));
        $files = self::listFiles();

        $removed = 0;
        foreach (array_slice($files, $keep) as $f) {
            if (@unlink($f['path'])) {
                DB::run('DELETE FROM backups WHERE filename = ?', [$f['name']]);
                $removed++;
            }
        }
        return $removed;
    }

    /** فایل‌های موجود، جدیدترین اول */
    public static function listFiles(): array
    {
        $dir = self::dir();
        $out = [];

        foreach (glob($dir . '/backup-*.sql*') ?: [] as $path) {
            $out[] = [
                'name' => basename($path),
                'path' => $path,
                'size' => (int)@filesize($path),
                'time' => (int)@filemtime($path),
            ];
        }

        usort($out, static fn($a, $b) => $b['time'] <=> $a['time']);
        return $out;
    }

    private static function record(
        string $kind, ?int $userId, string $name, int $size,
        bool $ok, ?string $error = null, string $method = ''
    ): array {
        try {
            DB::insert('backups', [
                'filename'   => $name,
                'size_bytes' => $size,
                'kind'       => $kind === 'auto' ? 'auto' : 'manual',
                'status'     => $ok ? 'ok' : 'failed',
                'message'    => $error === null ? $method : mb_substr($error, 0, 500, 'UTF-8'),
                'created_by' => $userId,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            // ثبت نشدن در جدول نباید خودِ بک‌آپ را باطل کند
        }

        Audit::log($ok ? 'backup_created' : 'backup_failed', 'backup', null,
            ['file' => $name, 'kind' => $kind, 'error' => $error]);

        return $ok
            ? ['ok' => true, 'file' => $name, 'size' => $size, 'method' => $method]
            : ['ok' => false, 'error' => $error ?? 'خطای نامشخص'];
    }

    public static function humanSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return Jalali::faDigits((string)$bytes) . ' بایت';
        }
        if ($bytes < 1048576) {
            return Jalali::faDigits(number_format($bytes / 1024, 1)) . ' کیلوبایت';
        }
        return Jalali::faDigits(number_format($bytes / 1048576, 2)) . ' مگابایت';
    }
}
