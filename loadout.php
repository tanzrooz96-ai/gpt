<?php
require_once __DIR__ . '/includes/header.php';
$u = require_login();

if (!feature_enabled('feature_work_4')) {
    page_header('غیرفعال', ['back' => 'dashboard.php']);
    echo '<div class="card glass empty-state"><p>این بخش توسط ادمین غیرفعال شده است.</p></div>';
    page_footer();
    exit;
}

page_header(WORK_TYPES[4]['title'], ['back' => 'dashboard.php', 'nav' => 'home']);
?>

<p class="hint mb">مستندسازی بارگیری روزانه‌ی ویزیتور/راننده — بدون کسری از موجودی.</p>

<div id="lo-app">
  <div id="lo-body">
    <div class="card glass empty-state"><p>در حال بارگذاری…</p></div>
  </div>
</div>

<script src="<?= BASE_URL ?>/assets/js/loadout.js?v=1" defer></script>
<?php page_footer(); ?>
