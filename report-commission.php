<?php
/** لیدربرد امتیاز و پورسانت. نرخ تبدیل از تنظیمات ادمین خوانده می‌شود. */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';
require APP_ROOT . '/includes/reports.php';
require APP_ROOT . '/includes/range_filter.php';

Auth::requireCan('report.commission');
Auth::requireFeature('feature_reports');

$rangeK = (string)input('range', 'month');
$range  = Jalali::range($rangeK);
$rows   = Reports::commissionLeaderboard($range['from'], $range['to']);

$maxPoints = $rows ? max(array_map(static fn($r) => (int)$r['points'], $rows)) : 0;
$sumPoints = array_sum(array_map(static fn($r) => (int)$r['points'], $rows));
$sumComm   = array_sum(array_map(static fn($r) => (float)$r['commission'], $rows));

$mode = App::get('commission_mode');

layout_header('لیدربرد پورسانت', ['back' => 'reports.php', 'sub' => $range['label']]);
?>

<?php range_filter($rangeK); ?>

<div class="alert info">
  <?= icon('info') ?>
  <div>
    <?php if ($mode === 'tiered'): ?>
      نرخ پورسانت به‌صورت پله‌ای محاسبه می‌شود.
    <?php else: ?>
      نرخ فعلی: هر امتیاز = <?= toman(App::getFloat('commission_rate')) ?>.
    <?php endif; ?>
    <?php if (Auth::isAdmin()): ?>
      <a href="<?= e(url('admin/settings.php#commission')) ?>">تغییر نرخ</a>
    <?php endif; ?>
  </div>
</div>

<div class="stat-grid">
  <div class="stat teal"><div class="stat-label">جمع امتیاز</div>
    <div class="stat-value"><?= faNum($sumPoints) ?></div></div>
  <div class="stat gold"><div class="stat-label">جمع پورسانت</div>
    <div class="stat-value"><?= money($sumComm) ?><span class="stat-unit">تومان</span></div></div>
</div>

<?php if (!$rows): ?>
  <div class="card"><?php empty_state('در این بازه امتیازی کسب نشده است.', 'star'); ?></div>
<?php else: ?>
  <div class="card">
    <div class="card-head"><h3>رتبه‌بندی امتیاز</h3></div>
    <?php foreach ($rows as $i => $r): ?>
      <div class="rank-row">
        <span class="pos"><?= faNum($i + 1) ?></span>
        <span class="body">
          <span class="nm"><?= e($r['full_name']) ?>
            <span class="faint xsmall">— <?= faNum($r['invoices']) ?> فاکتور</span></span>
          <span class="rank-bar">
            <i style="width:<?= $maxPoints > 0 ? round((int)$r['points'] / $maxPoints * 100, 1) : 0 ?>%"></i>
          </span>
        </span>
        <span class="val"><?= faNum($r['points']) ?> <span class="xsmall faint">امتیاز</span></span>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="card">
    <div class="card-head"><h3>محاسبه پورسانت</h3></div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th>کارمند</th><th>امتیاز</th><th>فروش</th><th>پورسانت</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="wrap"><?= e($r['full_name']) ?></td>
              <td class="num teal"><?= faNum($r['points']) ?></td>
              <td class="num"><?= money($r['total']) ?></td>
              <td class="num bold gold"><?= money($r['commission']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr>
          <th>جمع</th><th class="num"><?= faNum($sumPoints) ?></th><th></th>
          <th class="num gold"><?= money($sumComm) ?></th>
        </tr></tfoot>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php layout_footer();
