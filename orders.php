<?php
require_once __DIR__ . '/includes/header.php';
$u = require_role('admin', 'supervisor');

[$page, $pp, $off] = paginate(20);
$status = in_array($_GET['status'] ?? '', array_keys(STATUS_FA), true) ? $_GET['status'] : '';
$emp = (int) ($_GET['employee_id'] ?? 0);

$where = [];
$params = [];
if ($status !== '') {
    $where[] = 'i.status = ?';
    $params[] = $status;
}
if ($emp > 0) {
    $where[] = 'i.employee_id = ?';
    $params[] = $emp;
}
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total = (int) qVal("SELECT COUNT(*) FROM invoices i $w", $params, 0);
$rows = qAll("SELECT i.*, c.name AS customer_name, us.full_name AS employee_name
              FROM invoices i
              LEFT JOIN customers c ON c.id = i.customer_id
              JOIN users us ON us.id = i.employee_id
              $w ORDER BY i.id DESC LIMIT $pp OFFSET $off", $params);

$employees = qAll("SELECT id, full_name FROM users WHERE role = 'employee' AND is_active = 1 ORDER BY full_name");

page_header('سفارش‌ها', ['nav' => 'orders']);
$qsBase = 'status=' . urlencode($status) . '&employee_id=' . $emp;
?>

<div class="seg mb">
  <a class="<?= $status === '' ? 'on' : '' ?>" href="?employee_id=<?= $emp ?>">همه</a>
  <?php foreach (STATUS_FA as $k => $fa): ?>
  <a class="<?= $status === $k ? 'on' : '' ?>" href="?status=<?= $k ?>&employee_id=<?= $emp ?>"><?= $fa ?></a>
  <?php endforeach; ?>
</div>

<form method="get" class="row mb">
  <input type="hidden" name="status" value="<?= h($status) ?>">
  <select class="input grow" name="employee_id" onchange="this.form.submit()">
    <option value="0">همه‌ی کارمندان</option>
    <?php foreach ($employees as $e): ?>
    <option value="<?= (int) $e['id'] ?>" <?= $emp === (int) $e['id'] ? 'selected' : '' ?>><?= h($e['full_name']) ?></option>
    <?php endforeach; ?>
  </select>
</form>

<?php if (!$rows): ?>
<div class="card glass empty-state"><p>سفارشی یافت نشد.</p></div>
<?php endif; ?>

<?php foreach ($rows as $r): ?>
<div class="list-item glass" style="flex-wrap:wrap">
  <a class="grow" style="min-width:180px" href="<?= BASE_URL ?>/invoice-view.php?id=<?= (int) $r['id'] ?>">
    <div class="list-title"><?= h($r['customer_name'] ?? '—') ?>
      <?php if ($r['requires_approval'] && $r['status'] === 'pending'): ?>
        <span class="badge badge-pending">نیازمند تایید</span>
      <?php endif; ?>
      <?php if ($r['delivery'] === 'urgent'): ?><span class="badge badge-red">فوری</span><?php endif; ?>
      <?php if ($r['delivery'] === 'tomorrow'): ?><span class="badge badge-muted">فردا</span><?php endif; ?>
    </div>
    <div class="list-sub num"><?= h($r['invoice_no']) ?> · <?= h($r['employee_name']) ?> · <?= h(WORK_TYPES[(int) $r['work_type']]['title'] ?? '') ?> · <?= jdate_full($r['created_at']) ?></div>
  </a>
  <div style="text-align:left">
    <div class="num" style="font-weight:700"><?= fa_money($r['total_amount']) ?></div>
    <span class="badge badge-<?= h($r['status']) ?>"><?= STATUS_FA[$r['status']] ?></span>
  </div>
  <?php if ($r['status'] === 'pending'): ?>
  <div class="row" style="width:100%;margin-top:6px">
    <button class="btn btn-sm btn-teal grow" data-status="sent" data-id="<?= (int) $r['id'] ?>">ارسال شد</button>
    <button class="btn btn-sm btn-danger grow" data-status="canceled" data-id="<?= (int) $r['id'] ?>">لغو شد</button>
  </div>
  <?php endif; ?>
</div>
<?php endforeach; ?>

<?php if ($total > $pp): ?>
<div class="pager">
  <?php if ($page > 1): ?><a class="btn btn-sm btn-ghost" href="?<?= $qsBase ?>&page=<?= $page - 1 ?>">قبلی</a><?php endif; ?>
  <span class="num">صفحه <?= fa_digits($page) ?> از <?= fa_digits((int) ceil($total / $pp)) ?></span>
  <?php if ($off + $pp < $total): ?><a class="btn btn-sm btn-ghost" href="?<?= $qsBase ?>&page=<?= $page + 1 ?>">بعدی</a><?php endif; ?>
</div>
<?php endif; ?>

<script>
document.addEventListener('click', function (e) {
  var b = e.target.closest('button[data-status]');
  if (!b) return;
  var label = b.dataset.status === 'sent' ? 'ارسال شد' : 'لغو شد';
  App.confirm('وضعیت سفارش به «' + label + '» تغییر کند؟', { danger: b.dataset.status === 'canceled' })
    .then(function (yes) {
      if (!yes) return;
      App.api('/api/invoices.php', { json: { action: 'status', id: parseInt(b.dataset.id, 10), status: b.dataset.status } })
        .then(function () { location.reload(); })
        .catch(function (err) { App.toast(err.message, 'err'); });
    });
});
</script>

<?php page_footer(); ?>
