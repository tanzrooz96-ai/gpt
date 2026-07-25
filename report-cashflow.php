<?php
/** جریان نقدینگی — نقدی / کارت‌خوان / حواله به تفکیک. */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';
require APP_ROOT . '/includes/reports.php';
require APP_ROOT . '/includes/range_filter.php';

Auth::requireCan('report.cashflow');
Auth::requireFeature('feature_reports');

$rangeK = (string)input('range', 'last30');
$range  = Jalali::range($rangeK);

$byMethod = Reports::cashflowByMethod($range['from'], $range['to']);
$byDayRaw = Reports::cashflowByDay($range['from'], $range['to']);

$totalCash = array_sum(array_map(static fn($m) => $m['amount'], $byMethod));

// بازچینش داده روزانه به سه سری جدا
$perDay = [];
foreach ($byDayRaw as $r) {
    $perDay[$r['d']][$r['method']] = (float)$r['amount'];
}

$labels = [];
$series = ['cash' => [], 'pos' => [], 'transfer' => []];
$start  = strtotime($range['from']);
$end    = strtotime($range['to']);
for ($t = $start, $n = 0; $t < $end && $n < 366; $t += 86400, $n++) {
    $d = date('Y-m-d', $t);
    $labels[] = Jalali::format('j/n', $t);
    foreach ($series as $m => $_) {
        $series[$m][] = $perDay[$d][$m] ?? 0;
    }
}

$colors = ['cash' => '#22C55E', 'pos' => '#2DD4BF', 'transfer' => '#D4AF37'];

$chartDay = [
    'labels' => $labels,
    'series' => array_map(
        static fn($m) => ['name' => PAYMENT_METHODS[$m], 'data' => $series[$m], 'color' => $colors[$m]],
        array_keys($series)
    ),
    'money' => true,
];

$chartPie = [
    'items' => array_map(
        static fn($m) => ['label' => PAYMENT_METHODS[$m], 'value' => $byMethod[$m]['amount'], 'color' => $colors[$m]],
        array_keys(PAYMENT_METHODS)
    ),
    'money' => true,
    'centerLabel' => 'کل دریافتی',
];

layout_header('جریان نقدینگی', ['back' => 'reports.php', 'sub' => $range['label']]);
?>

<?php range_filter($rangeK); ?>

<div class="stat-grid">
  <div class="stat gold"><div class="stat-label">کل دریافتی</div>
    <div class="stat-value"><?= money($totalCash) ?><span class="stat-unit">تومان</span></div></div>
  <?php foreach (PAYMENT_METHODS as $m => $label): ?>
    <div class="stat <?= $m === 'cash' ? 'green' : ($m === 'pos' ? 'teal' : 'gold') ?>">
      <div class="stat-label"><?= e($label) ?></div>
      <div class="stat-value"><?= money($byMethod[$m]['amount']) ?><span class="stat-unit">تومان</span></div>
      <div class="stat-sub"><?= faNum($byMethod[$m]['cnt']) ?> تراکنش
        <?= $totalCash > 0 ? '— ' . Jalali::faDigits(number_format($byMethod[$m]['amount'] / $totalCash * 100, 1)) . '٪' : '' ?>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="two-col">
  <div class="card">
    <div class="card-head"><h3>روند روزانه</h3></div>
    <div id="chartDay"></div>
  </div>
  <div class="card">
    <div class="card-head"><h3>سهم هر روش</h3></div>
    <div id="chartPie"></div>
  </div>
</div>

<script id="rd" type="application/json"<?= nonceAttr() ?>><?= json_encode(
    ['day' => $chartDay, 'pie' => $chartPie], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
) ?></script>
<script<?= nonceAttr() ?>>
document.addEventListener('DOMContentLoaded', () => {
  const d = JSON.parse(document.getElementById('rd').textContent);
  Charts.bar('chartDay', d.day);
  Charts.donut('chartPie', d.pie);
});
</script>

<?php layout_footer(['scripts' => ['js/charts.js']]);
