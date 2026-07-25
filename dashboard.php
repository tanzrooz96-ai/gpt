<?php
/** داشبورد سرپرست و ادمین — نمای کلی امروز و روند اخیر. */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';
require APP_ROOT . '/includes/reports.php';

Auth::requireCan('report.sales');
Auth::requireFeature('feature_reports');

$today = Jalali::range('today');
$last30 = Jalali::range('last30');

$sToday = Reports::salesSummary($today['from'], $today['to']);
$s30    = Reports::salesSummary($last30['from'], $last30['to']);

$pending = (int)DB::scalar(
    'SELECT COUNT(*) FROM invoices WHERE status = "pending"'
);
$needApproval = (int)DB::scalar(
    'SELECT COUNT(*) FROM invoices WHERE requires_approval = 1 AND approved_at IS NULL'
);

$debt = Reports::debtTotals();

// روند ۳۰ روز
$daily  = Reports::salesByDay($last30['from'], $last30['to']);
$filled = Reports::fillDays($last30['from'], $last30['to'], $daily);

$chartSales = [
    'labels' => $filled['labels'],
    'series' => [
        ['name' => 'فروش',   'data' => Reports::seriesFor($filled, 'total'), 'color' => '#F5A623'],
        ['name' => 'دریافتی', 'data' => Reports::seriesFor($filled, 'paid'),  'color' => '#2DD4BF'],
    ],
    'money' => true,
];

// مقایسه کارمندها
$employees = Reports::employeeComparison($last30['from'], $last30['to'], 10);
$maxEmp    = $employees ? max(array_map(static fn($e) => (float)$e['total'], $employees)) : 0;

// جریان نقدینگی
$cash = Reports::cashflowByMethod($last30['from'], $last30['to']);
$chartCash = [
    'items' => [
        ['label' => 'نقدی',        'value' => $cash['cash']['amount'],     'color' => '#22C55E'],
        ['label' => 'کارت‌خوان',   'value' => $cash['pos']['amount'],      'color' => '#2DD4BF'],
        ['label' => 'حواله بانکی', 'value' => $cash['transfer']['amount'], 'color' => '#D4AF37'],
    ],
    'money' => true,
    'centerLabel' => 'کل دریافتی',
];

// پرفروش‌ها
$topProducts = Reports::topProducts($last30['from'], $last30['to'], 6);
$maxProd = $topProducts ? max(array_map(static fn($p) => (float)$p['amount'], $topProducts)) : 0;

layout_header('داشبورد', ['sub' => Jalali::full()]);
?>

<?php if ($pending > 0 || $needApproval > 0): ?>
  <div class="alert warning">
    <?= icon('alert') ?>
    <div>
      <?php if ($pending > 0): ?>
        <a href="<?= e(url('orders.php?status=pending')) ?>">
          <?= faNum($pending) ?> سفارش در دست بررسی
        </a>
      <?php endif; ?>
      <?php if ($needApproval > 0): ?>
        <?= $pending > 0 ? ' — ' : '' ?>
        <a href="<?= e(url('orders.php?approval=1')) ?>">
          <?= faNum($needApproval) ?> فاکتور منتظر تایید شما
        </a>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<div class="section-title">امروز</div>
<div class="stat-grid">
  <div class="stat">
    <div class="stat-label">فاکتور</div>
    <div class="stat-value"><?= faNum($sToday['invoices']) ?></div>
    <div class="stat-sub"><?= faNum($sToday['customers']) ?> مشتری</div>
  </div>
  <div class="stat gold">
    <div class="stat-label">فروش</div>
    <div class="stat-value"><?= money($sToday['total']) ?><span class="stat-unit">تومان</span></div>
  </div>
  <div class="stat green">
    <div class="stat-label">دریافتی</div>
    <div class="stat-value"><?= money($sToday['paid']) ?><span class="stat-unit">تومان</span></div>
  </div>
  <div class="stat teal">
    <div class="stat-label">امتیاز</div>
    <div class="stat-value"><?= faNum($sToday['points']) ?></div>
  </div>
</div>

