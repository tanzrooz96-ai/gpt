<?php
/**
 * محافظت CSRF — الگوی synchronizer token.
 *
 * توکن فقط در سشنِ سمت سرور نگهداری می‌شود.
 * در هیچ شرایطی داخل localStorage یا sessionStorage نوشته نمی‌شود؛
 * جاوااسکریپت آن را از تگ <meta> همان صفحه می‌خواند که با هر بار
 * بارگذاری صفحه از سرور تازه می‌آید.
 */

declare(strict_types=1);

final class Csrf
{
    private const SESSION_KEY = '_csrf_token';
    public  const FIELD       = '_token';
    private const HEADER      = 'HTTP_X_CSRF_TOKEN';

    public static function token(): string
    {
        if (empty($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::SESSION_KEY];
    }

    /** فیلد مخفی برای فرم‌ها */
    public static function field(): string
    {
        return '<input type="hidden" name="' . self::FIELD . '" value="' . e(self::token()) . '">';
    }

    public static function check(?string $token = null): bool
    {
        $expected = $_SESSION[self::SESSION_KEY] ?? '';
        if ($expected === '') {
            return false;
        }

        if ($token === null) {
            $token = $_POST[self::FIELD]
                ?? (jsonInput()[self::FIELD] ?? null)
                ?? ($_SERVER[self::HEADER] ?? '');
        }

        return is_string($token) && hash_equals($expected, $token);
    }

    /** در صورت نامعتبر بودن، درخواست را قطع می‌کند */
    public static function verify(): void
    {
        if (self::check()) {
            return;
        }

        Audit::log('csrf_failed', 'security', null, [
            'url' => $_SERVER['REQUEST_URI'] ?? '',
        ]);

        $wantsJson = str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
            || str_contains((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')
            || !empty($_SERVER['HTTP_X_REQUESTED_WITH']);

        if ($wantsJson) {
            jsonError('نشست شما منقضی شده است. صفحه را تازه کنید و دوباره تلاش کنید.', 419);
        }

        http_response_code(419);
        exit('<!doctype html><meta charset="utf-8"><div style="font-family:sans-serif;direction:rtl;padding:2rem">'
            . 'نشست شما منقضی شده است. لطفاً صفحه را تازه کنید و دوباره تلاش کنید.</div>');
    }

    /** بعد از ورود/خروج، توکن عوض می‌شود */
    public static function rotate(): void
    {
        unset($_SESSION[self::SESSION_KEY]);
    }
}
