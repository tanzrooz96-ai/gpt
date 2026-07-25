<?php
/** لاگ رویدادها — همه اتفاقات کاری سیستم. */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';

Auth::requireCan('admin.logs');

$pg     = paginate(50);
$action = (string)input('action', '');
$userId = inputInt('user', 0);

$where  = ['1'];
$params = [];
if ($action !== '') { $where[] = 'a.action = ?'; $params[] = $action; }
if ($userId > 0)    { $where[] = 'a.user_id = ?'; $params[] = $userId; }

$sql   = 'WHERE ' . implode(' AND ', $where);
$total = (int)DB::scalar("SELECT COUNT(*) FROM audit_log a $sql", $params);

$rows = DB::all(
    "SELECT a.* FROM audit_log a $sql ORDER BY a.id DESC
     LIMIT {$pg['perPage']} OFFSET {$pg['offset']}",
    $params
);

$actions = DB::column('SELECT DISTINCT action FROM audit_log ORDER BY action LIMIT 100');
$users   = DB::all('SELECT id, full_name FROM users ORDER BY full_name LIMIT 200');

$labels = [
    'login' => 'ورود', 'logout' => 'خروج',
    'invoice_create' => 'ثبت فاکتور', 'invoice_status' => 'تغییر وضعیت سفارش',
    'invoice_approve' => 'تایید فاکتور', 'loading_create' => 'ثبت بارگیری',
    'customer_create' => 'ثبت مشتری', 'customer_update' => 'ویرایش مشتری',
    'product_create' => 'افزودن کالا', 'product_update' => 'ویرایش کالا',
    'product_toggle' => 'فعال/غیرفعال کالا', 'user_create' => 'ساخت کاربر',
    'user_update' => 'ویرایش کاربر', 'user_toggle' => 'فعال/غیرفعال کاربر',
    'settings_update' => 'تغییر تنظیمات', 'backup_created' => 'بک‌آپ گرفته شد',
    'backup_failed' => 'بک‌آپ ناموفق', 'password_changed' => 'تغییر رمز',
    'password_change_failed' => 'تلاش ناموفق تغییر رمز',
    'access_denied' => 'تلاش برای دسترسی غیرمجاز', 'csrf_failed' => 'توکن نامعتبر',
    'sync_rejected' => 'رد شدن آیتم آفلاین',
];

layout_header('لاگ رویدادها', ['back' => 'admin/', 'sub' => faNum($total) . ' رکورد']);
?>

<form class="filters" method="get">
  <div class="field">
    <label for="fa">نوع رویداد</label>
    <select id="fa" name="action" onchange="this.form.submit()">
      <option value="">همه</option>
      <?php foreach ($actions as $a): ?>
        <option value="<?= e($a) ?>" <?= $action === $a ? 'selected' : '' ?>>
          <?= e($labels[$a] ?? $a) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="field">
    <label for="fu">کاربر</label>
    <select id="fu" name="user" onchange="this.form.submit()">
      <option value="0">همه</option>
      <?php foreach ($users as $u): ?>
        <option value="<?= (int)$u['id'] ?>" <?= $userId === (int)$u['id'] ? 'selected' : '' ?>>
          <?= e($u['full_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
</form>

<?php if (!$rows): ?>
  <div class="card"><?php empty_state('رویدادی یافت نشد.', 'log'); ?></div>
<?php else: ?>
  <div class="card flush">
    <?php foreach ($rows as $r): ?>
      <?php
        $details = $r['details'] ? json_decode($r['details'], true) : null;
        $danger  = in_array($r['action'], ['access_denied', 'csrf_failed', 'backup_failed', 'password_change_failed'], true);
      ?>
      <div class="list-row">
        <span class="main">
          <span class="title <?= $danger ? 'red' : '' ?>">
            <?= e($labels[$r['action']] ?? $r['action']) ?>
            <?php if ($r['entity']): ?>
              <span class="faint xsmall"><?= e($r['entity']) ?><?= $r['entity_id'] ? '#' . e($r['entity_id']) : '' ?></span>
            <?php endif; ?>
          </span>
          <span class="meta">
            <span><?= e($r['username'] ?: 'سیستم') ?></span>
            <span><?= e(Jalali::dateTime($r['created_at'])) ?></span>
            <span dir="ltr"><?= e($r['ip']) ?></span>
          </span>
          <?php if (is_array($details) && $details): ?>
            <span class="xsmall faint" style="display:block">
              <?php $bits = [];
                    foreach ($details as $k => $v) {
                        if ($v === null || $v === '') { continue; }
                        $bits[] = $k . ': ' . (is_scalar($v) ? (string)$v : json_encode($v, JSON_UNESCAPED_UNICODE));
                    }
                    echo e(mb_substr(implode(' • ', $bits), 0, 200, 'UTF-8')); ?>
            </span>
          <?php endif; ?>
        </span>
        <?php if ($r['entity'] === 'invoice' && $r['entity_id']): ?>
          <span class="trail">
            <a class="btn btn-sm btn-ghost" href="<?= e(url('invoice-view.php?id=' . (int)$r['entity_id'])) ?>">مشاهده</a>
          </span>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <?= renderPagination($total, $pg['page'], $pg['perPage']) ?>
<?php endif; ?>

<?php layout_footer();
