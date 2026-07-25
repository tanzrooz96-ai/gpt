<?php
/** عملکرد کارمند — فقط داده خودش. */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';
require APP_ROOT . '/includes/reports.php';
require APP_ROOT . '/includes/range_filter.php';

Auth::requireCan('report.own');

$uid    = (int)Auth::id();
$rangeK = (string)input('range', 'month');
$range  = Jalali::range($rangeK);

$summary = Reports::salesSummary($range['from'], $range['to'], $uid);
$daily   = Reports::salesByDay($range['from'], $range['to'], $uid);
$filled  = Reports::fillDays($range['from'], $range['to'], $daily);
$byType  = Reports::byTaskType($range['from'], $range['to'], $uid);
$cash    = Reports::cashflowByMethod($range['from'], $range['to'], $uid);

$visits = 0;
foreach ($byType as $t) {
    if (in_array((int)$t['task_type'], [1, 2], true)) { $visits += (int)$t['cnt']; }
}

$chart = [
    'labels' => $filled['labels'],
    'series' => [
        ['name' => 'فروش',    'data' => Reports::seriesFor($filled, 'total'), 'color' => '#F5A623'],
        ['name' => 'دریافتی', 'data' => Reports::seriesFor($filled, 'paid'),  'color' => '#2DD4BF'],
    ],
    'money' => true,
];

layout_header('عملکرد من', ['sub' => $range['label']]);
?>

<?php range_filter($rangeK); ?>

<div class="stat-grid">
  <div class="stat"><div class="stat-label">فاکتور</div>
    <div class="stat-value"><?= faNum($summary['invoices']) ?></div>
    <div class="stat-sub"><?= faNum($visits) ?> ویزیت</div></div>
  <div class="stat gold"><div class="stat-label">جمع فروش</div>
    <div class="stat-value"><?= money($summary['total']) ?><span class="stat-unit">تومان</span></div></div>
  <div class="stat green"><div class="stat-label">جمع دریافتی</div>
    <div class="stat-value"><?= money($summary['paid']) ?><span class="stat-unit">تومان</span></div></div>
  <div class="stat teal"><div class="stat-label">امتیاز</div>
    <div class="stat-value"><?= faNum($summary['points']) ?></div>
    <div class="stat-sub">پورسانت: <?= money(App::commissionFor((int)$summary['points'])) ?> تومان</div></div>
</div>

<div class="card">
  <div class="card-head"><h3>روند کار من</h3></div>
  <div id="chartMine"></div>
</div>

<div class="card">
  <div class="card-head"><h3>دریافتی به تفکیک روش</h3></div>
  <?php foreach (PAYMENT_METHODS as $m => $label): ?>
    <div class="between mb-2">
      <span class="muted"><?= e($label) ?>
        <span class="xsmall faint">(<?= faNum($cash[$m]['cnt']) ?> تراکنش)</span></span>
      <span class="num bold"><?= money($cash[$m]['amount']) ?></span>
    </div>
  <?php endforeach; ?>
</div>

<div class="card">
  <div class="card-head"><h3>کارهای من به تفکیک نوع</h3></div>
  <?php if (!$byType): ?>
    <?php empty_state('در این بازه کاری ثبت نکرده‌اید.', 'list'); ?>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th>نوع کار</th><th>تعداد</th><th>مبلغ</th></tr></thead>
        <tbody>
          <?php foreach ($byType as $t): ?>
            <tr>
              <td class="wrap"><?= e(taskLabel((int)$t['task_type'])) ?></td>
              <td class="num"><?= faNum($t['cnt']) ?></td>
              <td class="num bold"><?= money($t['total']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<script id="rd" type="application/json"<?= nonceAttr() ?>><?= json_encode($chart, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script<?= nonceAttr() ?>>
document.addEventListener('DOMContentLoaded', () => {
  Charts.line('chartMine', JSON.parse(document.getElementById('rd').textContent));
});
</script>

<?php layout_footer(['scripts' => ['js/charts.js']]);
