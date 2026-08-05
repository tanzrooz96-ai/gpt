<?php
require __DIR__ . '/config.php';
require_login();
close_stale_sessions();

$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT * FROM tours WHERE id = ?');
$st->execute([$id]);
$tour = $st->fetch();
if (!$tour) {
    flash_set('error', 'تور یافت نشد.');
    redirect('tours.php');
}

/* بستن اجباری جلسه باز (فقط مدیر) */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_admin() && ($_POST['action'] ?? '') === 'force_close') {
    csrf_check();
    $sid = (int)$_POST['session_id'];
    db()->prepare('UPDATE tour_sessions SET ended_at = ? WHERE id = ? AND tour_id = ? AND ended_at IS NULL')
        ->execute([now(), $sid, $id]);
    log_activity('tour_force_close', 'بستن اجباری جلسه تور «' . $tour['name'] . '»');
    flash_set('ok', 'جلسه باز بسته شد.');
    redirect('tour-history.php?id=' . $id);
}

/* اعضای تور */
$st = db()->prepare('SELECT c.id, c.name FROM tour_customers tc JOIN customers c ON c.id = tc.customer_id WHERE tc.tour_id = ? ORDER BY c.name');
$st->execute([$id]);
$members = $st->fetchAll();
$memberCount = count($members);

/* جلسات */
$st = db()->prepare('SELECT s.*, u.name AS user_name FROM tour_sessions s JOIN users u ON u.id = s.user_id WHERE s.tour_id = ? ORDER BY s.id DESC LIMIT 50');
$st->execute([$id]);
$sessions = $st->fetchAll();

/* ویزیت‌های همه جلسات این تور */
$visitsBySession = [];
$st = db()->prepare('SELECT v.*, c.name AS customer_name FROM visits v JOIN customers c ON c.id = v.customer_id WHERE v.tour_id = ? ORDER BY v.id');
$st->execute([$id]);
foreach ($st as $v) {
    $visitsBySession[$v['session_id']][] = $v;
}

/* آمار کلی تور */
$st = db()->prepare('SELECT COUNT(*) v, COALESCE(SUM(bought),0) b, COALESCE(SUM(packages),0) p FROM visits WHERE tour_id = ?');
$st->execute([$id]);
$overall = $st->fetch();

page_head('تاریخچه تور: ' . $tour['name'], 'tours');
?>

<div class="page-title">
    <h1>📊 تاریخچه: <?= esc($tour['name']) ?></h1>
    <a class="btn btn-light" href="tours.php">→ بازگشت به تورها</a>
</div>

<div class="card run-stats">
    <div class="stat-tile"><div class="stat-num"><?= $memberCount ?></div><div class="stat-lbl">مشتری</div></div>
    <div class="stat-tile"><div class="stat-num"><?= count($sessions) ?></div><div class="stat-lbl">دفعات اجرا</div></div>
    <div class="stat-tile ok"><div class="stat-num"><?= (int)$overall['b'] ?></div><div class="stat-lbl">کل خریدها</div></div>
    <div class="stat-tile"><div class="stat-num"><?= (int)$overall['v'] > 0 ? round(100 * (int)$overall['b'] / (int)$overall['v']) . '٪' : '—' ?></div><div class="stat-lbl">نرخ موفقیت</div></div>
    <div class="stat-tile"><div class="stat-num"><?= (int)$overall['p'] ?></div><div class="stat-lbl">کل بسته‌ها</div></div>
</div>

<?php if (!$sessions): ?>
    <div class="card"><p class="muted center">این تور هنوز اجرا نشده است.</p></div>
<?php endif; ?>

<?php foreach ($sessions as $s):
    $vs = $visitsBySession[$s['id']] ?? [];
    $b = 0; $p = 0;
    $noBuyers = [];
    $buyers = [];
    $visitedIds = [];
    foreach ($vs as $v) {
        $visitedIds[$v['customer_id']] = true;
        if ((int)$v['bought'] === 1) { $b++; $p += (int)$v['packages']; $buyers[] = $v; }
        else { $noBuyers[] = $v; }
    }
    $unvisited = array_filter($members, fn($m) => !isset($visitedIds[$m['id']]));
    $isOpen = $s['ended_at'] === null;
?>
<div class="card session-card <?= $isOpen ? 'session-open' : '' ?>">
    <div class="session-head">
        <div>
            <strong><?= $isOpen ? '🟢 در حال انجام' : '🔵 اجرا شده' ?></strong> توسط <strong><?= esc($s['user_name']) ?></strong>
            <div class="muted small">شروع: <?= jdate($s['started_at']) ?><?= $s['ended_at'] ? ' — پایان: ' . jdate($s['ended_at']) : '' ?></div>
        </div>
        <div class="stat-chips">
            <span class="chip chip-ok">✅ <?= $b ?> خرید</span>
            <span class="chip chip-bad">❌ <?= count($noBuyers) ?> نخرید</span>
            <span class="chip">📦 <?= $p ?> بسته</span>
            <?php if ($unvisited): ?><span class="chip chip-warn">⏳ <?= count($unvisited) ?> ویزیت‌نشده</span><?php endif; ?>
        </div>
    </div>

    <details>
        <summary>جزئیات این اجرا</summary>
        <?php if ($buyers): ?>
            <h4 class="detail-h ok-text">✅ خرید کردند (<?= count($buyers) ?>)</h4>
            <div class="detail-list">
            <?php foreach ($buyers as $v): ?>
                <div class="detail-row">
                    <span><?= esc($v['customer_name']) ?></span>
                    <span class="muted small"><?= esc($v['visit_type']) ?> — 📦 <?= (int)$v['packages'] ?> بسته<?= $v['note'] ? ' — ' . esc($v['note']) : '' ?></span>
                </div>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($noBuyers): ?>
            <h4 class="detail-h bad-text">❌ خرید نکردند (<?= count($noBuyers) ?>)</h4>
            <div class="detail-list">
            <?php foreach ($noBuyers as $v): ?>
                <div class="detail-row">
                    <span><?= esc($v['customer_name']) ?></span>
                    <span class="muted small"><?= esc($v['visit_type']) ?> — دلیل: <?= esc($v['no_buy_reason']) ?><?= $v['note'] ? ' — ' . esc($v['note']) : '' ?></span>
                </div>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($unvisited): ?>
            <h4 class="detail-h warn-text">⏳ ویزیت نشدند (<?= count($unvisited) ?>)</h4>
            <div class="detail-list">
            <?php foreach ($unvisited as $m): ?>
                <div class="detail-row"><span><?= esc($m['name']) ?></span></div>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!$vs): ?><p class="muted">ویزیتی در این اجرا ثبت نشده است.</p><?php endif; ?>
    </details>

    <?php if ($isOpen && is_admin()): ?>
        <form method="post" class="inline" onsubmit="return confirm('جلسه باز این تور به‌اجبار بسته شود؟')">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="force_close">
            <input type="hidden" name="session_id" value="<?= (int)$s['id'] ?>">
            <button type="submit" class="btn btn-sm btn-danger">بستن اجباری جلسه</button>
        </form>
    <?php endif; ?>
</div>
<?php endforeach; ?>

<?php page_foot('tours'); ?>
