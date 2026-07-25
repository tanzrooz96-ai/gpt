<?php
require_once __DIR__ . '/includes/header.php';
$u = require_login();

$type = (int) ($_GET['type'] ?? 0);
if (!isset(WORK_TYPES[$type]) || $type === 4 || !WORK_TYPES[$type]['invoice']) {
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}
if (!feature_enabled('feature_work_' . $type)) {
    page_header('غیرفعال', ['back' => 'dashboard.php']);
    echo '<div class="card glass empty-state"><p>این بخش توسط ادمین غیرفعال شده است.</p></div>';
    page_footer();
    exit;
}

page_header(WORK_TYPES[$type]['title'], ['back' => 'dashboard.php', 'nav' => 'home']);
?>

<div id="inv-app"
     data-work-type="<?= $type ?>"
     data-work-title="<?= h(WORK_TYPES[$type]['title']) ?>">
  <div class="steps" id="inv-steps"></div>
  <div id="inv-body">
    <div class="card glass empty-state"><p>در حال بارگذاری…</p></div>
  </div>
</div>

<script src="<?= BASE_URL ?>/assets/js/invoice.js?v=1" defer></script>
<?php page_footer(); ?>
