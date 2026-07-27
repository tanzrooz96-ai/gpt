<?php
/**
 * سیستم مدیریت تور ویزیت - هسته مرکزی
 * دیتابیس: MySQL / MariaDB (تنظیمات از طریق صفحه install.php ساخته می‌شود)
 */

session_start();
date_default_timezone_set('Asia/Tehran');

define('APP_NAME', 'مدیریت تور ویزیت');
define('DB_CONFIG', __DIR__ . '/config/db.php');

/* اگر هنوز نصب نشده، برو به صفحه نصب */
if (!file_exists(DB_CONFIG) && !defined('INSTALL_MODE')) {
    header('Location: install.php');
    exit;
}

/* ---------------------------------- دیتابیس ---------------------------------- */

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $cfg = require DB_CONFIG;
        $dsn = 'mysql:host=' . $cfg['host'] . ';port=' . ($cfg['port'] ?? 3306)
             . ';dbname=' . $cfg['name'] . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

/* ---------------------------------- ابزارها ---------------------------------- */

function now(): string {
    return date('Y-m-d H:i:s');
}

function esc($s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void {
    header('Location: ' . $url);
    exit;
}

function flash_set(string $type, string $msg): void {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function flash_get(): ?array {
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

/* CSRF */
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function csrf_check(): void {
    if (($_POST['csrf'] ?? '') !== ($_SESSION['csrf'] ?? '-')) {
        http_response_code(403);
        exit('درخواست نامعتبر (CSRF)');
    }
}

/* ---------------------------------- تاریخ شمسی ---------------------------------- */

function gregorian_to_jalali(int $gy, int $gm, int $gd): array {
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

/** نمایش تاریخ‌ساعت شمسی از رشته Y-m-d H:i:s */
function jdate(?string $dt, bool $withTime = true): string {
    if (!$dt) return '—';
    $ts = strtotime($dt);
    if ($ts === false) return '—';
    [$jy, $jm, $jd] = gregorian_to_jalali((int)date('Y', $ts), (int)date('n', $ts), (int)date('j', $ts));
    $out = sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
    if ($withTime) $out .= ' ' . date('H:i', $ts);
    return $out;
}

/* ---------------------------------- احراز هویت ---------------------------------- */

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function is_admin(): bool {
    $u = current_user();
    return $u && $u['role'] === 'admin';
}

function require_login(): void {
    if (!current_user()) {
        redirect('login.php');
    }
}

function require_admin(): void {
    require_login();
    if (!is_admin()) {
        http_response_code(403);
        page_head('دسترسی غیرمجاز');
        echo '<div class="card"><p>شما اجازه دسترسی به این بخش را ندارید.</p><a class="btn" href="index.php">بازگشت</a></div>';
        page_foot();
        exit;
    }
}

function log_activity(string $action, string $details = ''): void {
    $u = current_user();
    $st = db()->prepare('INSERT INTO activity_log (user_id, action, details, created_at) VALUES (?,?,?,?)');
    $st->execute([$u['id'] ?? null, $action, $details, now()]);
}

/** بستن خودکار تورهای بازِ قدیمی‌تر از ۲۴ ساعت */
function close_stale_sessions(): void {
    $cut = date('Y-m-d H:i:s', time() - 24 * 3600);
    $st = db()->prepare('UPDATE tour_sessions SET ended_at = ? WHERE ended_at IS NULL AND started_at < ?');
    $st->execute([now(), $cut]);
}

/* ---------------------------------- قالب صفحات ---------------------------------- */

function page_head(string $title, string $active = ''): void {
    $u = current_user();
    echo '<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>' . esc($title) . ' | ' . APP_NAME . '</title>
<script>
/* اعمال فوری تم قبل از لود CSS تا صفحه فلش نزند */
(function(){var t=null;try{t=localStorage.getItem("theme")}catch(e){}
if(t!=="light"&&t!=="dark")t="auto";
document.documentElement.setAttribute("data-theme",t);})();
</script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/rastikerdar/vazirmatn@v33.003/Vazirmatn-font-face.css">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>';
    if ($u) {
        $links = [];
        if (is_admin()) {
            $links = [
                ['dashboard.php', 'داشبورد', 'dashboard'],
                ['customers.php', 'مشتریان', 'customers'],
                ['tours.php', 'تورها', 'tours'],
                ['reports.php', 'گزارش‌ها', 'reports'],
                ['users.php', 'کاربران', 'users'],
                ['search.php', 'جستجو', 'search'],
            ];
        } else {
            $links = [
                ['tours.php', 'تورها', 'tours'],
                ['search.php', 'جستجو', 'search'],
            ];
        }
        echo '<header class="topbar"><div class="topbar-in">
            <div class="brand">🚚 ' . APP_NAME . '</div>
            <nav class="nav">';
        foreach ($links as $l) {
            $cls = $active === $l[2] ? 'nav-link active' : 'nav-link';
            echo '<a class="' . $cls . '" href="' . $l[0] . '">' . $l[1] . '</a>';
        }
        echo '<a class="nav-link" href="password.php" title="تغییر رمز">🔑 ' . esc($u['name']) . '</a>
              <a class="nav-link logout" href="logout.php">خروج</a>
            </nav>
        </div></header>';
    }
    echo '<button type="button" class="theme-btn" id="theme-btn" onclick="cycleTheme()" title="تغییر تم (خودکار / روز / شب)">🌓</button>';
    echo '<main class="container">';
    $f = flash_get();
    if ($f) {
        echo '<div class="flash flash-' . esc($f['type']) . '">' . esc($f['msg']) . '</div>';
    }
}

function page_foot(): void {
    echo '</main>
<script src="assets/app.js"></script>
</body>
</html>';
}
