<?php
/** لاگ خطاها — برای پیگیری فنی. */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';

Auth::requireCan('admin.logs');

if (isPost()) {
    Csrf::verify();
    if ((string)input('action', '') === 'clear') {
        $days = max(1, inputInt('days', 30));
        $n = DB::run('DELETE FROM error_log WHERE created_at < (NOW() - INTERVAL ? DAY)', [$days])->rowCount();
        Audit::log('errors_cleared', 'error_log', null, ['days' => $days, 'deleted' => $n]);
        flash('success', faNum($n) . ' خطای قدیمی‌تر از ' . faNum($days) . ' روز پاک شد.');
    }
    redirect('admin/errors.php');
}

$pg    = paginate(50);
$level = (string)input('level', '');

$where  = ['1'];
$params = [];
if ($level !== '') { $where[] = 'level = ?'; $params[] = $level; }

$sql   = 'WHERE ' . implode(' AND ', $where);
$total = (int)DB::scalar("SELECT COUNT(*) FROM error_log $sql", $params);

$rows = DB::all(
    "SELECT * FROM error_log $sql ORDER BY id DESC LIMIT {$pg['perPage']} OFFSET {$pg['offset']}",
    $params
);

// خطاهای پرتکرار — گروه‌بندی با fingerprint
$frequent = DB::all(
    'SELECT fingerprint, level, LEFT(message, 120) AS message, COUNT(*) AS cnt, MAX(created_at) AS last_at
     FROM error_log WHERE created_at > (NOW() - INTERVAL 7 DAY)
     GROUP BY fingerprint, level, LEFT(message, 120)
     ORDER BY cnt DESC LIMIT 8'
);

$levels = DB::column('SELECT DISTINCT level FROM error_log ORDER BY level LIMIT 20');

layout_header('لاگ خطاها', ['back' => 'admin/', 'sub' => faNum($total) . ' رکورد']);
?>

<?php if ($frequent): ?>
  <div class="card">
    <div class="card-head"><h3>پرتکرارترین خطاهای هفته</h3></div>
    <?php foreach ($frequent as $f): ?>
      <div class="between mb-2" style="align-items:flex-start">
        <span class="small" style="min-width:0;word-break:break-word"><?= e($f['message']) ?></span>
        <span class="badge <?= (int)$f['cnt'] > 10 ? 'cancelled' : 'pending' ?> plain nowrap">
          <?= faNum($f['cnt']) ?> بار
        </span>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<form class="filters" method="get">
  <div class="field">
    <label for="fl">سطح</label>
    <select id="fl" name="level" onchange="this.form.submit()">
      <option value="">همه</option>
      <?php foreach ($levels as $l): ?>
        <option value="<?= e($l) ?>" <?= $level === $l ? 'selected' : '' ?>><?= e($l) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
</form>

<?php if (!$rows): ?>
  <div class="card"><?php empty_state('هیچ خطایی ثبت نشده است.', 'check'); ?></div>
<?php else: ?>
  <?php foreach ($rows as $r): ?>
    <div class="card" style="padding:14px">
      <div class="between mb-2">
        <span class="badge <?= in_array($r['level'], ['error','fatal','exception'], true) ? 'cancelled' : 'pending' ?>">
          <?= e($r['level']) ?>
        </span>
        <span class="xsmall faint"><?= e(Jalali::dateTime($r['created_at'])) ?></span>
      </div>
      <p class="small bold" style="word-break:break-word"><?= e($r['message']) ?></p>
      <p class="xsmall faint" dir="ltr" style="text-align:left;word-break:break-all">
        <?= e($r['file']) ?><?= $r['line'] ? ':' . (int)$r['line'] : '' ?>
        <?php if ($r['url']): ?><br><?= e($r['url']) ?><?php endif; ?>
      </p>
      <?php if ($r['trace']): ?>
        <details>
          <summary class="xsmall muted" style="cursor:pointer">جزئیات فنی</summary>
          <pre class="xsmall" dir="ltr" style="text-align:left;white-space:pre-wrap;word-break:break-all;
               background:rgba(0,0,0,.3);padding:10px;border-radius:8px;overflow-x:auto"><?= e(mb_substr($r['trace'], 0, 3000, 'UTF-8')) ?></pre>
        </details>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  <?= renderPagination($total, $pg['page'], $pg['perPage']) ?>
<?php endif; ?>

<form method="post" class="mt-4">
  <?= Csrf::field() ?>
  <input type="hidden" name="action" value="clear">
  <input type="hidden" name="days" value="30">
  <button class="btn btn-danger btn-block" type="submit"
          onclick="return confirm('خطاهای قدیمی‌تر از ۳۰ روز پاک شوند؟')">
    <?= icon('trash') ?> پاک کردن خطاهای قدیمی‌تر از ۳۰ روز
  </button>
</form>

<?php layout_footer();
