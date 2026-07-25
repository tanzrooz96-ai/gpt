<?php
/**
 * احراز هویت و کنترل دسترسی نقش‌محور.
 *
 * سه نقش:
 *   admin      — دسترسی کامل
 *   supervisor — عمدتاً مشاهده‌گر؛ تغییر وضعیت سفارش، مدیریت کالا
 *   employee   — انجام ۸ نوع کار؛ فقط داده خودش را می‌بیند
 */

declare(strict_types=1);

final class Auth
{
    public const ADMIN      = 'admin';
    public const SUPERVISOR = 'supervisor';
    public const EMPLOYEE   = 'employee';

    public const ROLE_LABELS = [
        self::ADMIN      => 'مدیر سیستم',
        self::SUPERVISOR => 'سرپرست',
        self::EMPLOYEE   => 'کارمند',
    ];

    /**
     * ماتریس دسترسی. هر توانایی صریحاً به نقش‌ها نسبت داده می‌شود تا
     * اضافه‌کردن قابلیت جدید یعنی یک سطر اینجا، نه if پراکنده در کل کد.
     */
    private const ABILITIES = [
        // کار روزانه
        'task.perform'          => [self::ADMIN, self::EMPLOYEE],
        'invoice.create'        => [self::ADMIN, self::EMPLOYEE],
        'invoice.view.own'      => [self::ADMIN, self::SUPERVISOR, self::EMPLOYEE],
        'invoice.view.all'      => [self::ADMIN, self::SUPERVISOR],
        'invoice.status.change' => [self::ADMIN, self::SUPERVISOR],
        'invoice.approve'       => [self::ADMIN, self::SUPERVISOR],
        'loading.create'        => [self::ADMIN, self::EMPLOYEE],
        'loading.view.all'      => [self::ADMIN, self::SUPERVISOR],

        // مشتری و کالا
        'customer.create'       => [self::ADMIN, self::SUPERVISOR, self::EMPLOYEE],
        'customer.view.all'     => [self::ADMIN, self::SUPERVISOR],
        'customer.edit'         => [self::ADMIN, self::SUPERVISOR],
        'product.view'          => [self::ADMIN, self::SUPERVISOR, self::EMPLOYEE],
        'product.manage'        => [self::ADMIN, self::SUPERVISOR],

        // گزارش
        'report.sales'          => [self::ADMIN, self::SUPERVISOR],
        'report.employees'      => [self::ADMIN, self::SUPERVISOR],
        'report.cashflow'       => [self::ADMIN, self::SUPERVISOR],
        'report.debt'           => [self::ADMIN, self::SUPERVISOR],
        'report.commission'     => [self::ADMIN, self::SUPERVISOR],
        'report.own'            => [self::ADMIN, self::SUPERVISOR, self::EMPLOYEE],

        // پنل ادمین
        'admin.access'          => [self::ADMIN],
        'admin.users'           => [self::ADMIN],
        'admin.logs'            => [self::ADMIN],
        'admin.settings'        => [self::ADMIN],
        'admin.backup'          => [self::ADMIN],
    ];

    private static ?array $user = null;
    private static bool $loaded = false;

    // -----------------------------------------------------------------
    // سشن
    // -----------------------------------------------------------------

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $secure = (bool)App::config('security.cookie_secure', true);
        // اگر سایت روی http باز شده، کوکی secure اصلاً ارسال نمی‌شود و
        // کاربر نمی‌تواند وارد شود؛ پس فقط وقتی واقعاً https است اعمالش کن.
        $isHttps = (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off')
            || (int)($_SERVER['SERVER_PORT'] ?? 80) === 443
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        session_name((string)App::config('security.session_name', 'PAKHSHSESS'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => rtrim((string)App::config('app.base_path', ''), '/') . '/',
            'httponly' => true,
            'secure'   => $secure && $isHttps,
            'samesite' => 'Lax',
        ]);
        session_start();

        self::enforceIdleTimeout();
    }

    private static function enforceIdleTimeout(): void
    {
        if (empty($_SESSION['user_id'])) {
            return;
        }
        $limit = max(5, (int)App::config('security.session_lifetime', 480)) * 60;
        $last  = (int)($_SESSION['last_activity'] ?? 0);

        if ($last > 0 && (time() - $last) > $limit) {
            self::logout('timeout');
            return;
        }
        $_SESSION['last_activity'] = time();
    }

    // -----------------------------------------------------------------
    // ورود و خروج
    // -----------------------------------------------------------------

    /** @return array{ok:bool, error?:string} */
    public static function attempt(string $username, string $password): array
    {
        $username = trim($username);

        if ($username === '' || $password === '') {
            Audit::loginAttempt($username, false, null, 'empty');
            return ['ok' => false, 'error' => 'نام کاربری و رمز عبور را وارد کنید.'];
        }

        // قفل موقت بعد از چند تلاش ناموفق پیاپی
        $maxAttempts = (int)App::config('security.max_login_attempts', 8);
        $lockMinutes = (int)App::config('security.lockout_minutes', 15);
        $recentFails = (int)DB::scalar(
            'SELECT COUNT(*) FROM login_log
             WHERE username = ? AND success = 0 AND created_at > (NOW() - INTERVAL ? MINUTE)',
            [$username, $lockMinutes]
        );
        if ($recentFails >= $maxAttempts) {
            Audit::loginAttempt($username, false, null, 'locked');
            return [
                'ok'    => false,
                'error' => 'به دلیل تلاش‌های ناموفق، ورود موقتاً قفل شده است. ' .
                           Jalali::faDigits((string)$lockMinutes) . ' دقیقه دیگر تلاش کنید.',
            ];
        }

        $user = DB::one(
            'SELECT id, username, password_hash, full_name, role, is_active, must_change_pw
             FROM users WHERE username = ? LIMIT 1',
            [$username]
        );

        // همیشه یک hash تأیید می‌شود تا زمان پاسخ، وجود/نبود کاربر را لو ندهد
        $hash = $user['password_hash'] ?? '$2y$12$usesomesillystringforsalt0000000000000000000000000000000000';
        $ok   = password_verify($password, $hash);

        if (!$user || !$ok) {
            Audit::loginAttempt($username, false, $user['id'] ?? null, $user ? 'bad_password' : 'no_user');
            return ['ok' => false, 'error' => 'نام کاربری یا رمز عبور اشتباه است.'];
        }

        if ((int)$user['is_active'] !== 1) {
            Audit::loginAttempt($username, false, (int)$user['id'], 'inactive');
            return ['ok' => false, 'error' => 'حساب کاربری شما غیرفعال است. با مدیر سیستم تماس بگیرید.'];
        }

        // ارتقای خودکار hash اگر الگوریتم پیش‌فرض PHP عوض شده باشد
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            DB::update('users', [
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'updated_at'    => date('Y-m-d H:i:s'),
            ], 'id = ?', [(int)$user['id']]);
        }

