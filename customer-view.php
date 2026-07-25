<?php
/** پرونده مشتری — مشخصات، مانده حساب و تاریخچه کامل خرید. */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';
require APP_ROOT . '/includes/invoice_service.php';

Auth::requireLogin();
Auth::requireFeature('feature_customers');

$id = inputInt('id', 0);
$c  = DB::one('SELECT * FROM customers WHERE id = ? LIMIT 1', [$id]);

if (!$c) {
    http_response_code(404);
    layout_header('یافت نشد', ['back' => 'customers.php']);
    empty_state('این مشتری وجود ندارد یا حذف شده است.', 'users');
    layout_footer();
    exit;
}

// کارمند فقط به پرونده مشتری‌های خودش دسترسی دارد
if (!Auth::can('customer.view.all')) {
    $mine = DB::scalar(
        'SELECT 1 FROM invoices WHERE customer_id = ? AND employee_id = ? LIMIT 1',
        [$id, Auth::id()]
    );
    if (!$mine) {
        Audit::log('access_denied', 'customer', $id);
        http_response_code(403);
        require APP_ROOT . '/pages/_403.php';
        exit;
    }
}

// ---------------------------------------------------------------------
// ویرایش
// ---------------------------------------------------------------------
if (isPost()) {
    Auth::requireCan('customer.edit');
    Csrf::verify();

    $name = trim((string)input('name', ''));
    if ($name === '') {
        flash('error', 'نام مشتری الزامی است.');
    } else {
        DB::update('customers', [
            'name'       => mb_substr($name, 0, 160, 'UTF-8'),
            'phone'      => InvoiceService::normalizePhone(input('phone', '')),
            'address'    => trim((string)input('address', '')) === ''
                ? null : mb_substr(trim((string)input('address', '')), 0, 400, 'UTF-8'),
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$id]);
        Audit::log('customer_update', 'customer', $id, ['name' => $name]);
        flash('success', 'اطلاعات مشتری به‌روز شد.');
    }
    redirect('customer-view.php?id=' . $id);
}

// ---------------------------------------------------------------------
// آمار و تاریخچه
// ---------------------------------------------------------------------
[$ownWhere, $ownParams] = Auth::ownershipFilter('i.employee_id');

$stats = DB::one(
    "SELECT COUNT(*) AS cnt,
            COALESCE(SUM(i.total), 0)       AS total,
            COALESCE(SUM(i.paid_amount), 0) AS paid
     FROM invoices i
     WHERE i.customer_id = ? AND i.status <> 'cancelled' AND $ownWhere",
    array_merge([$id], $ownParams)
) ?: ['cnt' => 0, 'total' => 0, 'paid' => 0];

$pg    = paginate(20);
$total = (int)DB::scalar(
    "SELECT COUNT(*) FROM invoices i WHERE i.customer_id = ? AND $ownWhere",
    array_merge([$id], $ownParams)
);

$invoices = DB::all(
    "SELECT i.id, i.invoice_no, i.task_type, i.total, i.paid_amount, i.balance_due,
            i.status, i.created_at, u.full_name AS employee
     FROM invoices i
     JOIN users u ON u.id = i.employee_id
     WHERE i.customer_id = ? AND $ownWhere
     ORDER BY i.created_at DESC, i.id DESC
     LIMIT {$pg['perPage']} OFFSET {$pg['offset']}",
    array_merge([$id], $ownParams)
);

$debt = (float)$c['balance_due'];

$actions = Auth::can('customer.edit')
    ? '<button type="button" class="icon-btn" id="btnEdit" aria-label="ویرایش مشتری">' . icon('edit') . '</button>'
    : '';

layout_header($c['name'], ['back' => 'customers.php', 'actions' => $actions]);
?>

<div class="card">
  <div class="row" style="align-items:center">
    <span class="avatar" style="width:52px;height:52px;flex:0 0 52px;font-size:1.2rem">
      <?= e(mb_substr($c['name'], 0, 1, 'UTF-8')) ?>
    </span>
    <div class="col">
      <h2 style="margin-bottom:2px"><?= e($c['name']) ?></h2>
      <div class="small faint">
        <?php if ($c['phone']): ?>
          <a href="tel:<?= e($c['phone']) ?>"><?= e(Jalali::faDigits($c['phone'])) ?></a>
        <?php else: ?>
          بدون شماره تماس
        <?php endif; ?>
      </div>
    </div>
  </div>

  <?php if ($c['address']): ?>
    <p class="small muted mt-3" style="margin-bottom:0">
      <?= icon('store') ?> <?= e($c['address']) ?>
    </p>
  <?php endif; ?>
