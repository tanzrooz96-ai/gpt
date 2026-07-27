<?php
/**
 * توابع کمکی عمومی — خروجی امن، پول، صفحه‌بندی، ورودی.
 */

declare(strict_types=1);

/** خروجی امن HTML — همه‌جا به‌جای echo مستقیم استفاده شود */
function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** JSON امن برای تزریق داخل <script<?= nonceAttr() ?>> */
function jsonAttr($data): string
{
    return htmlspecialchars(
        json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/**
 * ویژگی nonce برای اسکریپت inline.
 * هر <script<?= nonceAttr() ?>> بدون src باید این را داشته باشد، وگرنه CSP اجرایش نمی‌کند:
 *   <script<?= nonceAttr() ?>> ... </script>
 */
function nonceAttr(): string
{
    return defined('APP_NONCE') ? ' nonce="' . e(APP_NONCE) . '"' : '';
}

// ---------------------------------------------------------------------
// تم روز/شب
// ---------------------------------------------------------------------

/**
 * تم انتخاب‌شده کاربر از روی کوکی.
 * چون سمت سرور خوانده می‌شود، صفحه از همان اولین رنگِ درست رندر می‌شود و
 * پرشِ تم (flash) رخ نمی‌دهد.
 *
 * @return string 'light' | 'dark' | 'auto'
 */
function currentTheme(): string
{
    $t = $_COOKIE['theme'] ?? '';
    return in_array($t, ['light', 'dark'], true) ? $t : 'auto';
}

/** رنگ نوار وضعیت مرورگر متناسب با تم */
function themeColor(): string
{
    return currentTheme() === 'light' ? '#F5F1E9' : '#0B1220';
}

/**
 * اسکریپت کوچکی که در <head> اجرا می‌شود.
 * وقتی کاربر تمی انتخاب نکرده (حالت auto)، تمِ سیستم‌عاملش را پیش از
 * رنگ‌آمیزی صفحه اعمال می‌کند تا چشمک نزند.
 */
function themeBootScript(): string
{
    return '<script' . nonceAttr() . '>(function(){var r=document.documentElement;'
        . 'if(r.dataset.theme==="auto"){try{r.dataset.theme='
        . 'window.matchMedia("(prefers-color-scheme: light)").matches?"light":"dark";'
        . 'r.dataset.themeAuto="1";}catch(e){r.dataset.theme="dark";}}})();</script>';
}

/** آدرس مطلق نسبت به ریشه نصب (base_path را رعایت می‌کند) */
function url(string $path = ''): string
{
    $base = rtrim(App::config('app.base_path', ''), '/');
    return $base . '/' . ltrim($path, '/');
}

/** آدرس دارایی با نسخه، تا کش مرورگر بعد از تغییر فایل تازه شود */
function asset(string $path): string
{
    $full = APP_ROOT . '/assets/' . ltrim($path, '/');
    $v    = is_file($full) ? (string)filemtime($full) : APP_VERSION;
    return url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

function redirect(string $path): void
{
    header('Location: ' . (str_starts_with($path, 'http') ? $path : url($path)));
    exit;
}

// ---------------------------------------------------------------------
// پول و عدد
// ---------------------------------------------------------------------

/** ۱٬۲۵۰٬۰۰۰ — با ارقام فارسی و جداکننده هزارگان */
function money($amount, bool $faDigits = true): string
{
    $n = (float)$amount;
    // مبالغ تومانی عملاً صحیح‌اند؛ اعشار فقط وقتی واقعاً وجود دارد نمایش داده می‌شود
    $s = (abs($n - round($n)) < 0.005)
        ? number_format($n, 0, '.', '٬')
        : number_format($n, 2, '٫', '٬');
    return $faDigits ? Jalali::faDigits($s) : $s;
}

/** ۱٬۲۵۰٬۰۰۰ تومان */
function toman($amount): string
{
    return money($amount) . ' تومان';
}

function faNum($n): string
{
    return Jalali::faDigits(number_format((float)$n, 0, '.', '٬'));
}

/**
 * خواندن عدد از ورودی کاربر: ارقام فارسی، جداکننده هزارگان و فاصله را تحمل می‌کند.
 */
function parseNumber($value): float
{
    if (is_numeric($value)) {
        return (float)$value;
    }
    $s = Jalali::enDigits(trim((string)$value));
    $s = str_replace(['٬', ',', '،', ' ', "\xE2\x80\x8C"], '', $s);
    $s = str_replace('٫', '.', $s);
    return is_numeric($s) ? (float)$s : 0.0;
}

/** مقایسه امن مبالغ اعشاری (اختلاف کمتر از یک ریال = برابر) */
function moneyEquals($a, $b): bool
{
    return abs((float)$a - (float)$b) < 0.005;
}

function moneyRound($a): float
{
    return round((float)$a, 2);
}

// ---------------------------------------------------------------------
// ورودی
// ---------------------------------------------------------------------

function input(string $key, $default = null)
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function inputInt(string $key, int $default = 0): int
{
    $v = input($key);
    if ($v === null || $v === '') {
        return $default;
    }
    return (int)Jalali::enDigits((string)$v);
}

/** بدنه JSON درخواست */
function jsonInput(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $raw  = file_get_contents('php://input') ?: '';
    $data = json_decode($raw, true);
    return $cache = (is_array($data) ? $data : []);
}

function isPost(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function clientIp(): string
{
    // فقط REMOTE_ADDR قابل اعتماد است؛ هدرهای پراکسی جعل‌شدنی‌اند.
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function userAgent(): string
{
    return substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
}

// ---------------------------------------------------------------------
// صفحه‌بندی — هیچ لیستی بدون LIMIT خوانده نمی‌شود
// ---------------------------------------------------------------------

/**
 * @return array{page:int, perPage:int, offset:int}
 */
function paginate(int $perPage = 25, int $maxPerPage = 100): array
{
    $page    = max(1, inputInt('page', 1));
    $perPage = max(1, min($maxPerPage, inputInt('per_page', $perPage)));
    return [
        'page'    => $page,
        'perPage' => $perPage,
        'offset'  => ($page - 1) * $perPage,
    ];
}

/** لینک صفحه فعلی با تغییر چند پارامتر */
function pageUrl(array $overrides = []): string
{
    $q = array_merge($_GET, $overrides);
    foreach ($q as $k => $v) {
        if ($v === null || $v === '') {
            unset($q[$k]);
        }
    }
    $path = strtok((string)($_SERVER['REQUEST_URI'] ?? ''), '?');
    return $path . ($q ? ('?' . http_build_query($q)) : '');
}

/** نوار صفحه‌بندی */
function renderPagination(int $total, int $page, int $perPage): string
{
    $pages = (int)ceil($total / max(1, $perPage));
    if ($pages <= 1) {
        return '';
    }

    $html = '<nav class="pager" aria-label="صفحه‌بندی"><ul>';
    if ($page > 1) {
        $html .= '<li><a href="' . e(pageUrl(['page' => $page - 1])) . '" rel="prev">قبلی</a></li>';
    }

    $from = max(1, $page - 2);
    $to   = min($pages, $page + 2);
    if ($from > 1) {
        $html .= '<li><a href="' . e(pageUrl(['page' => 1])) . '">' . Jalali::faDigits('1') . '</a></li>';
        if ($from > 2) {
            $html .= '<li class="gap">…</li>';
        }
    }
    for ($i = $from; $i <= $to; $i++) {
        $html .= $i === $page
            ? '<li><span class="current" aria-current="page">' . Jalali::faDigits((string)$i) . '</span></li>'
            : '<li><a href="' . e(pageUrl(['page' => $i])) . '">' . Jalali::faDigits((string)$i) . '</a></li>';
    }
    if ($to < $pages) {
        if ($to < $pages - 1) {
            $html .= '<li class="gap">…</li>';
        }
        $html .= '<li><a href="' . e(pageUrl(['page' => $pages])) . '">' . Jalali::faDigits((string)$pages) . '</a></li>';
    }

    if ($page < $pages) {
        $html .= '<li><a href="' . e(pageUrl(['page' => $page + 1])) . '" rel="next">بعدی</a></li>';
    }
    $html .= '</ul><span class="pager-info">' . Jalali::faDigits((string)$total) . ' رکورد</span></nav>';

    return $html;
}

// ---------------------------------------------------------------------
// پیام‌های موقت (flash)
// ---------------------------------------------------------------------

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function takeFlashes(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

// ---------------------------------------------------------------------
// پاسخ JSON
// ---------------------------------------------------------------------

function jsonResponse($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function jsonError(string $message, int $status = 400, array $extra = []): void
{
    jsonResponse(array_merge(['ok' => false, 'error' => $message], $extra), $status);
}

function jsonOk(array $data = []): void
{
    jsonResponse(array_merge(['ok' => true], $data));
}

// ---------------------------------------------------------------------
// انواع کار
// ---------------------------------------------------------------------

const TASK_TYPES = [
    1 => ['label' => 'ویزیت تلفنی',              'icon' => 'phone',    'invoice' => true],
    2 => ['label' => 'ویزیت حضوری',              'icon' => 'user',     'invoice' => true],
    3 => ['label' => 'تحویل بار به مشتری',       'icon' => 'truck',    'invoice' => true],
    4 => ['label' => 'تحویل بار به افراد شرکت',  'icon' => 'box',      'invoice' => false],
    5 => ['label' => 'فروش در مغازه/انبار',      'icon' => 'store',    'invoice' => true],
    6 => ['label' => 'دریافت پول بابت بدهی',     'icon' => 'wallet',   'invoice' => true],
    7 => ['label' => 'فروش گرم کالا',            'icon' => 'fire',     'invoice' => true],
    8 => ['label' => 'تحویل فاکتور به مغازه‌دار', 'icon' => 'receipt',  'invoice' => true],
];

function taskLabel(int $type): string
{
    return TASK_TYPES[$type]['label'] ?? 'نامشخص';
}

/** انواع کاری که فقط دریافت پول هستند و قلم کالا ندارند */
function taskIsPaymentOnly(int $type): bool
{
    return $type === 6;
}

const ORDER_STATUS = [
    'pending'   => 'در دست بررسی',
    'shipped'   => 'ارسال شد',
    'cancelled' => 'لغو شد',
];

const DELIVERY_TYPES = [
    'normal'   => 'ارسال معمولی',
    'urgent'   => 'فوری',
    'tomorrow' => 'فردا ارسال شود',
];

const PAYMENT_METHODS = [
    'cash'     => 'نقدی',
    'pos'      => 'کارت‌خوان',
    'transfer' => 'حواله بانکی',
];
