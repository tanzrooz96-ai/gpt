<?php
require __DIR__ . '/config.php';
require_admin();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$st = db()->prepare('SELECT * FROM tours WHERE id = ?');
$st->execute([$id]);
$tour = $st->fetch();
if (!$tour) {
    flash_set('error', 'تور یافت نشد.');
    redirect('tours.php');
}

/* ---------- عملیات ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'rename') {
        $name = trim($_POST['name'] ?? '');
        if ($name !== '') {
            db()->prepare('UPDATE tours SET name=?, note=? WHERE id=?')
                ->execute([$name, trim($_POST['note'] ?? '') ?: null, $id]);
            log_activity('tour_edit', 'ویرایش تور: ' . $name);
            flash_set('ok', 'مشخصات تور ذخیره شد.');
        }
        redirect('tour-edit.php?id=' . $id);
    }

    if ($action === 'add_customer') {
        $cid = (int)$_POST['customer_id'];
        db()->prepare('INSERT IGNORE INTO tour_customers (tour_id, customer_id) VALUES (?,?)')->execute([$id, $cid]);
        log_activity('tour_edit', 'افزودن مشتری به تور «' . $tour['name'] . '»');
        flash_set('ok', 'مشتری به تور اضافه شد.');
        redirect('tour-edit.php?id=' . $id . (isset($_POST['q']) ? '&q=' . urlencode($_POST['q']) : ''));
    }

    if ($action === 'remove_customer') {
        $cid = (int)$_POST['customer_id'];
        db()->prepare('DELETE FROM tour_customers WHERE tour_id=? AND customer_id=?')->execute([$id, $cid]);
        log_activity('tour_edit', 'حذف مشتری از تور «' . $tour['name'] . '»');
        flash_set('ok', 'مشتری از تور حذف شد.');
        redirect('tour-edit.php?id=' . $id);
    }
}

/* ---------- داده‌ها ---------- */
$st = db()->prepare('SELECT c.* FROM tour_customers tc JOIN customers c ON c.id = tc.customer_id WHERE tc.tour_id = ? ORDER BY c.name');
$st->execute([$id]);
$members = $st->fetchAll();

$q = trim($_GET['q'] ?? '');
$candidates = [];
if ($q !== '') {
    $st = db()->prepare("SELECT * FROM customers
        WHERE id NOT IN (SELECT customer_id FROM tour_customers WHERE tour_id = ?)
        AND (name LIKE ? OR phone LIKE ? OR address LIKE ?)
        ORDER BY name LIMIT 50");
    $like = '%' . $q . '%';
    $st->execute([$id, $like, $like, $like]);
    $candidates = $st->fetchAll();
} else {
    $st = db()->prepare("SELECT * FROM customers
        WHERE id NOT IN (SELECT customer_id FROM tour_customers WHERE tour_id = ?)
        ORDER BY id DESC LIMIT 30");
    $st->execute([$id]);
    $candidates = $st->fetchAll();
}

page_head('ویرایش تور', 'tours');
?>

<div class="page-title">
    <h1>✏️ ویرایش تور: <?= esc($tour['name']) ?></h1>
    <a class="btn btn-light" href="tours.php">→ بازگشت به تورها</a>
</div>

<div class="card">
    <h2>مشخصات تور</h2>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="rename">
        <input type="hidden" name="id" value="<?= $id ?>">
        <div class="grid-2">
            <div>
                <label>نام تور</label>
                <input type="text" name="name" required value="<?= esc($tour['name']) ?>">
            </div>
            <div>
                <label>توضیحات</label>
                <input type="text" name="note" value="<?= esc($tour['note'] ?? '') ?>">
            </div>
        </div>
        <button type="submit" class="btn btn-primary">ذخیره</button>
    </form>
</div>

<div class="grid-2 grid-2-top">
    <div class="card">
        <h2>مشتریان تور <span class="badge"><?= count($members) ?></span></h2>
        <?php if (!$members): ?><p class="muted center">این تور هنوز مشتری ندارد.</p><?php endif; ?>
        <div class="list">
        <?php foreach ($members as $c): ?>
            <div class="list-item">
                <div class="list-main">
                    <strong><?= esc($c['name']) ?></strong>
                    <div class="meta">
                        <?php if ($c['phone']): ?><span class="chip">📞 <?= esc($c['phone']) ?></span><?php endif; ?>
                        <?php if ($c['lat'] !== null): ?><span class="chip">📍</span><?php endif; ?>
                        <?php if ($c['address']): ?><span class="chip">🏠 <?= esc($c['address']) ?></span><?php endif; ?>
                    </div>
                </div>
                <div class="list-actions">
                    <form method="post" onsubmit="return confirm('«<?= esc($c['name']) ?>» از این تور حذف شود؟')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="remove_customer">
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <input type="hidden" name="customer_id" value="<?= (int)$c['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-danger">حذف از تور</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
    </div>

    <div class="card">
        <h2>افزودن مشتری به تور</h2>
        <form method="get" class="search-row">
            <input type="hidden" name="id" value="<?= $id ?>">
            <input type="text" name="q" value="<?= esc($q) ?>" placeholder="جستجوی مشتری...">
            <button type="submit" class="btn btn-primary">جستجو</button>
        </form>
        <p class="muted small">💡 برای ثبت مشتری کاملاً جدید داخل این تور، از <a href="customers.php?tour=<?= $id ?>">صفحه مشتریان</a> استفاده کنید.</p>
        <?php if (!$candidates): ?><p class="muted center">مشتری‌ای برای افزودن یافت نشد.</p><?php endif; ?>
        <div class="list">
        <?php foreach ($candidates as $c): ?>
            <div class="list-item">
                <div class="list-main">
                    <strong><?= esc($c['name']) ?></strong>
                    <div class="meta">
                        <?php if ($c['phone']): ?><span class="chip">📞 <?= esc($c['phone']) ?></span><?php endif; ?>
                        <?php if ($c['address']): ?><span class="chip">🏠 <?= esc($c['address']) ?></span><?php endif; ?>
                    </div>
                </div>
                <div class="list-actions">
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add_customer">
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <input type="hidden" name="q" value="<?= esc($q) ?>">
                        <input type="hidden" name="customer_id" value="<?= (int)$c['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-teal">➕ افزودن</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
    </div>
</div>

<?php page_foot('tours'); ?>
