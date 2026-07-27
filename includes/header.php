<?php
require_once __DIR__ . '/auth.php';

/**
 * page_header('عنوان', ['nav' => 'home', 'back' => 'dashboard.php', 'fullbleed' => false])
 * nav: کلید آیتم فعال نوار پایین — home | mywork | orders | customers | reports | admin
 * back: اگر ست شود، دکمه‌ی بازگشت در نوار بالا نشان داده می‌شود.
 */
function page_header(string $title, array $opts = []): void
{
    session_boot();
    $u = current_user();
    $nav = $opts['nav'] ?? '';
    $GLOBALS['__nav_active'] = $nav;
    $back = $opts['back'] ?? null;
    $company = h(setting('company_name', 'سیستم پخش'));
    ?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0B1220">
<meta name="csrf-token" content="<?= h(csrf_token()) ?>">
<meta name="base-url" content="<?= h(BASE_URL) ?>">
<title><?= h($title) ?> | <?= $company ?></title>
<script>/* اعمال تم ذخیره‌شده قبل از رندر تا فلش نزند */
(function(){try{if(localStorage.getItem('pakhsh_theme')==='light'){document.documentElement.setAttribute('data-theme','light');}}catch(e){}})();
</script>
<link rel="manifest" href="<?= BASE_URL ?>/manifest.json">
<link rel="icon" href="<?= BASE_URL ?>/assets/icons/icon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?= BASE_URL ?>/assets/icons/icon-192.png">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/app.css?v=2">
<script src="<?= BASE_URL ?>/assets/js/jalali.js?v=2" defer></script>
<script src="<?= BASE_URL ?>/assets/js/idb.js?v=2" defer></script>
<script src="<?= BASE_URL ?>/assets/js/app.js?v=2" defer></script>
</head>
<body>
<?php icon_sprite(); ?>
<div id="offline-badge" class="offline-badge" hidden>
  <svg class="ic"><use href="#i-wifi-off"/></svg> آفلاین — ثبت‌ها در صف ذخیره می‌شوند
</div>
<header class="topbar glass">
  <div class="topbar-side">
  <?php if ($back !== null): ?>
    <a class="icon-btn" href="<?= h(BASE_URL . '/' . $back) ?>" data-back aria-label="بازگشت">
      <svg class="ic"><use href="#i-back"/></svg>
    </a>
  <?php else: ?>
    <span class="brand-dot" aria-hidden="true"></span>
  <?php endif; ?>
  </div>
  <h1 class="topbar-title"><?= h($title) ?></h1>
  <div class="topbar-side topbar-end">
  <?php if ($u): ?>
    <span class="user-chip" title="<?= h(ROLE_FA[$u['role']] ?? '') ?>"><?= h($u['full_name']) ?></span>
    <button class="icon-btn" type="button" data-theme-toggle aria-label="تغییر تم روز/شب">
      <svg class="ic icon-moon"><use href="#i-moon"/></svg>
      <svg class="ic icon-sun"><use href="#i-sun"/></svg>
    </button>
    <a class="icon-btn" href="<?= BASE_URL ?>/logout.php" aria-label="خروج" data-confirm="از حساب خارج می‌شوید؟">
      <svg class="ic"><use href="#i-logout"/></svg>
    </a>
  <?php endif; ?>
  </div>
</header>
<main class="page <?= !empty($opts['fullbleed']) ? 'fullbleed' : '' ?>">
    <?php
}

function page_footer(): void
{
    $u = current_user();
    ?>
</main>
<?php if ($u): ?>
<nav class="bottombar glass" aria-label="ناوبری اصلی">
<?php
    $items = [['home', 'dashboard.php', 'i-home', 'خانه']];
    if ($u['role'] === 'employee') {
        $items[] = ['mywork', 'my-work.php', 'i-list', 'کارهای من'];
        $items[] = ['mypoints', 'my-points.php', 'i-star', 'امتیاز من'];
    } else {
        $items[] = ['orders', 'orders.php', 'i-list', 'سفارش‌ها'];
        $items[] = ['customers', 'customers.php', 'i-users', 'مشتریان'];
        if (feature_enabled('feature_reports')) {
            $items[] = ['reports', 'reports.php', 'i-chart', 'گزارش‌ها'];
        }
    }
    if ($u['role'] === 'admin') {
        $items[] = ['admin', 'admin.php', 'i-cog', 'مدیریت'];
    }
    if ($u['role'] === 'supervisor') {
        $items[] = ['products', 'products.php', 'i-box', 'کالاها'];
    }
    $active = $GLOBALS['__nav_active'] ?? '';
    foreach ($items as [$key, $href, $icon, $label]):
?>
  <a class="bottombar-item <?= $key === $active ? 'active' : '' ?>" href="<?= BASE_URL . '/' . $href ?>">
    <svg class="ic"><use href="#<?= $icon ?>"/></svg>
    <span><?= $label ?></span>
  </a>
<?php endforeach; ?>
</nav>
<?php endif; ?>
<div id="toast-root" aria-live="polite"></div>
<div id="modal-root"></div>
</body>
</html>
    <?php
}

