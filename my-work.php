<?php
require_once __DIR__ . '/includes/header.php';
$u = require_login();

[$page, $pp, $off] = paginate(20);
$type = (int) ($_GET['type'] ?? 0);

$where = 'WHERE i.employee_id = ?';
$params = [$u['id']];
if ($type > 0 && isset(WORK_TYPES[$type])) {
    $where .= ' AND i.work_type = ?';
    $params[] = $type;
}

$total = (int) qVal("SELECT COUNT(*) FROM invoices i $where", $params, 0);
$rows = qAll("SELECT i.*, c.name AS customer_name
              FROM invoices i LEFT JOIN customers c ON c.id = i.customer_id
              $where ORDER BY i.id DESC LIMIT $pp OFFSET $off", $params);

$loadouts = qAll('SELECT l.*, (SELECT COUNT(*) FROM loadout_items li WHERE li.loadout_id = l.id) AS n
                  FROM loadouts l WHERE l.employee_id = ? ORDER BY l.id DESC LIMIT 5', [$u['id']]);

page_header('کارهای من', ['nav' => 'mywork']);
?>

<div class="seg mb">
  <a class="<?= $type === 0 ? 'on' : '' ?>" href="?">همه</a>
  <?php foreach ([1, 2, 3, 5, 6, 7, 8] as $t): ?>
  <a class="<?= $type === $t ? 'on' : '' ?>" href="?type=<?= $t ?>"><?= h(WORK_TYPES[$t]['title']) ?></a>
  <?php endforeach; ?>
</div>

<?php if (!$rows): ?>
  <div class="card glass empty-state"><p>هنوز ثبتی ندارید.</p>
    <a class="btn btn-primary" href="<?= BASE_URL ?>/dashboard.php">ثبت کار جدید</a></div>
<?php endif; ?>

<?php foreach ($rows as $r): ?>
<a class="list-item glass" href="<?= BASE_URL ?>/invoice-view.php?id=<?= (int) $r['id'] ?>">
  <div class="grow">
    <div class="list-title"><?= h($r['customer_name'] ?? '—') ?>
      <span class="badge badge-muted"><?= h(WORK_TYPES[(int) $r['work_type']]['title'] ?? '') ?></span>
    </div>
    <div class="list-sub num"><?= h($r['invoice_no']) ?> · <?= jdate_full($r['created_at']) ?></div>
  </div>
  <div style="text-align:left">
    <div class="num" style="font-weight:700"><?= fa_money($r['total_amount']) ?></div>
    <span class="badge badge-<?= h($r['status']) ?>"><?= STATUS_FA[$r['status']] ?></span>
    <?php if ($r['requires_approval']): ?><span class="badge badge-pending">منتظر تایید</span><?php endif; ?>
  </div>
</a>
<?php endforeach; ?>

<?php if ($total > $pp): ?>
<div class="pager">
  <?php if ($page > 1): ?><a class="btn btn-sm btn-ghost" href="?type=<?= $type ?>&page=<?= $page - 1 ?>">قبلی</a><?php endif; ?>
  <span class="num">صفحه <?= fa_digits($page) ?> از <?= fa_digits((int) ceil($total / $pp)) ?></span>
  <?php if ($off + $pp < $total): ?><a class="btn btn-sm btn-ghost" href="?type=<?= $type ?>&page=<?= $page + 1 ?>">بعدی</a><?php endif; ?>
</div>
<?php endif; ?>

<?php if ($loadouts): ?>
<h2 class="section-title">آخرین بارگیری‌های من</h2>
<?php foreach ($loadouts as $l): ?>
<div class="list-item glass">
  <svg class="ic accent-teal"><use href="#i-box"/></svg>
  <div class="grow">
    <div class="list-title">تحویل به <?= h($l['assignee_name']) ?></div>
    <div class="list-sub num"><?= fa_digits($l['n']) ?> قلم · <?= jdate_full($l['created_at']) ?></div>
  </div>
</div>
<?php endforeach; ?>
<?php endif; ?>

<?php page_footer(); ?>
