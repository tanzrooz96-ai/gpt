<?php
require __DIR__ . '/config.php';
require_login();
close_stale_sessions();

/* ---------- عملیات (فقط مدیر) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_admin()) {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            flash_set('error', 'نام تور الزامی است.');
        } else {
            db()->prepare('INSERT INTO tours (name, note, created_at) VALUES (?,?,?)')
                ->execute([$name, trim($_POST['note'] ?? '') ?: null, now()]);
            log_activity('tour_create', 'ساخت تور: ' . $name);
            flash_set('ok', 'تور «' . $name . '» ساخته شد. حالا مشتری‌ها را به آن اضافه کنید.');
        }
        redirect('tours.php');
    }

    if ($action === 'delete') {
        $id = (int)$_POST['id'];
        $st = db()->prepare('SELECT name FROM tours WHERE id = ?');
        $st->execute([$id]);
        $nm = $st->fetchColumn();
        db()->prepare('DELETE FROM tours WHERE id = ?')->execute([$id]);
        log_activity('tour_delete', 'حذف تور: ' . $nm);
        flash_set('ok', 'تور حذف شد.');
        redirect('tours.php');
    }
}

/* ---------- داده‌ها ---------- */
$tours = db()->query('SELECT * FROM tours ORDER BY id DESC')->fetchAll();

/* تعداد مشتری هر تور */
$custCount = [];
foreach (db()->query('SELECT tour_id, COUNT(*) c FROM tour_customers GROUP BY tour_id') as $r) {
    $custCount[$r['tour_id']] = (int)$r['c'];
}

/* آخرین جلسه هر تور */
$lastSession = [];
$sql = "SELECT s.*, u.name AS user_name FROM tour_sessions s
        JOIN users u ON u.id = s.user_id
        WHERE s.id IN (SELECT MAX(id) FROM tour_sessions GROUP BY tour_id)";
foreach (db()->query($sql) as $r) {
    $lastSession[$r['tour_id']] = $r;
}

/* جلسه فعال هر تور */
$activeSession = [];
$sql = "SELECT s.*, u.name AS user_name FROM tour_sessions s
        JOIN users u ON u.id = s.user_id WHERE s.ended_at IS NULL";
foreach (db()->query($sql) as $r) {
    $activeSession[$r['tour_id']] = $r;
}

/* آمار ویزیت هر جلسه */
$sessStats = [];
foreach (db()->query('SELECT session_id, COUNT(*) v, SUM(bought) b, COALESCE(SUM(packages),0) p FROM visits GROUP BY session_id') as $r) {
    $sessStats[$r['session_id']] = $r;
}

/* آمار کلی هر تور (همه جلسات) */
$tourStats = [];
foreach (db()->query('SELECT tour_id, COUNT(*) v, SUM(bought) b FROM visits GROUP BY tour_id') as $r) {
    $tourStats[$r['tour_id']] = $r;
}

$me = current_user();

page_head('تورها', 'tours');
?>

<div class="page-title">
    <h1>تورهای ویزیت <span class="badge"><?= count($tours) ?></span></h1>
</div>

<?php if (is_admin()): ?>
<div class="card">
    <h2>➕ ساخت تور جدید</h2>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <div class="grid-2">
            <div>
                <label>نام تور <span class="req">*</span></label>
                <input type="text" name="name" required placeholder="مثلاً: تور بازار مرکزی">
            </div>
            <div>
                <label>توضیحات <span class="muted">(اختیاری)</span></label>
                <input type="text" name="note" placeholder="مثلاً: منطقه ۵، روزهای زوج">
            </div>
        </div>
        <button type="submit" class="btn btn-primary">ساخت تور</button>
    </form>
</div>
<?php endif; ?>

<?php if (!$tours): ?>
    <div class="card"><p class="muted center">هنوز توری ساخته نشده است.</p></div>
<?php endif; ?>

<div class="tour-grid">
<?php foreach ($tours as $t):
    $tid = (int)$t['id'];
    $cc = $custCount[$tid] ?? 0;
    $ls = $lastSession[$tid] ?? null;
    $as = $activeSession[$tid] ?? null;
    $ts = $tourStats[$tid] ?? null;
    $lsStat = $ls ? ($sessStats[$ls['id']] ?? null) : null;
?>
    <div class="card tour-card">
        <div class="tour-head">
            <h3><?= esc($t['name']) ?></h3>
            <span class="badge"><?= $cc ?> مشتری</span>
        </div>
        <?php if ($t['note']): ?><p class="muted small"><?= esc($t['note']) ?></p><?php endif; ?>

        <?php if ($as): ?>
            <div class="tour-live">🟢 در حال انجام توسط <strong><?= esc($as['user_name']) ?></strong> از <?= jdate($as['started_at']) ?></div>
        <?php endif; ?>

        <div class="tour-last">
        <?php if ($ls): ?>
            <div class="muted small">آخرین بار: <strong><?= esc($ls['user_name']) ?></strong> — <?= jdate($ls['started_at']) ?></div>
            <?php if ($lsStat): ?>
                <div class="stat-chips">
                    <span class="chip chip-ok">✅ خرید: <?= (int)$lsStat['b'] ?></span>
                    <span class="chip chip-bad">❌ نخرید: <?= (int)$lsStat['v'] - (int)$lsStat['b'] ?></span>
                    <span class="chip">📦 <?= (int)$lsStat['p'] ?> بسته</span>
                    <?php if ($cc > (int)$lsStat['v']): ?><span class="chip chip-warn">⏳ ویزیت‌نشده: <?= $cc - (int)$lsStat['v'] ?></span><?php endif; ?>
                </div>
            <?php else: ?>
                <div class="muted small">در آخرین اجرا ویزیتی ثبت نشد.</div>
            <?php endif; ?>
        <?php else: ?>
            <div class="muted small">🆕 این تور هنوز اجرا نشده است.</div>
        <?php endif; ?>
        <?php if ($ts && (int)$ts['v'] > 0): ?>
            <div class="muted small">نرخ موفقیت کل: <strong><?= round(100 * (int)$ts['b'] / (int)$ts['v']) ?>٪</strong> (<?= (int)$ts['v'] ?> ویزیت)</div>
        <?php endif; ?>
        </div>

        <div class="tour-actions">
            <?php if (!is_admin()): ?>
                <?php if ($as && (int)$as['user_id'] === (int)$me['id']): ?>
                    <a class="btn btn-primary" href="tour-run.php?tour=<?= $tid ?>">▶️ ادامه تور</a>
                <?php elseif ($as): ?>
                    <button class="btn btn-light" disabled>در دست <?= esc($as['user_name']) ?></button>
                <?php elseif ($cc > 0): ?>
                    <form method="post" action="tour-run.php" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="start">
                        <input type="hidden" name="tour" value="<?= $tid ?>">
                        <button type="submit" class="btn btn-primary">▶️ شروع تور</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
            <a class="btn btn-light" href="tour-history.php?id=<?= $tid ?>">📊 تاریخچه</a>
            <?php if (is_admin()): ?>
                <a class="btn btn-light" href="tour-edit.php?id=<?= $tid ?>">✏️ ویرایش</a>
                <form method="post" class="inline" onsubmit="return confirm('تور «<?= esc($t['name']) ?>» و تمام سوابق آن حذف شود؟ (خود مشتری‌ها حذف نمی‌شوند)')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= $tid ?>">
                    <button type="submit" class="btn btn-danger">حذف</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>
</div>

<?php page_foot('tours'); ?>
