<?php
require __DIR__ . '/config.php';
require_admin();

/* ---------- عملیات ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'update') {
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $lat = $_POST['lat'] !== '' ? (float)$_POST['lat'] : null;
        $lng = $_POST['lng'] !== '' ? (float)$_POST['lng'] : null;
        $tourId = (int)($_POST['tour_id'] ?? 0);

        if ($name === '') {
            flash_set('error', 'نام مشتری الزامی است.');
            redirect('customers.php');
        }

        if ($action === 'add') {
            $st = db()->prepare('INSERT INTO customers (name, phone, address, lat, lng, created_at) VALUES (?,?,?,?,?,?)');
            $st->execute([$name, $phone ?: null, $address ?: null, $lat, $lng, now()]);
            $cid = (int)db()->lastInsertId();
            if ($tourId > 0) {
                db()->prepare('INSERT IGNORE INTO tour_customers (tour_id, customer_id) VALUES (?,?)')->execute([$tourId, $cid]);
            }
            log_activity('customer_add', 'افزودن مشتری: ' . $name);
            flash_set('ok', 'مشتری «' . $name . '» ثبت شد. مغازه بعدی!');
            /* تور انتخابی حفظ شود تا ثبت پیاپی مشتریان یک تور سریع باشد */
            redirect('customers.php' . ($tourId > 0 ? '?tour=' . $tourId : ''));
        } else {
            $id = (int)$_POST['id'];
            $st = db()->prepare('UPDATE customers SET name=?, phone=?, address=?, lat=?, lng=? WHERE id=?');
            $st->execute([$name, $phone ?: null, $address ?: null, $lat, $lng, $id]);
            if ($tourId > 0) {
                db()->prepare('INSERT IGNORE INTO tour_customers (tour_id, customer_id) VALUES (?,?)')->execute([$tourId, $id]);
            }
            log_activity('customer_edit', 'ویرایش مشتری: ' . $name);
            flash_set('ok', 'اطلاعات مشتری به‌روزرسانی شد.');
        }
        redirect('customers.php');
    }

    if ($action === 'delete') {
        $id = (int)$_POST['id'];
        $st = db()->prepare('SELECT name FROM customers WHERE id = ?');
        $st->execute([$id]);
        $nm = $st->fetchColumn();
        db()->prepare('DELETE FROM customers WHERE id = ?')->execute([$id]);
        log_activity('customer_delete', 'حذف مشتری: ' . $nm);
        flash_set('ok', 'مشتری حذف شد.');
        redirect('customers.php');
    }
}

/* ---------- داده‌ها ---------- */
$editing = null;
if (!empty($_GET['edit'])) {
    $st = db()->prepare('SELECT * FROM customers WHERE id = ?');
    $st->execute([(int)$_GET['edit']]);
    $editing = $st->fetch() ?: null;
}