/** اسپرایت آیکون‌های SVG — یک‌بار در ابتدای body تزریق می‌شود */
function icon_sprite(): void
{
    ?>
<svg xmlns="http://www.w3.org/2000/svg" style="display:none" aria-hidden="true">
<symbol id="i-home" viewBox="0 0 24 24"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/></symbol>
<symbol id="i-list" viewBox="0 0 24 24"><path d="M8 6h13M8 12h13M8 18h13"/><circle cx="4" cy="6" r="1.3"/><circle cx="4" cy="12" r="1.3"/><circle cx="4" cy="18" r="1.3"/></symbol>
<symbol id="i-users" viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.7-3.4 3.4-5 6.5-5s5.8 1.6 6.5 5"/><circle cx="17" cy="9" r="2.6"/><path d="M16.5 15.2c2.6.2 4.5 1.6 5 4.3"/></symbol>
<symbol id="i-chart" viewBox="0 0 24 24"><path d="M4 20V10M10 20V4M16 20v-7M21 20H3"/></symbol>
<symbol id="i-cog" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3.2"/><path d="M12 2.8v2.4M12 18.8v2.4M4.2 12H1.8M22.2 12h-2.4M5.4 5.4l1.7 1.7M16.9 16.9l1.7 1.7M18.6 5.4l-1.7 1.7M7.1 16.9l-1.7 1.7"/></symbol>
<symbol id="i-logout" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></symbol>
<symbol id="i-back" viewBox="0 0 24 24"><path d="M9 6l6 6-6 6"/></symbol>
<symbol id="i-phone" viewBox="0 0 24 24"><path d="M5 4h4l2 5-2.5 1.5a12 12 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/></symbol>
<symbol id="i-walk" viewBox="0 0 24 24"><circle cx="13" cy="4.5" r="2"/><path d="M10 21l2.5-6L10 12l1-5 4 1.5 2 3.5M13 15l2.5 6M11 7l-4 2v3.5"/></symbol>
<symbol id="i-truck" viewBox="0 0 24 24"><path d="M1 7h12v9H1zM13 10h5l3 3v3h-8"/><circle cx="6" cy="18.5" r="1.8"/><circle cx="17" cy="18.5" r="1.8"/></symbol>
<symbol id="i-box" viewBox="0 0 24 24"><path d="M12 2 3 6.5v11L12 22l9-4.5v-11zM3 6.5 12 11l9-4.5M12 11v11"/></symbol>
<symbol id="i-store" viewBox="0 0 24 24"><path d="M4 9 5.5 3h13L20 9M4 9h16M4 9v11h16V9M9 20v-6h6v6"/></symbol>
<symbol id="i-cash" viewBox="0 0 24 24"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.8"/><path d="M5.5 9.5v.01M18.5 14.5v.01"/></symbol>
<symbol id="i-flame" viewBox="0 0 24 24"><path d="M12 2s5 4.5 5 9.5a5 5 0 0 1-10 0c0-1.5.5-3 1.5-4.5.5 1.2 1.3 2 2.5 2.5C10.5 6.5 11 4 12 2z"/></symbol>
<symbol id="i-receipt" viewBox="0 0 24 24"><path d="M6 2h12v20l-2-1.5L14 22l-2-1.5L10 22l-2-1.5L6 22zM9 7h6M9 11h6M9 15h4"/></symbol>
<symbol id="i-plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></symbol>
<symbol id="i-search" viewBox="0 0 24 24"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m20 20-4.9-4.9"/></symbol>
<symbol id="i-x" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></symbol>
<symbol id="i-check" viewBox="0 0 24 24"><path d="m4 12.5 5.5 5.5L20 6.5"/></symbol>
<symbol id="i-star" viewBox="0 0 24 24"><path d="m12 2.5 2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.4l-5.9 3.1 1.2-6.5L2.5 9.4l6.6-.9z"/></symbol>
<symbol id="i-eye" viewBox="0 0 24 24"><path d="M2 12s3.5-6.5 10-6.5S22 12 22 12s-3.5 6.5-10 6.5S2 12 2 12z"/><circle cx="12" cy="12" r="2.8"/></symbol>
<symbol id="i-edit" viewBox="0 0 24 24"><path d="M4 20h4L20.5 7.5a2.1 2.1 0 0 0-3-3L5 17zM14.5 6.5l3 3"/></symbol>
<symbol id="i-download" viewBox="0 0 24 24"><path d="M12 3v12M7 10l5 5 5-5M4 21h16"/></symbol>
<symbol id="i-wifi-off" viewBox="0 0 24 24"><path d="M2 8.5A15.5 15.5 0 0 1 12 5c1.9 0 3.7.3 5.4 1M8.5 12.6a8.5 8.5 0 0 1 6.2-1.8M12 18.5v.01M3 3l18 18"/></symbol>
<symbol id="i-refresh" viewBox="0 0 24 24"><path d="M20 11a8 8 0 1 0-1 5M20 5v6h-6"/></symbol>
<symbol id="i-calendar" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 2.5V7M16 2.5V7"/></symbol>
<symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 2 4 5.5V11c0 5 3.2 9 8 11 4.8-2 8-6 8-11V5.5z"/></symbol>
<symbol id="i-alert" viewBox="0 0 24 24"><path d="M12 3 1.8 20.5h20.4zM12 10v4.5M12 17.8v.01"/></symbol>
<symbol id="i-sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2.2M12 19.8V22M2 12h2.2M19.8 12H22M4.9 4.9l1.6 1.6M17.5 17.5l1.6 1.6M19.1 4.9l-1.6 1.6M6.5 17.5l-1.6 1.6"/></symbol>
<symbol id="i-moon" viewBox="0 0 24 24"><path d="M20.5 14.5A8.5 8.5 0 0 1 9.5 3.5a8.5 8.5 0 1 0 11 11z"/></symbol>
</svg>
    <?php
}
