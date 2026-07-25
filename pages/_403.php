<?php
/** صفحه عدم دسترسی */
declare(strict_types=1);
require_once APP_ROOT . '/includes/layout.php';
layout_header('دسترسی ندارید', ['narrow' => true]);
?>
<div class="card center" style="padding:40px 24px">
  <div class="login-logo" style="background:var(--red-soft);border-color:rgba(239,68,68,.35);color:#FF9B9B">
    <?= icon('lock') ?>
  </div>
  <h2>به این بخش دسترسی ندارید</h2>
  <p class="faint">این صفحه برای نقش کاربری شما در دسترس نیست.
     اگر فکر می‌کنید اشتباهی رخ داده، با مدیر سیستم تماس بگیرید.</p>
  <a class="btn btn-primary mt-4" href="<?= e(url(Auth::isEmployee() ? 'home.php' : 'dashboard.php')) ?>">بازگشت به صفحه اصلی</a>
</div>
<?php layout_footer();