<div class="section-title">۳۰ روز اخیر</div>
<div class="stat-grid">
  <div class="stat gold">
    <div class="stat-label">جمع فروش</div>
    <div class="stat-value"><?= money($s30['total']) ?><span class="stat-unit">تومان</span></div>
    <div class="stat-sub"><?= faNum($s30['invoices']) ?> فاکتور</div>
  </div>
  <div class="stat green">
    <div class="stat-label">جمع دریافتی</div>
    <div class="stat-value"><?= money($s30['paid']) ?><span class="stat-unit">تومان</span></div>
  </div>
  <div class="stat">
    <div class="stat-label">تخفیف داده‌شده</div>
    <div class="stat-value"><?= money($s30['discount']) ?><span class="stat-unit">تومان</span></div>
  </div>
  <div class="stat red">
    <div class="stat-label">کل بدهی مشتریان</div>
    <div class="stat-value"><?= money($debt['total']) ?><span class="stat-unit">تومان</span></div>
    <div class="stat-sub"><?= faNum($debt['cnt']) ?> مشتری بدهکار</div>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <h3>روند فروش و دریافتی</h3>
    <a class="btn btn-sm btn-ghost" href="<?= e(url('report-sales.php')) ?>">جزئیات</a>
  </div>
  <div id="chartSales"></div>
</div>

<div class="two-col">
  <div class="card">
    <div class="card-head">
      <h3>مقایسه کارمندها</h3>
      <a class="btn btn-sm btn-ghost" href="<?= e(url('report-employees.php')) ?>">جزئیات</a>
    </div>

    <?php if (!$employees): ?>
      <?php empty_state('در این بازه فاکتوری ثبت نشده است.', 'users'); ?>
    <?php else: ?>
      <?php foreach ($employees as $i => $emp): ?>
        <div class="rank-row">
          <span class="pos"><?= faNum($i + 1) ?></span>
          <span class="body">
            <span class="nm"><?= e($emp['full_name']) ?>
              <span class="faint xsmall">— <?= faNum($emp['invoices']) ?> فاکتور</span>
            </span>
            <span class="rank-bar">
              <i style="width:<?= $maxEmp > 0 ? round((float)$emp['total'] / $maxEmp * 100, 1) : 0 ?>%"></i>
            </span>
          </span>
          <span class="val"><?= money($emp['total']) ?></span>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-head">
      <h3>جریان نقدینگی</h3>
      <a class="btn btn-sm btn-ghost" href="<?= e(url('report-cashflow.php')) ?>">جزئیات</a>
    </div>
    <div id="chartCash"></div>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <h3>پرفروش‌ترین کالاها</h3>
    <a class="btn btn-sm btn-ghost" href="<?= e(url('report-products.php')) ?>">جزئیات</a>
  </div>

  <?php if (!$topProducts): ?>
    <?php empty_state('در این بازه کالایی فروخته نشده است.', 'box'); ?>
  <?php else: ?>
    <?php foreach ($topProducts as $i => $p): ?>
      <div class="rank-row">
        <span class="pos"><?= faNum($i + 1) ?></span>
        <span class="body">
          <span class="nm"><?= e($p['name']) ?>
            <span class="faint xsmall">— <?= faNum($p['qty']) ?> عدد</span>
          </span>
          <span class="rank-bar">
            <i style="width:<?= $maxProd > 0 ? round((float)$p['amount'] / $maxProd * 100, 1) : 0 ?>%"></i>
          </span>
        </span>
        <span class="val"><?= money($p['amount']) ?></span>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<div class="btn-row">
  <a class="btn btn-ghost" href="<?= e(url('reports.php')) ?>"><?= icon('chart') ?> همه گزارش‌ها</a>
  <a class="btn btn-ghost" href="<?= e(url('orders.php')) ?>"><?= icon('receipt') ?> صف سفارش‌ها</a>
</div>

<script id="dashData" type="application/json"<?= nonceAttr() ?>><?= json_encode(
    ['sales' => $chartSales, 'cash' => $chartCash],
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
) ?></script>
<script<?= nonceAttr() ?>>
document.addEventListener('DOMContentLoaded', () => {
  const d = JSON.parse(document.getElementById('dashData').textContent);
  Charts.line('chartSales', d.sales);
  Charts.donut('chartCash', d.cash);
});
</script>

<?php layout_footer(['scripts' => ['js/charts.js']]);
