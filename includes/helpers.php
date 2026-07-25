<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/jalali.php';

/** انواع کار — مرجع واحد برای کل سیستم */
const WORK_TYPES = [
    1 => ['title' => 'ویزیت تلفنی',            'icon' => 'phone',    'invoice' => true],
    2 => ['title' => 'ویزیت حضوری',            'icon' => 'walk',     'invoice' => true],
    3 => ['title' => 'تحویل بار به مشتری',      'icon' => 'truck',    'invoice' => true],
    4 => ['title' => 'تحویل بار به افراد شرکت', 'icon' => 'box',      'invoice' => false],
    5 => ['title' => 'فروش در مغازه/انبار',     'icon' => 'store',    'invoice' => true],
    6 => ['title' => 'دریافت بدهی مشتری',       'icon' => 'cash',     'invoice' => true],
    7 => ['title' => 'فروش گرم کالا',           'icon' => 'flame',    'invoice' => true],
    8 => ['title' => 'تحویل فاکتور به مغازه‌دار', 'icon' => 'receipt', 'invoice' => true],
];

const STATUS_FA   = ['pending' => 'در دست بررسی', 'sent' => 'ارسال شد', 'canceled' => 'لغو شد'];
const DELIVERY_FA = ['normal' => 'ارسال معمولی', 'urgent' => 'فوری', 'tomorrow' => 'فردا ارسال شود'];
const METHOD_FA   = ['cash' => 'نقدی', 'card' => 'کارت‌خوان', 'transfer' => 'حواله بانکی'];
const ROLE_FA     = ['admin' => 'ادمین', 'supervisor' => 'سرپرست', 'employee' => 'کارمند'];

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function client_ip(): string
{
    return mb_substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);
}

/** پاسخ JSON و پایان اسکریپت */
function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** بدنه‌ی JSON درخواست */
function json_in(): array
{
    $raw = file_get_contents('php://input');
    $d = json_decode($raw, true);
    return is_array($d) ? $d : [];
}

/* ---------- تنظیمات ---------- */

function settings_all(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (qAll('SELECT skey, svalue FROM settings') as $r) {
            $cache[$r['skey']] = $r['svalue'];
        }
    }
    return $cache;
}

function setting(string $key, $default = null)
{
    return settings_all()[$key] ?? $default;
}

function setting_save(string $key, $value): void
{
    q('INSERT INTO settings (skey, svalue) VALUES (?,?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)', [$key, (string) $value]);
}

function feature_enabled(string $key): bool
{
    return setting($key, '1') === '1';
}

/* ---------- لاگ رویداد ---------- */

function log_event(string $event, string $message, string $level = 'info', ?array $context = null): void
{
    try {
        // بدون وابستگی به auth: در کران/CLI سشنی وجود ندارد
        $uid = (session_status() === PHP_SESSION_ACTIVE) ? ($_SESSION['user']['id'] ?? null) : null;
        q('INSERT INTO event_logs (user_id, level, event, message, context, ip) VALUES (?,?,?,?,?,?)', [
            $uid,
            $level,
            mb_substr($event, 0, 60),
            mb_substr($message, 0, 1000),
            $context ? json_encode($context, JSON_UNESCAPED_UNICODE) : null,
            client_ip(),
        ]);
    } catch (Throwable $e) {
        // لاگ نباید جریان اصلی را بشکند
    }
}

/* ---------- صفحه‌بندی ---------- */

/** پارامترهای صفحه‌بندی از کوئری‌استرینگ: [page, perPage, offset] */
function paginate(int $perPage = 30, int $maxPerPage = 100): array
{
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $pp = (int) ($_GET['per_page'] ?? $perPage);
    $pp = max(5, min($maxPerPage, $pp));
    return [$page, $pp, ($page - 1) * $pp];
}

/** محاسبه‌ی پورسانت از امتیاز طبق تنظیمات (نرخ ثابت یا پله‌ای) */
function commission_for_points(int $points): int
{
    if (setting('commission_mode', 'flat') === 'tiered') {
        $tiers = json_decode(setting('commission_tiers', '[]'), true) ?: [];
        // پله‌ها: [{"from":0,"rate":1000},{"from":500,"rate":1500}] — نرخِ بالاترین پله‌ی رسیده
        usort($tiers, fn($a, $b) => ($a['from'] ?? 0) <=> ($b['from'] ?? 0));
        $rate = 0;
        foreach ($tiers as $t) {
            if ($points >= (int) ($t['from'] ?? 0)) {
                $rate = (int) ($t['rate'] ?? 0);
            }
        }
        return $points * $rate;
    }
    return $points * (int) setting('commission_rate', 0);
}

/** شماره فاکتور از شناسه: «F-000123» */
function invoice_no_for(int $id): string
{
    return 'F-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
}
