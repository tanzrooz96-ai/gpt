<?php
/** گزارش فروش دوره‌ای — کل و به تفکیک کارمند. */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';
require APP_ROOT . '/includes/reports.php';
require APP_ROOT . '/includes/range_filter.php';

Auth::requireCan('report.sales');
Auth::requireFeature('feature_reports');

$rangeK = (string)input('range', 'last30');
$range  = Jalali::range($rangeK);
$empId  = inputInt('emp', 0);

$summary = Reports::salesSummary($range['from'], $range['to'], $empId ?: null);
$daily   = Reports::salesByDay($range['from'], $range['to'], $empId ?: null);
$filled  = Reports::fillDays($range['from'], $range['to'], $daily);
$byType  = Reports::byTaskType($range['from'], $range['to'], $empId ?: null);

$employees = DB::all('SELECT id, full_name FROM users WHERE is_active = 1 ORDER BY full_name LIMIT 200');

$chart = [
    'labels' => $filled['labels'],
    'series' => [
        ['name' => 'فروش',    'data' => Reports::seriesFor($filled, 'total'), 'color' => '#F5A623'],
        ['name' => 'دریافتی', 'data' => Reports::seriesFor($filled, 'paid'),  'color' => '#2DD4BF'],
    ],
    'money' => true,
];

$chartCount = [
    'labels' => $filled['labels'],
    'series' => [['name' => 'تعداد فاکتور', 'data' => Reports::seriesFor($filled, 'cnt'), 'color' => '#D4AF37']],
    'money'  => false,
    'height' => 190,
];

layout_header('گزارش فروش', ['back' => 'reports.php', 'sub' => $range['label']]);
?>

<?php range_filter($rangeK, ['emp' => $empId]); ?>

<form class="filters" method="get">
  <input type="hidden" name="range" value="<?= e($rangeK) ?>">
  <div class="field">
    <label for="emp">کارمند</label>
    <select id="emp" name="emp" onchange="this.form.submit()">
      <option value="0">همه کارمندان</option>
      <?php foreach ($employees as $u): ?>
        <option value="<?= (int)$u['id'] ?>" <?= $empId === (int)$u['id'] ? 'selected' : '' ?>>
          <?= e($u['full_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
</form>

<div class="stat-grid">
  <div class="stat">
    <div class="stat-label">تعداد فاکتور</div>
    <div class="stat-value"><?= faNum($summary['invoices']) ?></div>
    <div class="stat-sub"><?= faNum($summary['customers']) ?> مشتری</div>
  </div>
  <div class="stat gold">
    <div class="stat-label">جمع فروش</div>
    <div class="stat-value"><?= money($summary['total']) ?><span class="stat-unit">تومان</span></div>
  </div>
  <div class="stat green">
    <div class="stat-label">جمع دریافتی</div>
    <div class="stat-value"><?= money($summary['paid']) ?><span class="stat-unit">تومان</span></div>
  </div>
  <div class="stat red">
    <div class="stat-label">مانده حساب</div>
    <div class="stat-value"><?= money($summary['balance']) ?><span class="stat-unit">تومان</span></div>
  </div>
  <div class="stat">
    <div class="stat-label">تخفیف</div>
    <div class="stat-value"><?= money($summary['discount']) ?><span class="stat-unit">تومان</span></div>
  </div>
  <div class="stat teal">
    <div class="stat-label">امتیاز</div>
    <div class="stat-value"><?= faNum($summary['points']) ?></div>
    <div class="stat-sub"><?= money(App::commissionFor((int)$summary['points'])) ?> تومان پورسانت</div>
  </div>
</div>

<div class="card">
  <div class="card-head"><h3>روند فروش و دریافتی</h3></div>
  <div id="chartSales"></div>
</div>

<div class="card">
  <div class="card-head"><h3>تعداد فاکتور در روز</h3></div>
  <div id="chartCount"></div>
</div>

<div class="card">
  <div class="card-head"><h3>به تفکیک نوع کار</h3></div>
  <?php if (!$byType): ?>
    <?php empty_state('در این بازه فاکتوری ثبت نشده است.', 'receipt'); ?>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th>نوع کار</th><th>تعداد</th><th>مبلغ</th><th>سهم</th></tr></thead>
        <tbody>
          <?php $grand = max(0.01, (float)$summary['total']); ?>
          <?php foreach ($byType as $t): ?>
            <tr>
              <td class="wrap"><?= e(taskLabel((int)$t['task_type'])) ?></td>
              <td class="num"><?= faNum($t['cnt']) ?></td>
              <td class="num bold"><?= money($t['total']) ?></td>
              <td class="num gold"><?= Jalali::faDigits(number_format((float)$t['total'] / $grand * 100, 1)) ?>٪</td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <div class="card-head"><h3>جدول روزانه</h3></div>
  <?php if (!$daily): ?>
    <?php empty_state('داده‌ای برای این بازه نیست.', 'calendar'); ?>
  <?php else: ?>
    <div class="table-wrap" style="max-height:420px;overflow-y:auto">
      <table class="data">
        <thead><tr><th>تاریخ</th><th>فاکتور</th><th>فروش</th><th>دریافتی</th></tr></thead>
        <tbody>
          <?php foreach (array_reverse($daily) as $d): ?>
            <tr>
              <td><?= e(Jalali::format('l j M', $d['d'])) ?></td>
              <td class="num"><?= faNum($d['cnt']) ?></td>
              <td class="num bold"><?= money($d['total']) ?></td>
              <td class="num green"><?= money($d['paid']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<script id="rd" type="application/json"<?= nonceAttr() ?>><?= json_encode(
    ['sales' => $chart, 'count' => $chartCount], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
) ?></script>
<script<?= nonceAttr() ?>>
document.addEventListener('DOMContentLoaded', () => {
  const d = JSON.parse(document.getElementById('rd').textContent);
  Charts.line('chartSales', d.sales);
  Charts.bar('chartCount', d.count);
});
</script>

<?php layout_footer(['scripts' => ['js/charts.js']]);
