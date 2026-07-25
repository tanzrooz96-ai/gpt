<?php
/** پنل مدیریت — صفحه اصلی. */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';
require APP_ROOT . '/includes/backup.php';

Auth::requireCan('admin.access');

$counts = [
    'users'     => (int)DB::scalar('SELECT COUNT(*) FROM users WHERE is_active = 1'),
    'customers' => (int)DB::scalar('SELECT COUNT(*) FROM customers WHERE is_active = 1'),
    'products'  => (int)DB::scalar('SELECT COUNT(*) FROM products WHERE is_active = 1'),
    'invoices'  => (int)DB::scalar('SELECT COUNT(*) FROM invoices'),
];

// خطاهای ۲۴ ساعت اخیر — نشانگر سلامت سیستم
$errors24 = (int)DB::scalar('SELECT COUNT(*) FROM error_log WHERE created_at > (NOW() - INTERVAL 1 DAY)');
$fails24  = (int)DB::scalar('SELECT COUNT(*) FROM login_log WHERE success = 0 AND created_at > (NOW() - INTERVAL 1 DAY)');
$lastBackup = App::get('last_backup_at', '');

$tiles = [
    ['users.php',    'مدیریت کاربران', 'ساخت، ویرایش و غیرفعال‌سازی حساب‌ها', 'users',    ''],
    ['logins.php',   'لاگ ورودها',     'چه کسی، چه زمانی، از چه IP وارد شده',  'shield',   't-teal'],
    ['events.php',   'لاگ رویدادها',   'همه اتفاقات ثبت‌شده در سیستم',         'log',      ''],
    ['errors.php',   'لاگ خطاها',      'خطاهای فنی برای پیگیری',               'alert',    't-gold'],
    ['settings.php', 'تنظیمات',        'پورسانت، سقف تخفیف، فعال/غیرفعال بخش‌ها', 'settings', ''],
    ['backup.php',   'بک‌آپ دیتابیس',  'بک‌آپ دستی و مدیریت بک‌آپ‌های خودکار', 'database', 't-green'],
];

layout_header('پنل مدیریت', ['sub' => Jalali::full()]);
?>

<?php if ($errors24 > 0): ?>
  <div class="alert warning">
    <?= icon('alert') ?>
    <div><a href="<?= e(url('admin/errors.php')) ?>"><?= faNum($errors24) ?> خطا در ۲۴ ساعت گذشته ثبت شده است.</a></div>
  </div>
<?php endif; ?>

<?php if (!$lastBackup): ?>
  <div class="alert error">
    <?= icon('database') ?>
    <div>هنوز هیچ بک‌آپی گرفته نشده است.
      <a href="<?= e(url('admin/backup.php')) ?>">همین حالا بک‌آپ بگیرید</a>.</div>
  </div>
<?php elseif (strtotime($lastBackup) < time() - 172800): ?>
  <div class="alert warning">
    <?= icon('database') ?>
    <div>آخرین بک‌آپ <?= e(Jalali::ago($lastBackup)) ?> گرفته شده است.
      <a href="<?= e(url('admin/backup.php')) ?>">بررسی کنید</a>.</div>
  </div>
<?php endif; ?>

<div class="stat-grid">
  <div class="stat"><div class="stat-label">کاربر فعال</div>
    <div class="stat-value"><?= faNum($counts['users']) ?></div></div>
  <div class="stat teal"><div class="stat-label">مشتری</div>
    <div class="stat-value"><?= faNum($counts['customers']) ?></div></div>
  <div class="stat gold"><div class="stat-label">کالای فعال</div>
    <div class="stat-value"><?= faNum($counts['products']) ?></div></div>
  <div class="stat green"><div class="stat-label">کل فاکتورها</div>
    <div class="stat-value"><?= faNum($counts['invoices']) ?></div></div>
</div>

<div class="task-grid">
  <?php foreach ($tiles as [$href, $title, $desc, $ico, $cls]): ?>
    <a class="task-tile <?= e($cls) ?>" href="<?= e(url('admin/' . $href)) ?>">
      <span class="ico"><?= icon($ico) ?></span>
      <span class="t"><?= e($title) ?></span>
      <span class="d"><?= e($desc) ?></span>
    </a>
  <?php endforeach; ?>
</div>

<div class="section-title">وضعیت</div>
<div class="card">
  <div class="between mb-2"><span class="muted">آخرین بک‌آپ</span>
    <span class="bold"><?= $lastBackup ? e(Jalali::dateTime($lastBackup)) : 'هرگز' ?></span></div>
  <div class="between mb-2"><span class="muted">ورود ناموفق (۲۴ ساعت)</span>
    <span class="num bold <?= $fails24 > 10 ? 'red' : '' ?>"><?= faNum($fails24) ?></span></div>
  <div class="between mb-2"><span class="muted">خطا (۲۴ ساعت)</span>
    <span class="num bold <?= $errors24 > 0 ? 'amber' : 'green' ?>"><?= faNum($errors24) ?></span></div>
  <div class="between"><span class="muted">نسخه PHP</span>
    <span class="num"><?= e(Jalali::faDigits(PHP_VERSION)) ?></span></div>
</div>

<?php layout_footer();
