<?php
/** بک‌آپ دیتابیس — دکمه بک‌آپ فوری + فهرست و دانلود بک‌آپ‌ها. */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';
require APP_ROOT . '/includes/backup.php';

Auth::requireCan('admin.backup');

// --- دانلود ---
$download = (string)input('download', '');
if ($download !== '') {
    // فقط نام فایل ساده پذیرفته می‌شود — جلوگیری از عبور از مسیر
    if (!preg_match('/^backup-[0-9a-zA-Z\-]+\.sql(\.gz)?$/', $download)) {
        Audit::log('backup_download_blocked', 'backup', null, ['name' => $download]);
        http_response_code(400);
        exit('نام فایل نامعتبر است.');
    }

    $path = Backup::dir() . '/' . $download;
    if (!is_file($path) || realpath($path) === false
        || !str_starts_with((string)realpath($path), (string)realpath(Backup::dir()))) {
        http_response_code(404);
        exit('فایل پیدا نشد.');
    }

    Audit::log('backup_download', 'backup', null, ['name' => $download]);

    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $download . '"');
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

if (isPost()) {
    Csrf::verify();
    $action = (string)input('action', '');

    if ($action === 'create') {
        $r = Backup::create('manual', (int)Auth::id());
        if ($r['ok']) {
            flash('success', 'بک‌آپ ساخته شد: ' . $r['file'] . ' (' . Backup::humanSize((int)$r['size']) . ')');
        } else {
            flash('error', 'بک‌آپ ناموفق: ' . $r['error']);
        }
    }

    if ($action === 'delete') {
        $name = (string)input('file', '');
        if (preg_match('/^backup-[0-9a-zA-Z\-]+\.sql(\.gz)?$/', $name)) {
            $path = Backup::dir() . '/' . $name;
            if (is_file($path) && @unlink($path)) {
                DB::run('DELETE FROM backups WHERE filename = ?', [$name]);
                Audit::log('backup_delete', 'backup', null, ['name' => $name]);
                flash('success', 'بک‌آپ حذف شد.');
            }
        }
    }

    redirect('admin/backup.php');
}

$files   = Backup::listFiles();
$history = DB::all('SELECT b.*, u.full_name FROM backups b LEFT JOIN users u ON u.id = b.created_by
                    ORDER BY b.id DESC LIMIT 30');
$totalSize = array_sum(array_column($files, 'size'));
$cronToken = (string)App::config('cron_token', '');

layout_header('بک‌آپ دیتابیس', ['back' => 'admin/']);
?>

<div class="stat-grid">
  <div class="stat"><div class="stat-label">تعداد بک‌آپ</div>
    <div class="stat-value"><?= faNum(count($files)) ?></div></div>
  <div class="stat gold"><div class="stat-label">حجم کل</div>
    <div class="stat-value" style="font-size:1.05rem"><?= e(Backup::humanSize($totalSize)) ?></div></div>
  <div class="stat <?= App::get('last_backup_at') ? 'green' : 'red' ?>">
    <div class="stat-label">آخرین بک‌آپ</div>
    <div class="stat-value" style="font-size:.98rem">
      <?= App::get('last_backup_at') ? e(Jalali::ago(App::get('last_backup_at'))) : 'هرگز' ?>
    </div></div>
</div>

<form method="post">
  <?= Csrf::field() ?>
  <input type="hidden" name="action" value="create">
  <button class="btn btn-primary btn-block btn-lg" type="submit">
    <?= icon('database') ?> بک‌آپ دستی همین حالا
  </button>
</form>

<div class="alert info mt-4">
  <?= icon('clock') ?>
  <div>
    <strong>بک‌آپ خودکار شبانه:</strong> در cPanel یک Cron Job روزانه بسازید:
    <br><code style="direction:ltr;display:inline-block;background:rgba(0,0,0,.35);padding:3px 8px;
      border-radius:6px;margin-top:6px;font-size:.82em">php <?= e(APP_ROOT) ?>/cron/backup.php</code>
    <?php if ($cronToken !== '' && $cronToken !== 'CHANGE_ME'): ?>
      <br><span class="small">اگر cron خط فرمان ندارید، این آدرس را روزانه فراخوانی کنید:</span>
      <br><code style="direction:ltr;display:inline-block;background:rgba(0,0,0,.35);padding:3px 8px;
        border-radius:6px;margin-top:4px;font-size:.78em;word-break:break-all">cron/backup.php?token=<?= e($cronToken) ?></code>
    <?php endif; ?>
  </div>
</div>

<div class="section-title">فایل‌های موجود</div>

<?php if (!$files): ?>
  <div class="card"><?php empty_state('هنوز بک‌آپی ساخته نشده است.', 'database'); ?></div>
<?php else: ?>
  <div class="card flush">
    <?php foreach ($files as $f): ?>
      <div class="list-row">
        <span class="avatar teal"><?= icon('database') ?></span>
        <span class="main">
          <span class="title" dir="ltr" style="text-align:right"><?= e($f['name']) ?></span>
          <span class="meta">
            <span><?= e(Jalali::dateTime($f['time'])) ?></span>
            <span><?= e(Backup::humanSize($f['size'])) ?></span>
          </span>
        </span>
        <span class="trail" style="display:flex;gap:6px">
          <a class="icon-btn" href="<?= e(url('admin/backup.php?download=' . urlencode($f['name']))) ?>"
             aria-label="دانلود"><?= icon('download') ?></a>
          <form method="post" style="display:inline"
                onsubmit="return confirm('این بک‌آپ حذف شود؟')">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="file" value="<?= e($f['name']) ?>">
            <button class="icon-btn" type="submit" aria-label="حذف"><?= icon('trash') ?></button>
          </form>
        </span>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if ($history): ?>
  <div class="section-title">تاریخچه</div>
  <div class="card flush">
    <?php foreach ($history as $h): ?>
      <div class="list-row">
        <span class="main">
          <span class="title <?= $h['status'] === 'ok' ? '' : 'red' ?>">
            <?= $h['status'] === 'ok' ? 'موفق' : 'ناموفق' ?>
            <span class="badge muted plain"><?= $h['kind'] === 'auto' ? 'خودکار' : 'دستی' ?></span>
          </span>
          <span class="meta">
            <span><?= e(Jalali::dateTime($h['created_at'])) ?></span>
            <?php if ($h['full_name']): ?><span><?= e($h['full_name']) ?></span><?php endif; ?>
            <?php if ($h['size_bytes']): ?><span><?= e(Backup::humanSize((int)$h['size_bytes'])) ?></span><?php endif; ?>
            <?php if ($h['message']): ?><span class="faint"><?= e(mb_substr($h['message'], 0, 80, 'UTF-8')) ?></span><?php endif; ?>
          </span>
        </span>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php layout_footer();
