<?php
/** فهرست گزارش‌ها — هر گزارش صفحه اختصاصی خودش را دارد. */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';

Auth::requireLogin();
Auth::requireFeature('feature_reports');

// کارمند فقط گزارش خودش را می‌بیند
if (!Auth::can('report.sales')) {
    redirect('my-stats.php');
}

$cards = [
    ['report-sales.php',      'فروش دوره‌ای',       'گزارش فروش روزانه، هفتگی و ماهانه — کل و به تفکیک کارمند', 'chart',   'report.sales',      ''],
    ['report-employees.php',  'مقایسه کارمندها',    'فروش، تعداد ویزیت و امتیاز هر کارمند در کنار هم',          'users',   'report.employees',  't-teal'],
    ['report-cashflow.php',   'جریان نقدینگی',      'نقدی، کارت‌خوان و حواله بانکی به تفکیک در بازه زمانی',      'wallet',  'report.cashflow',   't-green'],
    ['report-commission.php', 'لیدربرد پورسانت',    'امتیاز کسب‌شده و پورسانت معادل آن برای هر کارمند',          'star',    'report.commission', 't-gold'],
    ['report-debt.php',       'بدهی مشتریان',       'کدام مشتری چقدر و از چه زمانی بدهکار است',                 'alert',   'report.debt',       ''],
    ['report-products.php',   'پرفروش‌ترین کالاها', 'رتبه‌بندی کالاها بر اساس مبلغ، تعداد و امتیاز',            'box',     'report.sales',      't-teal'],
];

layout_header('گزارش‌ها');
?>

<div class="task-grid">
  <?php foreach ($cards as [$href, $title, $desc, $ico, $ability, $cls]): ?>
    <?php if (!Auth::can($ability)) { continue; } ?>
    <?php if ($href === 'report-debt.php' && !App::featureOn('feature_debt_report')) { continue; } ?>
    <a class="task-tile <?= e($cls) ?>" href="<?= e(url($href)) ?>">
      <span class="ico"><?= icon($ico) ?></span>
      <span class="t"><?= e($title) ?></span>
      <span class="d"><?= e($desc) ?></span>
    </a>
  <?php endforeach; ?>
</div>

<?php layout_footer();
