<?php
require_once __DIR__ . '/includes/header.php';
$u = require_role('admin', 'supervisor');

$id = (int) ($_GET['id'] ?? 0);
$c = qOne('SELECT * FROM customers WHERE id = ?', [$id]);
if (!$c) {
    page_header('یافت نشد', ['back' => 'customers.php']);
    echo '<div class="card glass empty-state"><p>مشتری یافت نشد.</p></div>';
    page_footer();
    exit;
}

$totalBuy = (int) qVal("SELECT COALESCE(SUM(total_amount),0) FROM invoices WHERE customer_id = ? AND status <> 'canceled'", [$id], 0);
$debtRaw  = (int) qVal("SELECT COALESCE(SUM(debt_amount),0) FROM invoices WHERE customer_id = ? AND status <> 'canceled'", [$id], 0);
$settled  = (int) qVal("SELECT COALESCE(SUM(amount),0) FROM payments WHERE customer_id = ? AND kind = 'debt'", [$id], 0);
$debt = $debtRaw - $settled;
$oldestDebt = $debt > 0
    ? qVal("SELECT MIN(created_at) FROM invoices WHERE customer_id = ? AND debt_amount > 0 AND status <> 'canceled'", [$id])
    : null;

[$page, $pp, $off] = paginate(20);
$total = (int) qVal('SELECT COUNT(*) FROM invoices WHERE customer_id = ?', [$id], 0);
$rows = qAll("SELECT i.*, us.full_name AS employee_name
              FROM invoices i JOIN users us ON us.id = i.employee_id
              WHERE i.customer_id = ? ORDER BY i.id DESC LIMIT $pp OFFSET $off", [$id]);

page_header($c['name'], ['back' => 'customers.php', 'nav' => 'customers']);
?>

<div class="card glass mb">
  <div class="line-row"><div class="line-name">تلفن</div><span class="num"><?= $c['phone'] ? fa_digits(h($c['phone'])) : '—' ?></span></div>
  <div class="line-row"><div class="line-name">آدرس</div><span style="max-width:60%;white-space:normal;text-align:left"><?= $c['address'] ? h($c['address']) : '—' ?></span></div>
  <div class="line-row"><div class="line-name">مشتری از</div><span class="num"><?= jdate_short($c['created_at']) ?></span></div>
  <button class="btn btn-sm btn-ghost mt" id="edit-c"><svg class="ic"><use href="#i-edit"/></svg> ویرایش اطلاعات</button>
</div>

<div class="stats-row">
  <div class="stat-card glass">
    <div class="stat-label">مجموع خرید</div>
    <div class="stat-value num"><?= fa_money($totalBuy) ?> <small>تومان</small></div>
  </div>
  <div class="stat-card glass">
    <div class="stat-label">بدهی فعلی</div>
    <div class="stat-value num <?= $debt > 0 ? 'accent-red' : 'accent-green' ?>"><?= fa_money(max(0, $debt)) ?> <small>تومان</small></div>
    <?php if ($oldestDebt): ?><div class="stat-sub num">از <?= jdate_short($oldestDebt) ?></div><?php endif; ?>
    <?php if ($debt < 0): ?><div class="stat-sub accent-green num">بستانکار: <?= fa_money(-$debt) ?></div><?php endif; ?>
  </div>
</div>

<h2 class="section-title">تاریخچه‌ی کامل (<?= fa_digits($total) ?> رکورد)</h2>

<?php foreach ($rows as $r): ?>
<a class="list-item glass" href="<?= BASE_URL ?>/invoice-view.php?id=<?= (int) $r['id'] ?>">
  <div class="grow">
    <div class="list-title num"><?= h($r['invoice_no']) ?>
      <span class="badge badge-muted"><?= h(WORK_TYPES[(int) $r['work_type']]['title'] ?? '') ?></span>
    </div>
    <div class="list-sub num"><?= h($r['employee_name']) ?> · <?= jdate_full($r['created_at']) ?></div>
  </div>
  <div style="text-align:left">
    <div class="num" style="font-weight:700"><?= fa_money($r['total_amount']) ?></div>
    <span class="badge badge-<?= h($r['status']) ?>"><?= STATUS_FA[$r['status']] ?></span>
  </div>
</a>
<?php endforeach; ?>

<?php if ($total > $pp): ?>
<div class="pager">
  <?php if ($page > 1): ?><a class="btn btn-sm btn-ghost" href="?id=<?= $id ?>&page=<?= $page - 1 ?>">قبلی</a><?php endif; ?>
  <span class="num">صفحه <?= fa_digits($page) ?> از <?= fa_digits((int) ceil($total / $pp)) ?></span>
  <?php if ($off + $pp < $total): ?><a class="btn btn-sm btn-ghost" href="?id=<?= $id ?>&page=<?= $page + 1 ?>">بعدی</a><?php endif; ?>
</div>
<?php endif; ?>

<script>
document.getElementById('edit-c').addEventListener('click', function () {
  var wrap = document.createElement('div');
  wrap.innerHTML = '<h3>ویرایش مشتری</h3>' +
    '<div class="field"><label>نام</label><input class="input" id="ec-name" value="<?= h($c['name']) ?>"></div>' +
    '<div class="field"><label>تلفن</label><input class="input input-num" id="ec-phone" value="<?= h($c['phone'] ?? '') ?>"></div>' +
    '<div class="field"><label>آدرس</label><input class="input" id="ec-addr" value="<?= h($c['address'] ?? '') ?>"></div>' +
    '<div class="modal-actions"><button class="btn btn-ghost" data-no>انصراف</button>' +
    '<button class="btn btn-primary" data-yes>ذخیره</button></div>';
  var m = App.openModal(wrap);
  wrap.querySelector('[data-no]').addEventListener('click', function () { m.close(); });
  wrap.querySelector('[data-yes]').addEventListener('click', function () {
    App.api('/api/customers.php', { json: {
      id: <?= $id ?>,
      name: wrap.querySelector('#ec-name').value,
      phone: Jalali.enDigits(wrap.querySelector('#ec-phone').value),
      address: wrap.querySelector('#ec-addr').value
    }}).then(function () { location.reload(); })
      .catch(function (err) { App.toast(err.message, 'err'); });
  });
});
</script>

<?php page_footer(); ?>
