<?php
require __DIR__ . '/config.php';
require_login();

$q = trim($_GET['q'] ?? '');
$results = [];
if ($q !== '') {
    $st = db()->prepare("SELECT * FROM customers WHERE name LIKE ? OR phone LIKE ? OR address LIKE ? ORDER BY name LIMIT 100");
    $like = '%' . $q . '%';
    $st->execute([$like, $like, $like]);
    $results = $st->fetchAll();
    log_activity('search', 'جستجوی مشتری: ' . $q);
}

page_head('جستجوی مشتری', 'search');
?>

<div class="page-title"><h1>🔍 جستجوی مشتری</h1></div>

<div class="card">
    <form method="get" class="search-row">
        <input type="text" name="q" value="<?= esc($q) ?>" placeholder="نام مشتری، تلفن یا آدرس..." autofocus>
        <button type="submit" class="btn btn-primary">جستجو</button>
    </form>
    <p class="muted small">💡 راننده توزیع: اسم مغازه را جستجو کن و روی «📍 مسیریابی» بزن تا در گوگل‌مپ باز شود.</p>
</div>

<?php if ($q !== ''): ?>
<div class="card">
    <h2>نتایج <span class="badge"><?= count($results) ?></span></h2>
    <?php if (!$results): ?><p class="muted center">مشتری‌ای با این مشخصات پیدا نشد.</p><?php endif; ?>
    <div class="list">
    <?php foreach ($results as $c): ?>
        <div class="list-item">
            <div class="list-main">
                <strong><?= esc($c['name']) ?></strong>
                <?php if ($c['address']): ?><div class="muted small">🏠 <?= esc($c['address']) ?></div><?php endif; ?>
            </div>
            <div class="list-actions">
                <?php if ($c['phone']): ?>
                    <a class="btn btn-sm btn-teal" href="tel:<?= esc($c['phone']) ?>">📞 تماس</a>
                <?php endif; ?>
                <?php if ($c['lat'] !== null): ?>
                    <a class="btn btn-sm btn-primary" target="_blank" href="https://maps.google.com/?q=<?= esc($c['lat']) ?>,<?= esc($c['lng']) ?>">📍 مسیریابی</a>
                <?php else: ?>
                    <span class="chip chip-warn">بدون لوکیشن</span>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<?php page_foot('search'); ?>