</div>

<div class="stat-grid">
  <div class="stat">
    <div class="stat-label">تعداد فاکتور</div>
    <div class="stat-value"><?= faNum($stats['cnt']) ?></div>
  </div>
  <div class="stat gold">
    <div class="stat-label">جمع خرید</div>
    <div class="stat-value"><?= money($stats['total']) ?><span class="stat-unit">تومان</span></div>
  </div>
  <div class="stat green">
    <div class="stat-label">جمع پرداختی</div>
    <div class="stat-value"><?= money($stats['paid']) ?><span class="stat-unit">تومان</span></div>
  </div>
  <div class="stat <?= $debt > 0 ? 'red' : 'teal' ?>">
    <div class="stat-label"><?= $debt < 0 ? 'بستانکار' : 'مانده بدهی' ?></div>
    <div class="stat-value"><?= money(abs($debt)) ?><span class="stat-unit">تومان</span></div>
    <?php if ($debt > 0 && $c['debt_since']): ?>
      <div class="stat-sub">از <?= e(Jalali::long($c['debt_since'])) ?></div>
    <?php endif; ?>
  </div>
</div>

<?php if ($debt > 0 && Auth::can('invoice.create')): ?>
  <a class="btn btn-teal btn-block mb-4" href="<?= e(url('task.php?type=6')) ?>">
    <?= icon('wallet') ?> دریافت پول بابت بدهی
  </a>
<?php endif; ?>

<div class="section-title">تاریخچه خرید</div>

<?php if (!$invoices): ?>
  <div class="card"><?php empty_state('هنوز فاکتوری برای این مشتری ثبت نشده است.', 'receipt'); ?></div>
<?php else: ?>
  <div class="card flush">
    <?php foreach ($invoices as $i): ?>
      <a class="list-row" href="<?= e(url('invoice-view.php?id=' . (int)$i['id'])) ?>">
        <span class="main">
          <span class="title">
            <?= e(taskLabel((int)$i['task_type'])) ?>
            <span class="faint xsmall"><?= e(Jalali::faDigits($i['invoice_no'])) ?></span>
          </span>
          <span class="meta">
            <span><?= e(Jalali::dateTime($i['created_at'])) ?></span>
            <?php if (Auth::can('invoice.view.all')): ?>
              <span><?= e($i['employee']) ?></span>
            <?php endif; ?>
          </span>
        </span>
        <span class="trail">
          <span class="num bold"><?= money($i['total']) ?></span><br>
          <?= status_badge($i['status']) ?>
        </span>
      </a>
    <?php endforeach; ?>
  </div>

  <?= renderPagination($total, $pg['page'], $pg['perPage']) ?>
<?php endif; ?>

<?php if (Auth::can('customer.edit')): ?>
<div class="modal-backdrop" id="editModal" role="dialog" aria-modal="true" aria-labelledby="editTitle">
  <form class="modal" method="post" data-once>
    <?= Csrf::field() ?>
    <div class="modal-grip"></div>
    <div class="modal-head">
      <h3 id="editTitle">ویرایش مشتری</h3>
      <button type="button" class="icon-btn" data-close aria-label="بستن"><?= icon('x') ?></button>
    </div>
    <div class="modal-body">
      <div class="field">
        <label for="eName">نام مشتری <span class="req">*</span></label>
        <input id="eName" name="name" required maxlength="160" value="<?= e($c['name']) ?>">
      </div>
      <div class="field">
        <label for="ePhone">تلفن</label>
        <input id="ePhone" name="phone" type="tel" maxlength="20" dir="ltr" style="text-align:left"
               value="<?= e($c['phone']) ?>">
      </div>
      <div class="field">
        <label for="eAddress">آدرس</label>
        <textarea id="eAddress" name="address" maxlength="400"><?= e($c['address']) ?></textarea>
      </div>
    </div>
    <div class="modal-foot">
      <button type="button" class="btn btn-ghost" data-close>انصراف</button>
      <button type="submit" class="btn btn-primary">ذخیره</button>
    </div>
  </form>
</div>
<script<?= nonceAttr() ?>>
document.getElementById('btnEdit').addEventListener('click', () => App.openModal('editModal'));
</script>
<?php endif; ?>

<?php layout_footer();
