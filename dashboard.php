<?php
require_once __DIR__ . '/includes/header.php';
$u = require_login();

$isMgr = in_array($u['role'], ['admin', 'supervisor'], true);
$today = date('Y-m-d');

if ($isMgr) {
    $salesToday = qVal("SELECT COALESCE(SUM(total_amount),0) FROM invoices WHERE status <> 'canceled' AND DATE(created_at) = ?", [$today], 0);
    $invCount   = qVal("SELECT COUNT(*) FROM invoices WHERE DATE(created_at) = ?", [$today], 0);
    $pendCount  = qVal("SELECT COUNT(*) FROM invoices WHERE status = 'pending'", [], 0);
    $cashToday  = qVal("SELECT COALESCE(SUM(amount),0) FROM payments WHERE DATE(created_at) = ?", [$today], 0);
} else {
    $mySales  = qVal("SELECT COALESCE(SUM(total_amount),0) FROM invoices WHERE employee_id = ? AND status <> 'canceled' AND DATE(created_at) = ?", [$u['id'], $today], 0);
    $myCount  = qVal("SELECT COUNT(*) FROM invoices WHERE employee_id = ? AND DATE(created_at) = ?", [$u['id'], $today], 0);
    $myPoints = qVal("SELECT COALESCE(SUM(points_total),0) FROM invoices WHERE employee_id = ? AND status <> 'canceled' AND DATE(created_at) = ?", [$u['id'], $today], 0);
}

page_header('خانه', ['nav' => 'home']);
?>

<p class="meta mb" style="display:flex;align-items:center;gap:6px">
  <svg class="ic" style="width:15px;height:15px"><use href="#i-calendar"/></svg>
  <?= jdate_full(date('Y-m-d H:i:s')) ?>
</p>

<?php if ($isMgr): ?>
<div class="stats-row">
  <div class="stat-card glass">
    <div class="stat-label">فروش امروز</div>
    <div class="stat-value accent-amber money"><?= fa_money($salesToday) ?> <small>تومان</small></div>
  </div>
  <div class="stat-card glass">
    <div class="stat-label">فاکتورهای امروز</div>
    <div class="stat-value money"><?= fa_digits($invCount) ?></div>
  </div>
  <div class="stat-card glass">
    <div class="stat-label">در دست بررسی</div>
    <div class="stat-value accent-teal money"><?= fa_digits($pendCount) ?></div>
    <?php if ($pendCount > 0): ?><a class="stat-sub" href="<?= BASE_URL ?>/orders.php?status=pending">مشاهده ←</a><?php endif; ?>
  </div>
  <div class="stat-card glass">
    <div class="stat-label">دریافتی امروز</div>
    <div class="stat-value accent-gold money"><?= fa_money($cashToday) ?> <small>تومان</small></div>
  </div>
</div>
<?php else: ?>
<div class="stats-row">
  <div class="stat-card glass">
    <div class="stat-label">فروش امروز من</div>
    <div class="stat-value accent-amber money"><?= fa_money($mySales) ?> <small>تومان</small></div>
  </div>
  <div class="stat-card glass">
    <div class="stat-label">ثبت‌های امروز</div>
    <div class="stat-value money"><?= fa_digits($myCount) ?></div>
  </div>
  <div class="stat-card glass">
    <div class="stat-label">امتیاز امروز</div>
    <div class="stat-value accent-gold money"><?= fa_digits($myPoints) ?></div>
  </div>
</div>
<?php endif; ?>

<h2 class="section-title">ثبت کار جدید</h2>
<div class="work-grid">
<?php foreach (WORK_TYPES as $type => $wt): ?>
  <?php if (!feature_enabled('feature_work_' . $type)) continue; ?>
  <?php
    $href = $wt['invoice'] ? 'invoice.php?type=' . $type : 'loadout.php';
    $cool = in_array($type, [4, 6, 8], true);
  ?>
  <a class="work-tile glass <?= $cool ? 'cool' : '' ?>" href="<?= BASE_URL . '/' . $href ?>">
    <svg class="ic"><use href="#i-<?= $wt['icon'] ?>"/></svg>
    <span><?= h($wt['title']) ?></span>
  </a>
<?php endforeach; ?>
</div>

<div id="outbox-note"></div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  if (!window.OfflineQueue) return;
  window.OfflineQueue.count().then(function (n) {
    if (n > 0) {
      var d = document.getElementById('outbox-note');
      d.innerHTML = '<div class="card glass mt" style="display:flex;align-items:center;gap:10px">' +
        '<svg class="ic accent-amber"><use href="#i-refresh"/></svg>' +
        '<div class="grow"><div class="list-title">' + Jalali.faDigits(n) + ' ثبتِ در صف ارسال</div>' +
        '<div class="list-sub">به محض اتصال، خودکار ارسال می‌شوند</div></div>' +
        '<button class="btn btn-sm btn-ghost" onclick="OfflineQueue.sync(true)">ارسال الان</button></div>';
    }
  });
});
</script>

<?php page_footer(); ?>
