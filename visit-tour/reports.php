<?php
require __DIR__ . '/config.php';
require_admin();
close_stale_sessions();

$tab = $_GET['tab'] ?? 'staff';
if (!in_array($tab, ['staff', 'tours', 'log'], true)) $tab = 'staff';

page_head('گزارش‌ها', 'reports');
?>

<div class="page-title"><h1>📈 گزارش‌ها</h1></div>

<div class="tabs">
    <a class="tab <?= $tab === 'staff' ? 'active' : '' ?>" href="reports.php?tab=staff">👥 عملکرد کارکنان</a>
    <a class="tab <?= $tab === 'tours' ? 'active' : '' ?>" href="reports.php?tab=tours">🗂 رتبه‌بندی تورها</a>
    <a class="tab <?= $tab === 'log' ? 'active' : '' ?>" href="reports.php?tab=log">📜 گزارش فعالیت</a>
</div>

<?php if ($tab === 'staff'): ?>
<div class="card">
    <h2>عملکرد کارکنان</h2>
    <?php
    $rows = db()->query("
        SELECT u.id, u.name, u.role, u.active, u.last_login,
            (SELECT COUNT(*) FROM tour_sessions s WHERE s.user_id = u.id) AS sessions,
            (SELECT COUNT(*) FROM visits v WHERE v.user_id = u.id) AS visits,
            (SELECT COALESCE(SUM(bought),0) FROM visits v WHERE v.user_id = u.id) AS bought,
            (SELECT COALESCE(SUM(packages),0) FROM visits v WHERE v.user_id = u.id) AS packages
        FROM users u ORDER BY visits DESC
    ")->fetchAll();
    ?>
    <div class="table-wrap">
    <table>
        <tr><th>نام</th><th>آخرین ورود</th><th>تورهای اجراشده</th><th>ویزیت‌ها</th><th>خرید</th><th>نخرید</th><th>نرخ موفقیت</th><th>بسته‌ها</th></tr>
        <?php foreach ($rows as $r): ?>
        <tr>
            <td><?= esc($r['name']) ?> <?= $r['role'] === 'admin' ? '<span class="chip">مدیر</span>' : '' ?><?= !(int)$r['active'] ? ' <span class="chip chip-bad">غیرفعال</span>' : '' ?></td>
            <td><?= jdate($r['last_login']) ?></td>
            <td><?= (int)$r['sessions'] ?></td>
            <td><?= (int)$r['visits'] ?></td>
            <td class="ok-text"><?= (int)$r['bought'] ?></td>
            <td class="bad-text"><?= (int)$r['visits'] - (int)$r['bought'] ?></td>
            <td><strong><?= (int)$r['visits'] > 0 ? round(100 * (int)$r['bought'] / (int)$r['visits']) . '٪' : '—' ?></strong></td>
            <td><?= (int)$r['packages'] ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
    </div>
</div>
<?php endif; ?>

<?php if ($tab === 'tours'): ?>
<div class="card">
    <h2>رتبه‌بندی تورها (از موفق‌ترین به ضعیف‌ترین)</h2>
    <?php
    $rows = db()->query("
        SELECT t.id, t.name,
            (SELECT COUNT(*) FROM tour_customers tc WHERE tc.tour_id = t.id) AS customers,
            (SELECT COUNT(*) FROM tour_sessions s WHERE s.tour_id = t.id) AS sessions,
            (SELECT COUNT(*) FROM visits v WHERE v.tour_id = t.id) AS visits,
            (SELECT COALESCE(SUM(bought),0) FROM visits v WHERE v.tour_id = t.id) AS bought,
            (SELECT COALESCE(SUM(packages),0) FROM visits v WHERE v.tour_id = t.id) AS packages
        FROM tours t
        ORDER BY (CASE WHEN visits > 0 THEN 1.0 * bought / visits ELSE -1 END) DESC, packages DESC
    ")->fetchAll();
    ?>
    <div class="table-wrap">
    <table>
        <tr><th>#</th><th>تور</th><th>مشتری</th><th>دفعات اجرا</th><th>ویزیت</th><th>خرید</th><th>نرخ موفقیت</th><th>بسته‌ها</th><th></th></tr>
        <?php $i = 1; foreach ($rows as $r):
            $rate = (int)$r['visits'] > 0 ? round(100 * (int)$r['bought'] / (int)$r['visits']) : null;
        ?>
        <tr>
            <td><?= $i === 1 && $rate !== null ? '🥇' : ($i === 2 && $rate !== null ? '🥈' : ($i === 3 && $rate !== null ? '🥉' : $i)) ?></td>
            <td><strong><?= esc($r['name']) ?></strong></td>
            <td><?= (int)$r['customers'] ?></td>
            <td><?= (int)$r['sessions'] ?></td>
            <td><?= (int)$r['visits'] ?></td>
            <td class="ok-text"><?= (int)$r['bought'] ?></td>
            <td><strong><?= $rate !== null ? $rate . '٪' : '—' ?></strong></td>
            <td><?= (int)$r['packages'] ?></td>
            <td><a class="btn btn-sm btn-light" href="tour-history.php?id=<?= (int)$r['id'] ?>">تاریخچه</a></td>
        </tr>
        <?php $i++; endforeach; ?>
    </table>
    </div>
</div>
<?php endif; ?>

<?php if ($tab === 'log'): ?>
<div class="card">
    <h2>گزارش فعالیت (۲۰۰ مورد اخیر)</h2>
    <?php
    $labels = [
        'login' => '🔓 ورود', 'logout' => '🔒 خروج',
        'tour_start' => '▶️ شروع تور', 'tour_end' => '⏹ پایان تور',
        'tour_create' => '🆕 ساخت تور', 'tour_edit' => '✏️ ویرایش تور', 'tour_delete' => '🗑 حذف تور',
        'tour_force_close' => '⛔ بستن اجباری',
        'visit' => '📝 ویزیت',
        'customer_add' => '➕ مشتری جدید', 'customer_edit' => '✏️ ویرایش مشتری', 'customer_delete' => '🗑 حذف مشتری',
        'search' => '🔍 جستجو',
        'user_add' => '👤 کاربر جدید', 'user_edit' => '👤 ویرایش کاربر',
        'password_change' => '🔑 تغییر رمز',
    ];
    $rows = db()->query("SELECT a.*, u.name AS user_name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 200")->fetchAll();
    ?>
    <div class="table-wrap">
    <table>
        <tr><th>زمان</th><th>کاربر</th><th>عملیات</th><th>جزئیات</th></tr>
        <?php foreach ($rows as $r): ?>
        <tr>
            <td class="nowrap"><?= jdate($r['created_at']) ?></td>
            <td><?= esc($r['user_name'] ?? '—') ?></td>
            <td class="nowrap"><?= $labels[$r['action']] ?? esc($r['action']) ?></td>
            <td><?= esc($r['details']) ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
    </div>
</div>
<?php endif; ?>

<?php page_foot('reports'); ?>
