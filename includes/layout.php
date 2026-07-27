<?php
/**
 * چیدمان صفحه — نوار بالا، ناوبری پایینی، فوتر.
 * الگوی استفاده:
 *   layout_header('عنوان صفحه', ['back' => 'invoices.php']);
 *   ... محتوا ...
 *   layout_footer();
 */

declare(strict_types=1);

require_once APP_ROOT . '/includes/icons.php';

/**
 * آیتم‌های ناوبری پایین بر اساس نقش. حداکثر ۵ آیتم — بدون منوی
 * همبرگری تودرتو، طبق جهت طراحی.
 */
function nav_items(): array
{
    $role = Auth::role();

    if ($role === Auth::EMPLOYEE) {
        return [
            ['home.php',      'کارها',    'home'],
            ['invoices.php',  'فاکتورها', 'receipt'],
            ['customers.php', 'مشتریان',  'users'],
            ['my-stats.php',  'عملکرد من', 'chart'],
            ['profile.php',   'پروفایل',  'user'],
        ];
    }

    if ($role === Auth::SUPERVISOR) {
        return [
            ['dashboard.php', 'داشبورد',  'chart'],
            ['orders.php',    'سفارش‌ها', 'receipt'],
            ['products.php',  'کالاها',   'box'],
            ['customers.php', 'مشتریان',  'users'],
            ['reports.php',   'گزارش‌ها', 'list'],
        ];
    }

    // ادمین
    return [
        ['dashboard.php', 'داشبورد',  'chart'],
        ['orders.php',    'سفارش‌ها', 'receipt'],
        ['home.php',      'کارها',    'home'],
        ['reports.php',   'گزارش‌ها', 'list'],
        ['admin/',        'مدیریت',   'shield'],
    ];
}

function nav_is_active(string $href): bool
{
    $current = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $dir     = basename(dirname((string)($_SERVER['SCRIPT_NAME'] ?? '')));

    if (str_ends_with($href, '/')) {
        return $dir === trim($href, '/');
    }
    if ($current === $href) {
        return true;
    }

    // زیرصفحه‌ها هم بخش والدشان را فعال نگه می‌دارند
    $groups = [
        'invoices.php' => ['invoice-view.php'],
        'orders.php'   => ['invoice-view.php'],
        'customers.php'=> ['customer-view.php'],
        'home.php'     => ['task.php', 'loading.php'],
        'reports.php'  => ['report-sales.php', 'report-employees.php', 'report-cashflow.php',
                           'report-debt.php', 'report-products.php', 'report-commission.php'],
    ];
    return in_array($current, $groups[$href] ?? [], true);
}

/**
 * @param array $opts back:string|null  actions:string(HTML)  sub:string  narrow:bool  nonav:bool
 */
function layout_header(string $title, array $opts = []): void
{
    $user = Auth::user();
    ?><!doctype html>
<html lang="fa" dir="rtl" data-theme="<?= e(currentTheme()) ?>">
<head>
<meta charset="utf-8">
<title><?= e($title) ?> — <?= e(App::get('company_name', 'سامانه پخش')) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="<?= e(themeColor()) ?>" id="metaThemeColor">
<meta name="color-scheme" content="light dark">
<meta name="format-detection" content="telephone=no">
<!-- توکن CSRF از سشنِ سمت سرور می‌آید و در هیچ storage مرورگر ذخیره نمی‌شود -->
<meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
<meta name="base-path" content="<?= e(rtrim((string)App::config('app.base_path', ''), '/')) ?>">
<link rel="manifest" href="<?= e(url('manifest.php')) ?>">
<link rel="icon" href="<?= e(asset('icons/icon.svg')) ?>" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?= e(asset('icons/icon-192.png')) ?>">
<?= themeBootScript() ?>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>

<div class="net-banner" id="netBanner" role="status" aria-live="polite">
  <?= icon('wifi-off') ?><span id="netBannerText">حالت آفلاین — کارها ذخیره می‌شوند</span>
</div>

<div class="app-shell">

  <header class="topbar">
    <?php if (!empty($opts['back'])): ?>
      <a class="icon-btn" href="<?= e(url($opts['back'])) ?>" data-back aria-label="بازگشت"><?= icon('back') ?></a>
    <?php endif; ?>

    <h1 class="topbar-title">
      <?= e($title) ?>
      <?php if (!empty($opts['sub'])): ?><span class="topbar-sub"><?= e($opts['sub']) ?></span><?php endif; ?>
    </h1>

    <div class="topbar-actions">
      <span class="queue-pill hidden" id="queuePill" title="کارهای ثبت‌نشده در صف">
        <?= icon('sync') ?><span id="queueCount">۰</span>
      </span>
      <?= $opts['actions'] ?? '' ?>
      <button type="button" class="icon-btn theme-toggle" id="themeToggle"
              aria-label="تغییر تم روز و شب" title="تغییر تم روز و شب">
        <span class="sun"><?= icon('sun') ?></span>
        <span class="moon"><?= icon('moon') ?></span>
      </button>
      <?php if (empty($opts['back'])): ?>
        <a class="icon-btn" href="<?= e(url('profile.php')) ?>" aria-label="پروفایل و خروج"><?= icon('user') ?></a>
      <?php endif; ?>
    </div>
  </header>

  <?php if (empty($opts['nonav']) && $user): ?>
  <nav class="bottomnav" aria-label="ناوبری اصلی">
    <?php foreach (nav_items() as [$href, $label, $ico]): ?>
      <a href="<?= e(url($href)) ?>" class="<?= nav_is_active($href) ? 'active' : '' ?>"
         <?= nav_is_active($href) ? 'aria-current="page"' : '' ?>>
        <?= icon($ico) ?><span><?= e($label) ?></span>
      </a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>

  <main class="content<?= !empty($opts['narrow']) ? ' narrow' : '' ?>" id="main">
    <?php foreach (takeFlashes() as $f): ?>
      <div class="alert <?= e($f['type']) ?>">
        <?= icon($f['type'] === 'success' ? 'check' : ($f['type'] === 'error' ? 'alert' : 'info')) ?>
        <div><?= e($f['message']) ?></div>
      </div>
    <?php endforeach; ?>
<?php
}

function layout_footer(array $opts = []): void
{
    ?>
  </main>
</div>

<div class="toast-host" id="toastHost" aria-live="polite"></div>

<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<?php if (App::enabled('feature_offline')): ?>
<script src="<?= e(asset('js/offline.js')) ?>" defer></script>
<?php endif; ?>
<?php foreach (($opts['scripts'] ?? []) as $s): ?>
<script src="<?= e(asset($s)) ?>" defer></script>
<?php endforeach; ?>
<?= $opts['inline'] ?? '' ?>
</body>
</html>
<?php
}

/** کارت خالی استاندارد */
function empty_state(string $message, string $iconName = 'box', string $actionHtml = ''): void
{
    echo '<div class="empty">' . icon($iconName) . '<p>' . e($message) . '</p>' . $actionHtml . '</div>';
}

/** برچسب وضعیت سفارش */
function status_badge(string $status): string
{
    $label = ORDER_STATUS[$status] ?? $status;
    return '<span class="badge ' . e($status) . '">' . e($label) . '</span>';
}