$tours = db()->query('SELECT t.id, t.name, (SELECT COUNT(*) FROM tour_customers tc WHERE tc.tour_id = t.id) AS cnt
                      FROM tours t ORDER BY t.id DESC')->fetchAll();

/* تور فعال برای ثبت پیاپی مشتریان در محل */
$activeTourId = (int)($_GET['tour'] ?? 0);
$activeTour = null;
foreach ($tours as $t) {
    if ((int)$t['id'] === $activeTourId) $activeTour = $t;
}

$q = trim($_GET['q'] ?? '');
if ($q !== '') {
    $st = db()->prepare("SELECT * FROM customers WHERE name LIKE ? OR phone LIKE ? OR address LIKE ? ORDER BY id DESC LIMIT 300");
    $like = '%' . $q . '%';
    $st->execute([$like, $like, $like]);
} else {
    $st = db()->query('SELECT * FROM customers ORDER BY id DESC LIMIT 300');
}
$customers = $st->fetchAll();

/* عضویت مشتری‌ها در تورها */
$membership = [];
foreach (db()->query('SELECT tc.customer_id, t.name FROM tour_customers tc JOIN tours t ON t.id = tc.tour_id') as $r) {
    $membership[$r['customer_id']][] = $r['name'];
}

$total = (int)db()->query('SELECT COUNT(*) FROM customers')->fetchColumn();

page_head('مشتریان', 'customers');
?>

<div class="page-title">
    <h1>مشتریان <span class="badge"><?= $total ?></span></h1>
</div>

<div class="card">
    <h2><?= $editing ? '✏️ ویرایش مشتری' : '➕ ثبت مشتری جدید' ?></h2>
    <form method="post" id="customer-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $editing ? 'update' : 'add' ?>">
        <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>

        <?php if ($activeTour && !$editing): ?>
            <div class="flash flash-ok">🚗 حالت ثبت در محل — مشتری‌های جدید مستقیم داخل تور
                «<strong><?= esc($activeTour['name']) ?></strong>» ثبت می‌شوند
                (تا الان <strong><?= (int)$activeTour['cnt'] ?></strong> مشتری).
                <a href="customers.php">توقف</a>
            </div>
        <?php endif; ?>

        <div class="grid-2">
            <div>
                <label>نام مشتری / مغازه <span class="req">*</span></label>
                <input type="text" name="name" required value="<?= esc($editing['name'] ?? '') ?>" placeholder="مثلاً: سوپرمارکت رضا" <?= (!$editing && $activeTour) ? 'autofocus' : '' ?>>
            </div>
            <div>
                <label>تلفن <span class="muted">(اختیاری)</span></label>
                <input type="tel" name="phone" inputmode="tel" value="<?= esc($editing['phone'] ?? '') ?>" placeholder="0912...">
            </div>
        </div>

        <label>آدرس <span class="muted">(اختیاری)</span></label>
        <input type="text" name="address" value="<?= esc($editing['address'] ?? '') ?>" placeholder="خیابان، کوچه، پلاک...">

        <label>لوکیشن <span class="muted">(اختیاری)</span></label>
        <div class="geo-row">
            <input type="hidden" name="lat" id="lat" value="<?= esc($editing['lat'] ?? '') ?>">
            <input type="hidden" name="lng" id="lng" value="<?= esc($editing['lng'] ?? '') ?>">
            <button type="button" class="btn btn-teal" id="btn-geo" onclick="captureLocation()">📍 ثبت لوکیشن فعلی من</button>
            <span id="geo-status" class="geo-status <?= ($editing && $editing['lat'] !== null) ? 'ok' : '' ?>">
                <?= ($editing && $editing['lat'] !== null) ? '✔ لوکیشن ثبت شده' : 'هنوز ثبت نشده' ?>
            </span>
            <?php if ($editing && $editing['lat'] !== null): ?>
                <button type="button" class="btn btn-light btn-sm" onclick="clearLocation()">حذف لوکیشن</button>
            <?php endif; ?>
        </div>

        <?php if ($tours): ?>
        <label>افزودن مستقیم به تور <span class="muted">(اختیاری)</span></label>
        <select name="tour_id">
            <option value="0">— بدون تور —</option>
            <?php foreach ($tours as $t): ?>
                <option value="<?= (int)$t['id'] ?>" <?= $activeTourId === (int)$t['id'] ? 'selected' : '' ?>><?= esc($t['name']) ?> (<?= (int)$t['cnt'] ?> مشتری)</option>
            <?php endforeach; ?>
        </select>
        <p class="muted small">💡 نکته: تور را انتخاب کنید تا پس از هر ثبت، فرم برای مغازه بعدیِ همان تور آماده بماند.</p>
        <?php endif; ?>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?= $editing ? 'ذخیره تغییرات' : 'ثبت مشتری' ?></button>
            <?php if ($editing): ?><a href="customers.php" class="btn btn-light">انصراف</a><?php endif; ?>
        </div>
    </form>
</div>

<div class="card">
    <form method="get" class="search-row">
        <input type="text" name="q" value="<?= esc($q) ?>" placeholder="جستجوی نام، تلفن یا آدرس...">
        <button type="submit" class="btn btn-primary">جستجو</button>
        <?php if ($q !== ''): ?><a href="customers.php" class="btn btn-light">همه</a><?php endif; ?>
    </form>

    <?php if (!$customers): ?>
        <p class="muted center">مشتری‌ای یافت نشد.</p>
    <?php endif; ?>

    <div class="list">
    <?php foreach ($customers as $c): ?>
        <div class="list-item">
            <div class="list-main">
                <strong><?= esc($c['name']) ?></strong>
                <div class="meta">
                    <?php if ($c['phone']): ?><a class="chip chip-link" href="tel:<?= esc($c['phone']) ?>">📞 <?= esc($c['phone']) ?></a><?php endif; ?>
                    <?php if ($c['lat'] !== null): ?><a class="chip chip-link" target="_blank" href="https://maps.google.com/?q=<?= esc($c['lat']) ?>,<?= esc($c['lng']) ?>">📍 نقشه</a><?php endif; ?>
                    <?php if ($c['address']): ?><span class="chip">🏠 <?= esc($c['address']) ?></span><?php endif; ?>
                </div>
                <?php if (!empty($membership[$c['id']])): ?>
                    <div class="meta">
                        <?php foreach ($membership[$c['id']] as $tn): ?><span class="chip chip-tour">🗂 <?= esc($tn) ?></span><?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="meta"><span class="chip chip-warn">بدون تور</span></div>
                <?php endif; ?>
            </div>
            <div class="list-actions">
                <a class="btn btn-sm btn-light" href="customers.php?edit=<?= (int)$c['id'] ?>">ویرایش</a>
                <form method="post" onsubmit="return confirm('مشتری «<?= esc($c['name']) ?>» حذف شود؟ تمام سوابق ویزیت او هم حذف می‌شود.')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-danger">حذف</button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
    </div>
</div>

<?php page_foot('customers'); ?>