        // جلوگیری از session fixation
        session_regenerate_id(true);
        Csrf::rotate();

        $_SESSION['user_id']       = (int)$user['id'];
        $_SESSION['role']          = $user['role'];
        $_SESSION['full_name']     = $user['full_name'];
        $_SESSION['username']      = $user['username'];
        $_SESSION['last_activity'] = time();

        self::$user   = null;
        self::$loaded = false;

        DB::update('users', ['last_login_at' => date('Y-m-d H:i:s')], 'id = ?', [(int)$user['id']]);
        Audit::loginAttempt($username, true, (int)$user['id']);
        Audit::log('login', 'user', (int)$user['id']);

        return ['ok' => true];
    }

    public static function logout(string $reason = 'manual'): void
    {
        if (!empty($_SESSION['user_id'])) {
            Audit::log('logout', 'user', (int)$_SESSION['user_id'], ['reason' => $reason]);
        }

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $p['path'],
                'domain'   => $p['domain'],
                'secure'   => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => 'Lax',
            ]);
        }
        session_destroy();

        self::$user   = null;
        self::$loaded = true;
    }

    // -----------------------------------------------------------------
    // کاربر جاری
    // -----------------------------------------------------------------

    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;

        $id = (int)($_SESSION['user_id'] ?? 0);
        if ($id <= 0) {
            return self::$user = null;
        }

        try {
            $u = DB::one(
                'SELECT id, username, full_name, role, phone, is_active, must_change_pw, last_login_at
                 FROM users WHERE id = ? LIMIT 1',
                [$id]
            );
        } catch (Throwable $e) {
            return self::$user = null;
        }

        // اگر ادمین وسط کار حساب را غیرفعال کرد، سشن همان لحظه بی‌اعتبار شود
        if (!$u || (int)$u['is_active'] !== 1) {
            self::logout('deactivated');
            return self::$user = null;
        }

        $u['id'] = (int)$u['id'];
        return self::$user = $u;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u['id'] ?? null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function role(): ?string
    {
        $u = self::user();
        return $u['role'] ?? null;
    }

    public static function isAdmin(): bool
    {
        return self::role() === self::ADMIN;
    }

    public static function isSupervisor(): bool
    {
        return self::role() === self::SUPERVISOR;
    }

    public static function isEmployee(): bool
    {
        return self::role() === self::EMPLOYEE;
    }

    public static function roleLabel(): string
    {
        return self::ROLE_LABELS[self::role()] ?? '';
    }

    // -----------------------------------------------------------------
    // مجوزها
    // -----------------------------------------------------------------

    public static function can(string $ability): bool
    {
        $role = self::role();
        if ($role === null) {
            return false;
        }
        return in_array($role, self::ABILITIES[$ability] ?? [], true);
    }

    /** ورود اجباری — کاربر مهمان به صفحه ورود می‌رود */
    public static function requireLogin(): void
    {
        if (self::check()) {
            return;
        }

        if (self::wantsJson()) {
            jsonError('برای ادامه باید وارد شوید.', 401, ['auth' => false]);
        }

        $to = $_SERVER['REQUEST_URI'] ?? '';
        redirect('login.php' . ($to ? ('?next=' . urlencode($to)) : ''));
    }

    /** مجوز اجباری */
    public static function requireCan(string $ability): void
    {
        self::requireLogin();
        if (self::can($ability)) {
            return;
        }

        Audit::log('access_denied', 'ability', $ability, ['url' => $_SERVER['REQUEST_URI'] ?? '']);

        if (self::wantsJson()) {
            jsonError('شما به این بخش دسترسی ندارید.', 403);
        }

        http_response_code(403);
        require APP_ROOT . '/pages/_403.php';
        exit;
    }

    /** بخشی که ادمین خاموشش کرده */
    public static function requireFeature(string $feature): void
    {
        if (App::featureOn($feature)) {
            return;
        }
        if (self::wantsJson()) {
            jsonError('این بخش توسط مدیر سیستم غیرفعال شده است.', 403);
        }
        http_response_code(403);
        require APP_ROOT . '/pages/_disabled.php';
        exit;
    }

    /**
     * کارمند فقط داده خودش را می‌بیند.
     * خروجی: [شرط SQL, پارامترها] که به WHERE اضافه می‌شود.
     */
    public static function ownershipFilter(string $column = 'employee_id'): array
    {
        if (self::can('invoice.view.all')) {
            return ['1', []];
        }
        return [$column . ' = ?', [self::id()]];
    }

    public static function wantsJson(): bool
    {
        return str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
            || str_contains((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')
            || !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
            || str_contains((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/api/');
    }
}
