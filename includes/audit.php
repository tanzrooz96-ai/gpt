<?php
/**
 * لاگ رویدادها، ورودها و خطاها.
 * نوشتن در لاگ هرگز نباید باعث خطای صفحه شود — همه‌جا داخل try/catch.
 */

declare(strict_types=1);

final class Audit
{
    /** رویداد کاری: ساخت فاکتور، تغییر وضعیت، ویرایش کاربر و ... */
    public static function log(string $action, ?string $entity = null, $entityId = null, array $details = []): void
    {
        try {
            $u = Auth::user();
            DB::insert('audit_log', [
                'user_id'    => $u['id']       ?? null,
                'username'   => $u['username'] ?? null,
                'action'     => $action,
                'entity'     => $entity,
                'entity_id'  => $entityId === null ? null : (string)$entityId,
                'details'    => $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
                'ip'         => clientIp(),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            self::toFile('audit', $action . ' :: ' . $e->getMessage());
        }
    }

    public static function loginAttempt(string $username, bool $success, ?int $userId = null, ?string $reason = null): void
    {
        try {
            DB::insert('login_log', [
                'user_id'    => $userId,
                'username'   => substr($username, 0, 64),
                'success'    => $success ? 1 : 0,
                'reason'     => $reason,
                'ip'         => clientIp(),
                'user_agent' => userAgent(),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            self::toFile('login', $username . ' :: ' . $e->getMessage());
        }
    }

    public static function error(string $level, string $message, ?string $file = null, ?int $line = null, ?string $trace = null): void
    {
        $fingerprint = md5($level . '|' . $message . '|' . $file . '|' . $line);

        try {
            if (!DB::isConnected()) {
                throw new RuntimeException('no db connection');
            }
            DB::insert('error_log', [
                'level'       => substr($level, 0, 16),
                'message'     => mb_substr($message, 0, 4000, 'UTF-8'),
                'file'        => $file === null ? null : substr($file, -255),
                'line'        => $line,
                'trace'       => $trace === null ? null : mb_substr($trace, 0, 8000, 'UTF-8'),
                'url'         => substr((string)($_SERVER['REQUEST_URI'] ?? 'cli'), 0, 400),
                'user_id'     => Auth::id(),
                'ip'          => clientIp(),
                'fingerprint' => $fingerprint,
                'created_at'  => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            // اگر خودِ دیتابیس مشکل دارد، دست‌کم روی فایل بنویس
            self::toFile('error', "[$level] $message @ $file:$line");
        }
    }

    /** پشتیبان نوشتن روی فایل وقتی دیتابیس در دسترس نیست */
    private static function toFile(string $kind, string $message): void
    {
        try {
            $dir = App::config('storage.path', APP_ROOT . '/storage') . '/logs';
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            @file_put_contents(
                $dir . '/' . $kind . '-' . date('Y-m') . '.log',
                '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL,
                FILE_APPEND | LOCK_EX
            );
        } catch (Throwable $e) {
            // آخرین لایه — سکوت، تا کاربر صفحه سفید نبیند
        }
    }
}
