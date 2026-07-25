<?php
/** پرفروش‌ترین کالاها. */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';
require APP_ROOT . '/includes/reports.php';
require APP_ROOT . '/includes/range_filter.php';

Auth::requireCan('report.sales');
Auth::requireFeature('feature_reports');

$rangeK = (string)input('range', 'last30');
$range  = Jalali::range($rangeK);
$by     = (string)input('by', 'amount');
if (!in_array($by, ['amount', 'qty', 'points'], true)) { $by = 'amount'; }

$rows = Reports::topProducts($range['from'], $range['to'], 40, $by);
$col  = $by === 'qty' ? 'qty' : ($by === 'points' ? 'points' : 'amount');
$max  = $rows ? max(array_map(static fn($r) => (float)$r[$col], $rows)) : 0;

$chart = [
    'labels' => array_map(static fn($r) => mb_substr($r['name'], 0, 14, 'UTF-8'), array_slice($rows, 0, 10)),
    'series' => [[
        'name'  => $by === 'qty' ? 'تعداد' : ($by === 'points' ? 'امتیاز' : 'مبلغ فروش'),
        'data'  => array_map(static fn($r) => (float)$r[$col], array_slice($rows, 0, 10)),
        'color' => '#F5A623',
    ]],
    'money' => $by === 'amount',
];

layout_header('پرفروش‌ترین کالاها', ['back' => 'reports.php', 'sub' => $range['label']]);
?>

<?php range_filter($rangeK, ['by' => $by]); ?>

<div class="tabbar">
  <a href="<?= e(pageUrl(['by' => 'amount'])) ?>" class="<?= $by === 'amount' ? 'active' : '' ?>">بر اساس مبلغ</a>
  <a href="<?= e(pageUrl(['by' => 'qty'])) ?>"    class="<?= $by === 'qty' ? 'active' : '' ?>">بر اساس تعداد</a>
  <a href="<?= e(pageUrl(['by' => 'points'])) ?>" class="<?= $by === 'points' ? 'active' : '' ?>">بر اساس امتیاز</a>
</div>

<?php if (!$rows): ?>
  <div class="card"><?php empty_state('در این بازه کالایی فروخته نشده است.', 'box'); ?></div>
<?php else: ?>

<div class="card">
  <div class="card-head"><h3>۱۰ کالای برتر</h3></div>
  <div id="chartTop"></div>
</div>

<div class="card flush">
  <?php foreach ($rows as $i => $r): ?>
    <div class="list-row">
      <span class="pos avatar gold" style="width:32px;height:32px;flex:0 0 32px;font-size:.8rem">
        <?= faNum($i + 1) ?>
      </span>
      <?php if ($r['image_path']): ?>
        <img src="<?= e(url('uploads/products/' . $r['image_path'])) ?>" alt="" width="40" height="40"
             loading="lazy" style="width:40px;height:40px;flex:0 0 40px;border-radius:10px;object-fit:cover">
      <?php endif; ?>
      <span class="main">
        <span class="title"><?= e($r['name']) ?></span>
        <span class="meta">
          <span><?= faNum($r['qty']) ?> عدد</span>
          <span><?= faNum($r['invoices']) ?> فاکتور</span>
          <span class="teal"><?= faNum($r['points']) ?> امتیاز</span>
        </span>
        <span class="rank-bar" style="margin-top:6px">
          <i style="width:<?= $max > 0 ? round((float)$r[$col] / $max * 100, 1) : 0 ?>%"></i>
        </span>
      </span>
      <span class="trail"><span class="num bold gold"><?= money($r['amount']) ?></span></span>
    </div>
  <?php endforeach; ?>
</div>

<script id="rd" type="application/json"<?= nonceAttr() ?>><?= json_encode($chart, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script<?= nonceAttr() ?>>
document.addEventListener('DOMContentLoaded', () => {
  Charts.bar('chartTop', JSON.parse(document.getElementById('rd').textContent));
});
</script>
<?php endif; ?>

<?php layout_footer(['scripts' => ['js/charts.js']]);
