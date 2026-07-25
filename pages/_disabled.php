<?php
/** بخشی که مدیر سیستم غیرفعالش کرده */
declare(strict_types=1);
require_once APP_ROOT . '/includes/layout.php';
layout_header('بخش غیرفعال', ['narrow' => true]);
?>
<div class="card center" style="padding:40px 24px">
  <div class="login-logo"><?= icon('settings') ?></div>
  <h2>این بخش غیرفعال است</h2>
  <p class="faint">مدیر سیستم فعلاً این بخش را از تنظیمات خاموش کرده است.</p>
  <a class="btn btn-primary mt-4" href="<?= e(url(Auth::isEmployee() ? 'home.php' : 'dashboard.php')) ?>">بازگشت</a>
</div>
<?php layout_footer();
