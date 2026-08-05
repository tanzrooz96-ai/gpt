<?php
require __DIR__ . '/config.php';
require_admin();
close_stale_sessions();

$pdo = db();
$customers = (int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
$tours = (int)$pdo->query('SELECT COUNT(*) FROM tours')->fetchColumn();
$visitors = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'visitor' AND active = 1")->fetchColumn();

$today = date('Y-m-d');
$st = $pdo->prepare("SELECT COUNT(*) FROM tour_sessions WHERE started_at >= ?");
$st->execute([$today . ' 00:00:00']);
$sessionsToday = (int)$st->fetchColumn();

$st = $pdo->prepare("SELECT COUNT(*) v, COALESCE(SUM(bought),0) b, COALESCE(SUM(packages),0) p FROM visits WHERE created_at >= ?");
$st->execute([$today . ' 00:00:00']);
$vToday = $st->fetch();

/* تورهای در حال انجام */
$live = $pdo->query("SELECT s.started_at, t.name AS tour_name, u.name AS user_name, t.id AS tour_id
    FROM tour_sessions s JOIN tours t ON t.id = s.tour_id JOIN users u ON u.id = s.user_id
    WHERE s.ended_at IS NULL ORDER BY s.started_at")->fetchAll();

/* بهترین تور */
$best = $pdo->query("SELECT t.name, COUNT(*) v, SUM(v2.bought) b FROM visits v2 JOIN tours t ON t.id = v2.tour_id
    GROUP BY v2.tour_id, t.name HAVING COUNT(*) >= 5 ORDER BY 1.0 * SUM(v2.bought) / COUNT(*) DESC LIMIT 1")->fetch();

/* فعالیت اخیر */
$labels = [
    'login' => '🔓 ورود', 'logout' => '🔒 خروج', 'tour_start' => '▶️ شروع تور', 'tour_end' => '⏹ پایان تور',
    'tour_create' => '🆕 ساخت تور', 'tour_edit' => '✏️ ویرایش تور', 'tour_delete' => '🗑 حذف تور',
    'tour_force_close' => '⛔ بستن اجباری', 'visit' => '📝 ویزیت', 'customer_add' => '➕ مشتری جدید',
    'customer_edit' => '✏️ ویرایش مشتری', 'customer_delete' => '🗑 حذف مشتری', 'search' => '🔍 جستجو',
    'user_add' => '👤 کاربر جدید', 'user_edit' => '👤 ویرایش کاربر', 'password_change' => '🔑 تغییر رمز',
];
$recent = $pdo->query("SELECT a.*, u.name AS user_name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 12")->fetchAll();

page_head('داشبورد', 'dashboard');
?>

<div class="page-title"><h1>📊 داشبورد مدیریت</h1></div>

<div class="card run-stats">
    <div class="stat-tile"><div class="stat-num"><?= $customers ?></div><div class="stat-lbl">مشتری</div></div>
    <div class="stat-tile"><div class="stat-num"><?= $tours ?></div><div class="stat-lbl">تور</div></div>
    <div class="stat-tile"><div class="stat-num"><?= $visitors ?></div><div class="stat-lbl">ویزیتور فعال</div></div>
    <div class="stat-tile"><div class="stat-num"><?= $sessionsToday ?></div><div class="stat-lbl">تور امروز</div></div>
    <div class="stat-tile"><div class="stat-num"><?= (int)$vToday['v'] ?></div><div class="stat-lbl">ویزیت امروز</div></div>
    <div class="stat-tile ok"><div class="stat-num"><?= (int)$vToday['b'] ?></div><div class="stat-lbl">خرید امروز</div></div>
    <div class="stat-tile"><div class="stat-num"><?= (int)$vToday['p'] ?></div><div class="stat-lbl">بسته امروز</div></div>
</div>

<?php if ($best): ?>
<div class="card">
    🏆 موفق‌ترین تور: <strong><?= esc($best['name']) ?></strong> با نرخ موفقیت <strong><?= round(100 * (int)$best['b'] / (int)$best['v']) ?>٪</strong>
    — <a href="reports.php?tab=tours">مشاهده رتبه‌بندی کامل</a>
</div>
<?php endif; ?>

<?php if ($live): ?>
<div class="card">
    <h2>🟢 تورهای در حال انجام</h2>
    <div class="list">
    <?php foreach ($live as $l): ?>
        <div class="list-item">
            <div class="list-main">
                <strong><?= esc($l['tour_name']) ?></strong>
                <div class="muted small">توسط <?= esc($l['user_name']) ?> از <?= jdate($l['started_at']) ?></div>
            </div>
            <div class="list-actions">
                <a class="btn btn-sm btn-light" href="tour-history.php?id=<?= (int)$l['tour_id'] ?>">مشاهده</a>
            </div>
        </div>
    <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <h2>📜 فعالیت‌های اخیر</h2>
    <div class="table-wrap">
    <table>
        <tr><th>زمان</th><th>کاربر</th><th>عملیات</th><th>جزئیات</th></tr>
        <?php foreach ($recent as $r): ?>
        <tr>
            <td class="nowrap"><?= jdate($r['created_at']) ?></td>
            <td><?= esc($r['user_name'] ?? '—') ?></td>
            <td class="nowrap"><?= $labels[$r['action']] ?? esc($r['action']) ?></td>
            <td><?= esc($r['details']) ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
    </div>
    <p><a href="reports.php?tab=log">مشاهده گزارش کامل →</a></p>
</div>

<div class="card">
    <h2>⚡ دسترسی سریع</h2>
    <div class="quick-links">
        <a class="btn btn-primary" href="customers.php">➕ ثبت مشتری جدید</a>
        <a class="btn btn-teal" href="tours.php">🗂 مدیریت تورها</a>
        <a class="btn btn-light" href="users.php">👥 مدیریت کاربران</a>
        <a class="btn btn-light" href="search.php">🔍 جستجوی مشتری</a>
    </div>
</div>

<?php page_foot('dashboard'); ?>
