<?php
/** لاگ ورودها — کی، کِی، از کجا. */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';

Auth::requireCan('admin.logs');

$pg     = paginate(50);
$only   = (string)input('only', '');
$userId = inputInt('user', 0);

$where  = ['1'];
$params = [];
if ($only === 'failed')  { $where[] = 'l.success = 0'; }
if ($only === 'success') { $where[] = 'l.success = 1'; }
if ($userId > 0) { $where[] = 'l.user_id = ?'; $params[] = $userId; }

$sql   = 'WHERE ' . implode(' AND ', $where);
$total = (int)DB::scalar("SELECT COUNT(*) FROM login_log l $sql", $params);

$rows = DB::all(
    "SELECT l.*, u.full_name FROM login_log l
     LEFT JOIN users u ON u.id = l.user_id
     $sql ORDER BY l.id DESC
     LIMIT {$pg['perPage']} OFFSET {$pg['offset']}",
    $params
);

$users = DB::all('SELECT id, full_name FROM users ORDER BY full_name LIMIT 200');

$reasons = [
    'bad_password' => 'رمز اشتباه', 'no_user' => 'کاربر ناموجود',
    'inactive' => 'حساب غیرفعال', 'locked' => 'قفل موقت', 'empty' => 'فرم ناقص',
];

layout_header('لاگ ورودها', ['back' => 'admin/', 'sub' => faNum($total) . ' رکورد']);
?>

<div class="tabbar">
  <a href="<?= e(pageUrl(['only' => null, 'page' => null])) ?>" class="<?= $only === '' ? 'active' : '' ?>">همه</a>
  <a href="<?= e(pageUrl(['only' => 'success', 'page' => null])) ?>" class="<?= $only === 'success' ? 'active' : '' ?>">موفق</a>
  <a href="<?= e(pageUrl(['only' => 'failed', 'page' => null])) ?>" class="<?= $only === 'failed' ? 'active' : '' ?>">ناموفق</a>
</div>

<form class="filters" method="get">
  <input type="hidden" name="only" value="<?= e($only) ?>">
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
  <div class="card"><?php empty_state('رکوردی یافت نشد.', 'shield'); ?></div>
<?php else: ?>
  <div class="card flush">
    <?php foreach ($rows as $r): ?>
      <div class="list-row">
        <span class="avatar <?= (int)$r['success'] === 1 ? 'teal' : '' ?>"
              style="<?= (int)$r['success'] === 0 ? 'background:var(--red-soft);border-color:rgba(239,68,68,.35);color:#FF9B9B' : '' ?>">
          <?= (int)$r['success'] === 1 ? '✓' : '✕' ?>
        </span>
        <span class="main">
          <span class="title">
            <?= e($r['full_name'] ?: $r['username']) ?>
            <span class="faint xsmall" dir="ltr"><?= e($r['username']) ?></span>
          </span>
          <span class="meta">
            <span><?= e(Jalali::dateTime($r['created_at'])) ?></span>
            <span dir="ltr"><?= e($r['ip']) ?></span>
            <?php if ($r['reason']): ?>
              <span class="red"><?= e($reasons[$r['reason']] ?? $r['reason']) ?></span>
            <?php endif; ?>
          </span>
          <?php if ($r['user_agent']): ?>
            <span class="xsmall faint" style="display:block;word-break:break-all">
              <?= e(mb_substr($r['user_agent'], 0, 110, 'UTF-8')) ?>
            </span>
          <?php endif; ?>
        </span>
      </div>
    <?php endforeach; ?>
  </div>
  <?= renderPagination($total, $pg['page'], $pg['perPage']) ?>
<?php endif; ?>

<?php layout_footer();
