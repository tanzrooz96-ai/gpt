<?php
/** پروفایل کاربر — تغییر رمز عبور، وضعیت صف آفلاین، خروج. */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';

Auth::requireLogin();
$me = Auth::user();

if (isPost()) {
    Csrf::verify();

    if ((string)input('action', '') === 'password') {
        $current = (string)($_POST['current_password'] ?? '');
        $new     = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        $hash = (string)DB::scalar('SELECT password_hash FROM users WHERE id = ?', [$me['id']]);

        if (!password_verify($current, $hash)) {
            flash('error', 'رمز عبور فعلی درست نیست.');
            Audit::log('password_change_failed', 'user', $me['id']);
        } elseif (mb_strlen($new) < 8) {
            flash('error', 'رمز عبور جدید باید حداقل ۸ کاراکتر باشد.');
        } elseif ($new !== $confirm) {
            flash('error', 'تکرار رمز عبور جدید مطابقت ندارد.');
        } elseif ($new === $current) {
            flash('error', 'رمز عبور جدید باید با رمز فعلی متفاوت باشد.');
        } else {
            DB::update('users', [
                'password_hash'  => password_hash($new, PASSWORD_DEFAULT),
                'must_change_pw' => 0,
                'updated_at'     => date('Y-m-d H:i:s'),
            ], 'id = ?', [$me['id']]);
            // با تغییر رمز، ورودهای ماندگارِ همه دستگاه‌های دیگر باطل می‌شود
            Auth::revokeAllRememberTokens((int)$me['id']);
            Audit::log('password_changed', 'user', $me['id']);
            flash('success', 'رمز عبور تغییر کرد. برای امنیت، ورود خودکار روی همه دستگاه‌ها لغو شد.');
        }
    }

    redirect('profile.php');
}

// آمار کلی خود کاربر
$mine = DB::one(
    'SELECT COUNT(*) AS cnt, COALESCE(SUM(total),0) AS total, COALESCE(SUM(points_earned),0) AS points
     FROM invoices WHERE employee_id = ? AND status <> "cancelled"',
    [$me['id']]
) ?: ['cnt' => 0, 'total' => 0, 'points' => 0];

layout_header('پروفایل', ['narrow' => true]);
?>

<div class="card">
  <div class="row" style="align-items:center">
    <span class="avatar" style="width:56px;height:56px;flex:0 0 56px;font-size:1.3rem">
      <?= e(mb_substr($me['full_name'], 0, 1, 'UTF-8')) ?>
    </span>
    <div class="col">
      <h2 style="margin-bottom:2px"><?= e($me['full_name']) ?></h2>
      <div class="small faint" dir="ltr" style="text-align:right"><?= e($me['username']) ?></div>
      <div class="mt-2"><span class="badge gold plain"><?= e(Auth::roleLabel()) ?></span></div>
    </div>
  </div>

  <?php if ($me['last_login_at']): ?>
    <p class="xsmall faint mt-3" style="margin-bottom:0">
      آخرین ورود: <?= e(Jalali::dateTime($me['last_login_at'])) ?>
    </p>
  <?php endif; ?>
</div>

<div class="stat-grid">
  <div class="stat">
    <div class="stat-label">کل فاکتورها</div>
    <div class="stat-value"><?= faNum($mine['cnt']) ?></div>
  </div>
  <div class="stat gold">
    <div class="stat-label">جمع فروش</div>
    <div class="stat-value"><?= money($mine['total']) ?><span class="stat-unit">تومان</span></div>
  </div>
  <div class="stat teal">
    <div class="stat-label">امتیاز کل</div>
    <div class="stat-value"><?= faNum($mine['points']) ?></div>
    <div class="stat-sub"><?= money(App::commissionFor((int)$mine['points'])) ?> تومان پورسانت</div>
  </div>
</div>

<!-- وضعیت صف آفلاین -->
<div class="card hidden" id="queueCard">
  <div class="card-head">
    <h3><?= icon('sync') ?> کارهای ثبت‌نشده</h3>
  </div>
  <p class="small muted" id="queueText"></p>
  <button type="button" class="btn btn-primary btn-block" id="btnSyncNow">
    <?= icon('refresh') ?> همگام‌سازی همین حالا
  </button>
</div>

<div class="card">
  <div class="card-head"><h3><?= icon('key') ?> تغییر رمز عبور</h3></div>

  <form method="post" data-once>
    <?= Csrf::field() ?>
    <input type="hidden" name="action" value="password">

    <div class="field">
      <label for="cur">رمز عبور فعلی</label>
      <input id="cur" name="current_password" type="password" required autocomplete="current-password">
    </div>
    <div class="field">
      <label for="np">رمز عبور جدید</label>
      <input id="np" name="new_password" type="password" required minlength="8" autocomplete="new-password">
      <div class="hint">حداقل ۸ کاراکتر</div>
    </div>
    <div class="field">
      <label for="cp">تکرار رمز عبور جدید</label>
      <input id="cp" name="confirm_password" type="password" required minlength="8" autocomplete="new-password">
    </div>

    <button class="btn btn-primary btn-block" type="submit">تغییر رمز عبور</button>
  </form>
</div>

<form method="post" action="<?= e(url('logout.php')) ?>">
  <?= Csrf::field() ?>
  <button class="btn btn-danger btn-block" type="submit"><?= icon('logout') ?> خروج از حساب</button>
</form>

<p class="center xsmall faint mt-4">
  <?= e(App::get('company_name', 'سامانه پخش')) ?> — نسخه <?= e(Jalali::faDigits(APP_VERSION)) ?>
</p>

<script<?= nonceAttr() ?>>
// نمایش وضعیت صف آفلاین اگر ماژول آفلاین فعال باشد
document.addEventListener('DOMContentLoaded', async () => {
  if (!window.OfflineQueue) { return; }
  const refresh = async () => {
    const n = await window.OfflineQueue.count();
    document.getElementById('queueCard').classList.toggle('hidden', n === 0);
    document.getElementById('queueText').textContent =
      App.fa(n) + ' کار هنوز روی سرور ثبت نشده و در حافظه دستگاه ذخیره است.';
  };
  await refresh();
  document.getElementById('btnSyncNow').addEventListener('click', async () => {
    await window.OfflineQueue.sync(true);
    await refresh();
  });
});
</script>

<?php layout_footer();
