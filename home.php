<?php
/** صفحه اصلی کارمند — انتخاب یکی از ۸ نوع کار. */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';

Auth::requireCan('task.perform');

$me  = Auth::user();
$uid = (int)$me['id'];

// آمار امروز خودِ کارمند — یک کوئری، با ایندکس (employee_id, created_at)
$today = Jalali::range('today');
$stats = DB::one(
    'SELECT COUNT(*) AS cnt,
            COALESCE(SUM(total), 0)         AS total,
            COALESCE(SUM(paid_amount), 0)   AS paid,
            COALESCE(SUM(points_earned), 0) AS points
     FROM invoices
     WHERE employee_id = ? AND created_at >= ? AND created_at < ? AND status <> "cancelled"',
    [$uid, $today['from'], $today['to']]
) ?: ['cnt' => 0, 'total' => 0, 'paid' => 0, 'points' => 0];

$loadingsToday = (int)DB::scalar(
    'SELECT COUNT(*) FROM loadings WHERE recorded_by = ? AND created_at >= ? AND created_at < ?',
    [$uid, $today['from'], $today['to']]
);

// رنگ کاشی‌ها: کارهای فروش کهربایی، دریافت پول سبز، بارگیری فیروزه‌ای
$tileClass = [
    1 => '', 2 => '', 3 => 't-teal', 4 => 't-teal',
    5 => '', 6 => 't-green', 7 => 't-gold', 8 => '',
];

$tileHint = [
    1 => 'تماس با مشتری و ثبت سفارش',
    2 => 'مراجعه حضوری و ثبت سفارش',
    3 => 'تحویل سفارش به مشتری',
    4 => 'بارگیری روزانه ویزیتور/راننده',
    5 => 'فروش مستقیم در محل',
    6 => 'وصول بدهی مشتری',
    7 => 'فروش نقدی و فوری',
    8 => 'تحویل فاکتور به مغازه‌دار',
];

layout_header('کارها', ['sub' => Jalali::full()]);
?>

<div class="stat-grid">
  <div class="stat">
    <div class="stat-label">فاکتورهای امروز</div>
    <div class="stat-value"><?= faNum($stats['cnt']) ?></div>
    <?php if ($loadingsToday > 0): ?>
      <div class="stat-sub"><?= faNum($loadingsToday) ?> بارگیری</div>
    <?php endif; ?>
  </div>
  <div class="stat gold">
    <div class="stat-label">فروش امروز</div>
    <div class="stat-value"><?= money($stats['total']) ?><span class="stat-unit">تومان</span></div>
  </div>
  <div class="stat green">
    <div class="stat-label">دریافتی امروز</div>
    <div class="stat-value"><?= money($stats['paid']) ?><span class="stat-unit">تومان</span></div>
  </div>
  <div class="stat teal">
    <div class="stat-label">امتیاز امروز</div>
    <div class="stat-value"><?= faNum($stats['points']) ?></div>
    <div class="stat-sub"><?= money(App::commissionFor((int)$stats['points'])) ?> تومان پورسانت</div>
  </div>
</div>

<div class="section-title">یک کار را انتخاب کنید</div>

<div class="task-grid">
  <?php foreach (TASK_TYPES as $type => $t): ?>
    <?php
      // نوع ۴ صفحه جداگانه دارد و ممکن است ادمین خاموشش کرده باشد
      if ($type === 4) {
          if (!App::featureOn('feature_loading')) {
              continue;
          }
          $href = 'loading.php';
      } else {
          $href = 'task.php?type=' . $type;
      }
    ?>
    <a class="task-tile <?= e($tileClass[$type]) ?>" href="<?= e(url($href)) ?>">
      <span class="ico"><?= icon($t['icon']) ?></span>
      <span class="t"><?= e($t['label']) ?></span>
      <span class="d"><?= e($tileHint[$type]) ?></span>
    </a>
  <?php endforeach; ?>
</div>

<div class="section-title">دسترسی سریع</div>
<div class="btn-row">
  <a class="btn btn-ghost" href="<?= e(url('invoices.php')) ?>"><?= icon('receipt') ?> فاکتورهای من</a>
  <a class="btn btn-ghost" href="<?= e(url('customers.php')) ?>"><?= icon('users') ?> مشتریان</a>
  <a class="btn btn-ghost" href="<?= e(url('my-stats.php')) ?>"><?= icon('chart') ?> عملکرد من</a>
</div>

<?php layout_footer();
