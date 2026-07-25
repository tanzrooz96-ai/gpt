<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

/**
 * احراز هویت با سشن سمت سرور.
 * توکن CSRF فقط در سشن سرور نگه‌داری می‌شود (نه localStorage/sessionStorage)
 * و از طریق متاتگ صفحه به فرانت داده می‌شود.
 */
function session_boot(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('PAKHSH_SID');
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 14, // ۱۴ روز — مناسب PWA موبایل
        'path'     => (BASE_URL ?: '/'),
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
}

function csrf_token(): string
{
    session_boot();
    return $_SESSION['csrf'];
}

function csrf_check(): bool
{
    session_boot();
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? '');
    return is_string($sent) && $sent !== '' && hash_equals($_SESSION['csrf'], $sent);
}

function current_user(): ?array
{
    session_boot();
    return $_SESSION['user'] ?? null;
}

function is_role(string ...$roles): bool
{
    $u = current_user();
    return $u !== null && in_array($u['role'], $roles, true);
}

/** الزام لاگین برای صفحات HTML — در نبود سشن به login هدایت می‌کند */
function require_login(): array
{
    $u = current_user();
    if ($u === null) {
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }
    return $u;
}

/** الزام نقش برای صفحات HTML */
function require_role(string ...$roles): array
{
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) {
        http_response_code(403);
        page_header('دسترسی غیرمجاز');
        echo '<div class="card glass empty-state"><p>شما به این بخش دسترسی ندارید.</p><a class="btn btn-ghost" href="' . BASE_URL . '/dashboard.php">بازگشت به خانه</a></div>';
        page_footer();
        exit;
    }
    return $u;
}

/** الزام لاگین برای APIها — پاسخ JSON */
function api_require_login(): array
{
    $u = current_user();
    if ($u === null) {
        json_out(['ok' => false, 'error' => 'unauthorized', 'message' => 'وارد نشده‌اید'], 401);
    }
    return $u;
}

function api_require_role(string ...$roles): array
{
    $u = api_require_login();
    if (!in_array($u['role'], $roles, true)) {
        json_out(['ok' => false, 'error' => 'forbidden', 'message' => 'دسترسی غیرمجاز'], 403);
    }
    return $u;
}

/** برای درخواست‌های تغییردهنده (POST/PUT/DELETE) توکن CSRF الزامی است */
function api_require_csrf(): void
{
    if (!csrf_check()) {
        json_out(['ok' => false, 'error' => 'csrf', 'message' => 'نشست منقضی شده؛ صفحه را نوسازی کنید'], 419);
    }
}

function attempt_login(string $username, string $password): bool
{
    session_boot();
    $user = qOne('SELECT * FROM users WHERE username = ?', [$username]);
    $ok = $user && (int) $user['is_active'] === 1 && password_verify($password, $user['password_hash']);

    q('INSERT INTO login_logs (user_id, username, success, ip, user_agent) VALUES (?,?,?,?,?)', [
        $user['id'] ?? null,
        mb_substr($username, 0, 50),
        $ok ? 1 : 0,
        client_ip(),
        mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
    ]);

    if (!$ok) {
        return false;
    }
    session_regenerate_id(true);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    $_SESSION['user'] = [
        'id'        => (int) $user['id'],
        'username'  => $user['username'],
        'full_name' => $user['full_name'],
        'role'      => $user['role'],
    ];
    return true;
}

function do_logout(): void
{
    session_boot();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
