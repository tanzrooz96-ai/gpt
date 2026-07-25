<?php
require_once __DIR__ . '/includes/header.php';
$u = require_login();

$period = in_array($_GET['p'] ?? '', ['today', 'week', 'month'], true) ? $_GET['p'] : 'month';
[$from, $to] = jrange($period);

$row = qOne("SELECT COALESCE(SUM(points_total),0) AS pts, COALESCE(SUM(total_amount),0) AS sales, COUNT(*) AS cnt
             FROM invoices
             WHERE employee_id = ? AND status <> 'canceled' AND DATE(created_at) BETWEEN ? AND ?",
            [$u['id'], $from, $to]);
$pts = (int) $row['pts'];
$commission = commission_for_points($pts);

// امتیاز به تفکیک کالا در بازه
$byProduct = qAll("SELECT ii.product_name, SUM(ii.qty) AS qty, SUM(ii.points) AS pts
                   FROM invoice_items ii
                   JOIN invoices i ON i.id = ii.invoice_id
                   WHERE i.employee_id = ? AND i.status <> 'canceled' AND DATE(i.created_at) BETWEEN ? AND ?
                   GROUP BY ii.product_name ORDER BY pts DESC LIMIT 20",
                  [$u['id'], $from, $to]);

page_header('امتیاز و پورسانت من', ['nav' => 'mypoints']);
?>

<div class="seg mb">
  <a class="<?= $period === 'today' ? 'on' : '' ?>" href="?p=today">امروز</a>
  <a class="<?= $period === 'week' ? 'on' : '' ?>" href="?p=week">این هفته</a>
  <a class="<?= $period === 'month' ? 'on' : '' ?>" href="?p=month">این ماه</a>
</div>

<div class="stats-row">
  <div class="stat-card glass">
    <div class="stat-label">امتیاز کسب‌شده</div>
    <div class="stat-value accent-gold num"><?= fa_digits($pts) ?></div>
  </div>
  <div class="stat-card glass">
    <div class="stat-label">پورسانت تقریبی</div>
    <div class="stat-value accent-amber num"><?= fa_money($commission) ?> <small>تومان</small></div>
  </div>
  <div class="stat-card glass">
    <div class="stat-label">فروش</div>
    <div class="stat-value num"><?= fa_money($row['sales']) ?> <small>تومان</small></div>
    <div class="stat-sub num"><?= fa_digits($row['cnt']) ?> ثبت</div>
  </div>
</div>

<?php if ($byProduct): ?>
<h2 class="section-title">امتیاز به تفکیک کالا</h2>
<div class="table-wrap glass">
<table class="tbl">
  <thead><tr><th>کالا</th><th>تعداد</th><th>امتیاز</th></tr></thead>
  <tbody>
  <?php foreach ($byProduct as $p): ?>
    <tr>
      <td><?= h($p['product_name']) ?></td>
      <td class="num"><?= fa_digits($p['qty']) ?></td>
      <td class="num accent-gold"><?= fa_digits($p['pts']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php else: ?>
<div class="card glass empty-state"><p>در این بازه فروشی ثبت نشده است.</p></div>
<?php endif; ?>

<p class="meta mt center">پورسانت بر اساس نرخ تنظیم‌شده توسط ادمین محاسبه می‌شود و قطعی نیست.</p>

<?php page_footer(); ?>
