<?php
/** مقایسه کارمندها — فروش، تعداد ویزیت، امتیاز. */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';
require APP_ROOT . '/includes/reports.php';
require APP_ROOT . '/includes/range_filter.php';

Auth::requireCan('report.employees');
Auth::requireFeature('feature_reports');

$rangeK = (string)input('range', 'last30');
$range  = Jalali::range($rangeK);
$rows   = Reports::employeeComparison($range['from'], $range['to']);

$maxTotal  = $rows ? max(array_map(static fn($r) => (float)$r['total'], $rows)) : 0;
$sumTotal  = array_sum(array_map(static fn($r) => (float)$r['total'], $rows));
$sumVisits = array_sum(array_map(static fn($r) => (int)$r['visits'], $rows));

$chart = [
    'labels' => array_map(static fn($r) => $r['full_name'], $rows),
    'series' => [
        ['name' => 'فروش',    'data' => array_map(static fn($r) => (float)$r['total'], $rows), 'color' => '#F5A623'],
        ['name' => 'دریافتی', 'data' => array_map(static fn($r) => (float)$r['paid'],  $rows), 'color' => '#2DD4BF'],
    ],
    'money' => true,
];

layout_header('مقایسه کارمندها', ['back' => 'reports.php', 'sub' => $range['label']]);
?>

<?php range_filter($rangeK); ?>

<div class="stat-grid">
  <div class="stat"><div class="stat-label">کارمند فعال</div>
    <div class="stat-value"><?= faNum(count($rows)) ?></div></div>
  <div class="stat gold"><div class="stat-label">جمع فروش</div>
    <div class="stat-value"><?= money($sumTotal) ?><span class="stat-unit">تومان</span></div></div>
  <div class="stat teal"><div class="stat-label">جمع ویزیت</div>
    <div class="stat-value"><?= faNum($sumVisits) ?></div></div>
</div>

<?php if (!$rows): ?>
  <div class="card"><?php empty_state('در این بازه فاکتوری ثبت نشده است.', 'users'); ?></div>
<?php else: ?>

<div class="card">
  <div class="card-head"><h3>فروش هر کارمند</h3></div>
  <div id="chartEmp"></div>
</div>

<div class="card">
  <div class="card-head"><h3>رتبه‌بندی</h3></div>
  <?php foreach ($rows as $i => $r): ?>
    <div class="rank-row">
      <span class="pos"><?= faNum($i + 1) ?></span>
      <span class="body">
        <span class="nm"><?= e($r['full_name']) ?>
          <span class="faint xsmall">— <?= e(Auth::ROLE_LABELS[$r['role']] ?? '') ?></span></span>
        <span class="rank-bar">
          <i style="width:<?= $maxTotal > 0 ? round((float)$r['total'] / $maxTotal * 100, 1) : 0 ?>%"></i>
        </span>
      </span>
      <span class="val"><?= money($r['total']) ?></span>
    </div>
  <?php endforeach; ?>
</div>

<div class="card">
  <div class="card-head"><h3>جدول کامل</h3></div>
  <div class="table-wrap">
    <table class="data">
      <thead><tr>
        <th>کارمند</th><th>فاکتور</th><th>ویزیت</th><th>فروش</th>
        <th>دریافتی</th><th>مانده</th><th>امتیاز</th><th>پورسانت</th>
      </tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td class="wrap"><?= e($r['full_name']) ?></td>
            <td class="num"><?= faNum($r['invoices']) ?></td>
            <td class="num"><?= faNum($r['visits']) ?></td>
            <td class="num bold"><?= money($r['total']) ?></td>
            <td class="num green"><?= money($r['paid']) ?></td>
            <td class="num <?= (float)$r['balance'] > 0 ? 'red' : '' ?>"><?= money($r['balance']) ?></td>
            <td class="num teal"><?= faNum($r['points']) ?></td>
            <td class="num gold"><?= money(App::commissionFor((int)$r['points'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script id="rd" type="application/json"<?= nonceAttr() ?>><?= json_encode($chart, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script<?= nonceAttr() ?>>
document.addEventListener('DOMContentLoaded', () => {
  Charts.bar('chartEmp', JSON.parse(document.getElementById('rd').textContent));
});
</script>
<?php endif; ?>

<?php layout_footer(['scripts' => ['js/charts.js']]);
