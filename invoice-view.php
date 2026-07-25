<?php
require_once __DIR__ . '/includes/header.php';
$u = require_login();

$id = (int) ($_GET['id'] ?? 0);
$inv = qOne('SELECT i.*, c.name AS customer_name, c.phone AS customer_phone, c.address AS customer_address,
                    us.full_name AS employee_name, ap.full_name AS approver_name
             FROM invoices i
             LEFT JOIN customers c ON c.id = i.customer_id
             JOIN users us ON us.id = i.employee_id
             LEFT JOIN users ap ON ap.id = i.approved_by
             WHERE i.id = ?', [$id]);

if (!$inv || ($u['role'] === 'employee' && (int) $inv['employee_id'] !== $u['id'])) {
    page_header('یافت نشد', ['back' => 'dashboard.php']);
    echo '<div class="card glass empty-state"><p>فاکتور یافت نشد.</p></div>';
    page_footer();
    exit;
}

$items = qAll('SELECT * FROM invoice_items WHERE invoice_id = ?', [$id]);
$pays = qAll('SELECT method, amount, kind FROM payments WHERE invoice_id = ?', [$id]);
$isMgr = in_array($u['role'], ['admin', 'supervisor'], true);

page_header('فاکتور ' . $inv['invoice_no'], ['back' => $u['role'] === 'employee' ? 'my-work.php' : 'orders.php']);
?>

<div class="card glass mb">
  <div class="row" style="justify-content:space-between;margin-bottom:8px">
    <span class="badge badge-muted"><?= h(WORK_TYPES[(int) $inv['work_type']]['title'] ?? '') ?></span>
    <span class="badge badge-<?= h($inv['status']) ?>"><?= STATUS_FA[$inv['status']] ?></span>
  </div>
  <?php if ($inv['requires_approval'] && $inv['status'] === 'pending'): ?>
  <div class="badge badge-pending mb" style="display:block;text-align:center;padding:8px">نیازمند تایید سرپرست (خارج از حدود مجاز)</div>
  <?php endif; ?>

  <div class="line-row"><div class="line-name">مشتری</div>
    <div style="text-align:left"><b><?= h($inv['customer_name'] ?? '—') ?></b>
      <?php if ($inv['customer_phone']): ?><div class="meta num"><?= fa_digits(h($inv['customer_phone'])) ?></div><?php endif; ?>
    </div>
  </div>
  <div class="line-row"><div class="line-name">ثبت‌کننده</div><span><?= h($inv['employee_name']) ?></span></div>
  <div class="line-row"><div class="line-name">تاریخ ثبت</div><span class="num"><?= jdate_full($inv['created_at']) ?></span></div>
  <?php if ((int) $inv['total_amount'] > 0 || $items): ?>
  <div class="line-row"><div class="line-name">زمان ارسال</div><span><?= DELIVERY_FA[$inv['delivery']] ?></span></div>
  <?php endif; ?>
  <?php if ($inv['approver_name']): ?>
  <div class="line-row"><div class="line-name">بررسی توسط</div><span><?= h($inv['approver_name']) ?></span></div>
  <?php endif; ?>
</div>

<?php if ($items): ?>
<div class="card glass mb">
  <h3 style="font-size:.92rem;margin-bottom:8px">اقلام</h3>
  <?php foreach ($items as $it): ?>
  <div class="line-row">
    <div class="line-name"><?= h($it['product_name']) ?>
      <div class="line-qty num"><?= fa_digits($it['qty']) ?> × <?= fa_money($it['unit_price']) ?></div>
    </div>
    <span class="num"><?= fa_money($it['line_total']) ?></span>
  </div>
  <?php endforeach; ?>
  <div class="total-bar"><span>جمع کل</span><span class="num accent-amber"><?= fa_money($inv['total_amount']) ?> تومان</span></div>
</div>
<?php endif; ?>

<div class="card glass mb">
  <h3 style="font-size:.92rem;margin-bottom:8px">پرداخت</h3>
  <?php foreach ($pays as $p): ?>
  <div class="line-row">
    <div class="line-name"><?= METHOD_FA[$p['method']] ?><?= $p['kind'] === 'debt' ? ' <span class="badge badge-gold">بابت بدهی</span>' : '' ?></div>
    <span class="num accent-green"><?= fa_money($p['amount']) ?></span>
  </div>
  <?php endforeach; ?>
  <?php if (!$pays): ?><p class="hint">پرداختی ثبت نشده.</p><?php endif; ?>
  <?php if ((int) $inv['debt_amount'] > 0): ?>
  <div class="line-row"><div class="line-name">مانده (بدهی مشتری)</div><span class="num accent-teal"><?= fa_money($inv['debt_amount']) ?></span></div>
  <?php endif; ?>
  <?php if ((int) $inv['discount_amount'] > 0): ?>
  <div class="line-row"><div class="line-name">تخفیف</div><span class="num accent-red"><?= fa_money($inv['discount_amount']) ?></span></div>
  <?php endif; ?>
  <?php if ((int) $inv['points_total'] > 0): ?>
  <div class="line-row"><div class="line-name">امتیاز فاکتور</div><span class="num accent-gold"><?= fa_digits($inv['points_total']) ?></span></div>
  <?php endif; ?>
</div>

<?php if ($inv['notes']): ?>
<div class="card glass mb"><h3 style="font-size:.92rem;margin-bottom:6px">توضیحات</h3>
  <p style="font-size:.88rem;color:var(--text-dim)"><?= nl2br(h($inv['notes'])) ?></p></div>
<?php endif; ?>

<?php if ($isMgr && $inv['status'] === 'pending'): ?>
<div class="row">
  <button class="btn btn-teal grow" data-status="sent">ارسال شد</button>
  <button class="btn btn-danger grow" data-status="canceled">لغو شد</button>
</div>
<script>
document.addEventListener('click', function (e) {
  var b = e.target.closest('button[data-status]');
  if (!b) return;
  App.confirm('وضعیت فاکتور تغییر کند؟', { danger: b.dataset.status === 'canceled' }).then(function (yes) {
    if (!yes) return;
    App.api('/api/invoices.php', { json: { action: 'status', id: <?= (int) $inv['id'] ?>, status: b.dataset.status } })
      .then(function () { location.reload(); })
      .catch(function (err) { App.toast(err.message, 'err'); });
  });
});
</script>
<?php endif; ?>

<?php page_footer(); ?>
