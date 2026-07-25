<?php
/** بدهی مشتریان — چه کسی، چقدر، از چه زمانی. */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';
require APP_ROOT . '/includes/reports.php';

Auth::requireCan('report.debt');
Auth::requireFeature('feature_debt_report');

$sort   = (string)input('sort', 'amount');
$pg     = paginate(App::getInt('items_per_page', 25));
$totals = Reports::debtTotals();
$rows   = Reports::debtors($pg['perPage'], $pg['offset'], $sort);
$max    = $rows ? max(array_map(static fn($r) => (float)$r['balance_due'], $rows)) : 0;

layout_header('بدهی مشتریان', ['back' => 'reports.php']);
?>

<div class="stat-grid">
  <div class="stat red"><div class="stat-label">کل بدهی</div>
    <div class="stat-value"><?= money($totals['total']) ?><span class="stat-unit">تومان</span></div>
    <div class="stat-sub"><?= faNum($totals['cnt']) ?> مشتری بدهکار</div></div>
  <div class="stat"><div class="stat-label">بیش از ۳۰ روز</div>
    <div class="stat-value"><?= money($totals['over30']) ?><span class="stat-unit">تومان</span></div></div>
  <div class="stat gold"><div class="stat-label">بیش از ۹۰ روز</div>
    <div class="stat-value"><?= money($totals['over90']) ?><span class="stat-unit">تومان</span></div></div>
</div>

<div class="tabbar">
  <a href="<?= e(pageUrl(['sort' => 'amount', 'page' => null])) ?>" class="<?= $sort === 'amount' ? 'active' : '' ?>">بیشترین مبلغ</a>
  <a href="<?= e(pageUrl(['sort' => 'oldest', 'page' => null])) ?>" class="<?= $sort === 'oldest' ? 'active' : '' ?>">قدیمی‌ترین بدهی</a>
</div>

<?php if (!$rows): ?>
  <div class="card"><?php empty_state('هیچ مشتری بدهکاری وجود ندارد.', 'check'); ?></div>
<?php else: ?>
  <div class="card flush">
    <?php foreach ($rows as $r): ?>
      <?php $days = $r['days'] === null ? null : (int)$r['days']; ?>
      <a class="list-row" href="<?= e(url('customer-view.php?id=' . (int)$r['id'])) ?>">
        <span class="avatar"><?= e(mb_substr($r['name'], 0, 1, 'UTF-8')) ?></span>
        <span class="main">
          <span class="title"><?= e($r['name']) ?></span>
          <span class="meta">
            <?php if ($r['phone']): ?><span><?= e(Jalali::faDigits($r['phone'])) ?></span><?php endif; ?>
            <?php if ($r['debt_since']): ?>
              <span>از <?= e(Jalali::date($r['debt_since'])) ?>
                <?php if ($days !== null): ?>(<?= faNum($days) ?> روز)<?php endif; ?></span>
            <?php endif; ?>
          </span>
          <span class="rank-bar" style="margin-top:6px">
            <i style="width:<?= $max > 0 ? round((float)$r['balance_due'] / $max * 100, 1) : 0 ?>%;
                      background:<?= ($days !== null && $days > 90) ? '#EF4444' : 'linear-gradient(90deg,#F5A623,#D4AF37)' ?>"></i>
          </span>
        </span>
        <span class="trail">
          <span class="num bold gold"><?= money($r['balance_due']) ?></span>
          <?php if ($days !== null && $days > 90): ?>
            <span class="xsmall red" style="display:block">معوق</span>
          <?php endif; ?>
        </span>
      </a>
    <?php endforeach; ?>
  </div>
  <?= renderPagination((int)$totals['cnt'], $pg['page'], $pg['perPage']) ?>
<?php endif; ?>

<?php layout_footer();
