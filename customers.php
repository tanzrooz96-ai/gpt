<?php
require_once __DIR__ . '/includes/header.php';
$u = require_role('admin', 'supervisor');

[$page, $pp, $off] = paginate(30);
$qs = trim((string) ($_GET['q'] ?? ''));

$where = '';
$params = [];
if ($qs !== '') {
    $where = 'WHERE c.name LIKE ? OR c.phone LIKE ?';
    $like = '%' . $qs . '%';
    $params = [$like, $like];
}

$total = (int) qVal("SELECT COUNT(*) FROM customers c $where", $params, 0);
$rows = qAll("SELECT c.*,
                     (SELECT COUNT(*) FROM invoices i WHERE i.customer_id = c.id) AS inv_count,
                     (SELECT MAX(i2.created_at) FROM invoices i2 WHERE i2.customer_id = c.id) AS last_buy
              FROM customers c $where
              ORDER BY c.id DESC LIMIT $pp OFFSET $off", $params);

page_header('مشتریان', ['nav' => 'customers']);
?>

<form method="get" class="row mb">
  <input class="input grow" type="search" name="q" value="<?= h($qs) ?>" placeholder="جست‌وجوی نام یا تلفن…">
  <button class="btn btn-primary" type="submit"><svg class="ic"><use href="#i-search"/></svg></button>
</form>

<p class="meta mb num"><?= fa_digits($total) ?> مشتری</p>

<?php if (!$rows): ?>
<div class="card glass empty-state"><p>مشتری‌ای یافت نشد. مشتریان با اولین فاکتور خودکار ساخته می‌شوند.</p></div>
<?php endif; ?>

<?php foreach ($rows as $c): ?>
<a class="list-item glass" href="<?= BASE_URL ?>/customer.php?id=<?= (int) $c['id'] ?>">
  <div class="grow">
    <div class="list-title"><?= h($c['name']) ?></div>
    <div class="list-sub num"><?= $c['phone'] ? fa_digits(h($c['phone'])) : 'بدون تلفن' ?> · <?= fa_digits($c['inv_count']) ?> فاکتور</div>
  </div>
  <div class="meta num"><?= $c['last_buy'] ? jdate_short($c['last_buy']) : '—' ?></div>
</a>
<?php endforeach; ?>

<?php if ($total > $pp): ?>
<div class="pager">
  <?php if ($page > 1): ?><a class="btn btn-sm btn-ghost" href="?q=<?= urlencode($qs) ?>&page=<?= $page - 1 ?>">قبلی</a><?php endif; ?>
  <span class="num">صفحه <?= fa_digits($page) ?> از <?= fa_digits((int) ceil($total / $pp)) ?></span>
  <?php if ($off + $pp < $total): ?><a class="btn btn-sm btn-ghost" href="?q=<?= urlencode($qs) ?>&page=<?= $page + 1 ?>">بعدی</a><?php endif; ?>
</div>
<?php endif; ?>

<?php page_footer(); ?>
