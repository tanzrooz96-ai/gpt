<?php
/** نمایش و چاپ رسید فاکتور + تغییر وضعیت توسط سرپرست. */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';
require APP_ROOT . '/includes/invoice_service.php';

Auth::requireLogin();

$id  = inputInt('id', 0);
$inv = DB::one(
    'SELECT i.*, c.name AS customer_name, c.phone AS customer_phone,
            c.address AS customer_address, c.balance_due AS customer_debt,
            u.full_name AS employee_name,
            su.full_name AS status_by_name, ap.full_name AS approved_by_name
     FROM invoices i
     JOIN customers c  ON c.id = i.customer_id
     JOIN users u      ON u.id = i.employee_id
     LEFT JOIN users su ON su.id = i.status_changed_by
     LEFT JOIN users ap ON ap.id = i.approved_by
     WHERE i.id = ? LIMIT 1',
    [$id]
);

if (!$inv) {
    http_response_code(404);
    layout_header('یافت نشد', ['back' => 'invoices.php']);
    empty_state('این فاکتور وجود ندارد.', 'receipt');
    layout_footer();
    exit;
}

// کارمند فقط فاکتور خودش
if (!Auth::can('invoice.view.all') && (int)$inv['employee_id'] !== (int)Auth::id()) {
    Audit::log('access_denied', 'invoice', $id);
    http_response_code(403);
    require APP_ROOT . '/pages/_403.php';
    exit;
}

// ---------------------------------------------------------------------
// تغییر وضعیت / تایید
// ---------------------------------------------------------------------
if (isPost()) {
    Csrf::verify();
    $action = (string)input('action', '');

    try {
        if ($action === 'status') {
            Auth::requireCan('invoice.status.change');
            InvoiceService::changeStatus($id, (string)input('status', ''), (int)Auth::id());
            flash('success', 'وضعیت سفارش به‌روز شد.');
        } elseif ($action === 'approve') {
            Auth::requireCan('invoice.approve');
            InvoiceService::approve($id, (int)Auth::id());
            flash('success', 'فاکتور تایید شد.');
        }
    } catch (InvoiceException $e) {
        flash('error', $e->getMessage());
    }
    redirect('invoice-view.php?id=' . $id);
}

$items    = DB::all('SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY id LIMIT 500', [$id]);
$payments = DB::all('SELECT * FROM payments WHERE invoice_id = ? ORDER BY id LIMIT 50', [$id]);

$actions = '<button type="button" class="icon-btn no-print" onclick="window.print()" aria-label="چاپ رسید">'
         . icon('print') . '</button>';

layout_header('فاکتور ' . Jalali::faDigits($inv['invoice_no']), [
    'back'    => 'invoices.php',
    'actions' => $actions,
    'narrow'  => true,
]);
?>

<?php if ((int)$inv['requires_approval'] === 1 && !$inv['approved_at']): ?>
  <div class="alert warning no-print">
    <?= icon('alert') ?>
    <div>
      این فاکتور از سقف تخفیف یا کف قیمت تعیین‌شده عبور کرده و نیاز به تایید سرپرست دارد.
      <?php if (Auth::can('invoice.approve')): ?>
        <form method="post" style="margin-top:10px">
          <?= Csrf::field() ?>
          <input type="hidden" name="action" value="approve">
          <button class="btn btn-primary btn-sm" type="submit"><?= icon('check') ?> تایید می‌کنم</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
<?php elseif ($inv['approved_at']): ?>
  <div class="alert success no-print">
    <?= icon('check') ?>
    <div>تایید شده توسط <?= e($inv['approved_by_name']) ?> — <?= e(Jalali::dateTime($inv['approved_at'])) ?></div>
  </div>
<?php endif; ?>

<div class="card">
  <div class="receipt">

    <div class="r-head">
      <h2 style="margin-bottom:2px"><?= e(App::get('company_name', 'سامانه پخش')) ?></h2>
      <div class="small faint"><?= e(taskLabel((int)$inv['task_type'])) ?></div>
      <div class="bold gold mt-2 num"><?= e(Jalali::faDigits($inv['invoice_no'])) ?></div>
      <div class="small faint"><?= e(Jalali::full($inv['created_at'])) ?> — ساعت <?= e(Jalali::format('H:i', $inv['created_at'])) ?></div>
      <div class="mt-2"><?= status_badge($inv['status']) ?></div>
    </div>

    <div class="r-line"><span class="lbl">مشتری</span><span class="bold"><?= e($inv['customer_name']) ?></span></div>
    <?php if ($inv['customer_phone']): ?>
      <div class="r-line"><span class="lbl">تلفن</span><span class="num"><?= e(Jalali::faDigits($inv['customer_phone'])) ?></span></div>
    <?php endif; ?>
    <?php if ($inv['customer_address']): ?>
      <div class="r-line"><span class="lbl">آدرس</span><span style="text-align:left;max-width:60%"><?= e($inv['customer_address']) ?></span></div>
    <?php endif; ?>
    <div class="r-line"><span class="lbl">ثبت‌کننده</span><span><?= e($inv['employee_name']) ?></span></div>
    <div class="r-line"><span class="lbl">زمان ارسال</span><span><?= e(DELIVERY_TYPES[$inv['delivery_type']] ?? '—') ?></span></div>

    <?php if ($items): ?>
      <div class="section-title">اقلام</div>
      <div class="table-wrap">
        <table class="data">
          <thead><tr><th>کالا</th><th>تعداد</th><th>قیمت واحد</th><th>جمع</th></tr></thead>
          <tbody>
            <?php foreach ($items as $it): ?>
              <tr>
                <td class="wrap"><?= e($it['product_name']) ?></td>
                <td class="num"><?= faNum($it['qty']) ?></td>
                <td class="num"><?= money($it['unit_price']) ?></td>
                <td class="num bold"><?= money($it['line_total']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php elseif (!taskIsPaymentOnly((int)$inv['task_type'])): ?>
      <p class="small faint center mt-3">این ویزیت بدون ثبت سفارش کالا ذخیره شده است.</p>
    <?php endif; ?>

    <div class="section-title">مبالغ</div>
    <?php if ((float)$inv['subtotal'] > 0): ?>
      <div class="r-line"><span class="lbl">جمع اقلام</span><span class="num"><?= toman($inv['subtotal']) ?></span></div>
    <?php endif; ?>
    <?php if ((float)$inv['discount'] > 0): ?>
      <div class="r-line"><span class="lbl">تخفیف</span><span class="num amber">−<?= toman($inv['discount']) ?></span></div>
    <?php endif; ?>

    <?php foreach ($payments as $p): ?>
      <div class="r-line">
        <span class="lbl">پرداخت <?= e(PAYMENT_METHODS[$p['method']] ?? $p['method']) ?>
          <?php if ($p['ref_no']): ?><span class="xsmall faint">(<?= e(Jalali::faDigits($p['ref_no'])) ?>)</span><?php endif; ?>
        </span>
        <span class="num green"><?= toman($p['amount']) ?></span>
      </div>
    <?php endforeach; ?>

    <?php if (!$payments): ?>
      <div class="r-line"><span class="lbl">پرداخت</span><span class="faint">بدون پرداخت</span></div>
    <?php endif; ?>

    <?php if (taskIsPaymentOnly((int)$inv['task_type'])): ?>
      <div class="r-line total"><span>دریافت شده</span><span class="num"><?= toman($inv['paid_amount']) ?></span></div>
      <div class="r-line"><span class="lbl">مانده بدهی فعلی مشتری</span>
        <span class="num bold"><?= toman($inv['customer_debt']) ?></span></div>
    <?php else: ?>
      <div class="r-line total"><span>مبلغ فاکتور</span><span class="num"><?= toman($inv['total']) ?></span></div>
      <?php if ((float)$inv['balance_due'] > 0): ?>
        <div class="r-line"><span class="lbl">مانده حساب این فاکتور</span>
          <span class="num bold red"><?= toman($inv['balance_due']) ?></span></div>
      <?php endif; ?>
    <?php endif; ?>

    <?php if ((int)$inv['points_earned'] > 0): ?>
      <div class="r-line"><span class="lbl">امتیاز کسب‌شده</span>
        <span class="num gold"><?= faNum($inv['points_earned']) ?></span></div>
    <?php endif; ?>

    <?php if ($inv['note']): ?>
      <div class="section-title">توضیحات</div>
      <p class="small"><?= nl2br(e($inv['note'])) ?></p>
    <?php endif; ?>

    <?php if ($inv['status_changed_at']): ?>
      <p class="xsmall faint center mt-4" style="margin-bottom:0">
        وضعیت توسط <?= e($inv['status_by_name']) ?> در <?= e(Jalali::dateTime($inv['status_changed_at'])) ?> تغییر کرد.
      </p>
    <?php endif; ?>

  </div>
</div>

<?php if (Auth::can('invoice.status.change')): ?>
  <div class="card no-print">
    <div class="card-head"><h3>تغییر وضعیت سفارش</h3></div>
    <div class="btn-row">
      <?php foreach (ORDER_STATUS as $k => $label): ?>
        <form method="post" style="flex:1;min-width:120px">
          <?= Csrf::field() ?>
          <input type="hidden" name="action" value="status">
          <input type="hidden" name="status" value="<?= e($k) ?>">
          <button type="submit"
                  class="btn btn-block <?= $k === 'shipped' ? 'btn-teal' : ($k === 'cancelled' ? 'btn-danger' : 'btn-ghost') ?>"
                  <?= $inv['status'] === $k ? 'disabled' : '' ?>>
            <?= e($label) ?>
          </button>
        </form>
      <?php endforeach; ?>
    </div>
    <?php if ((float)$inv['balance_due'] != 0.0): ?>
      <p class="hint">لغو این فاکتور، اثر مالی آن روی حساب مشتری
        (<?= toman(abs((float)$inv['balance_due'])) ?>) را هم برمی‌گرداند.</p>
    <?php endif; ?>
  </div>
<?php endif; ?>

<div class="btn-row no-print">
  <a class="btn btn-ghost" href="<?= e(url('customer-view.php?id=' . (int)$inv['customer_id'])) ?>">
    <?= icon('user') ?> پرونده مشتری
  </a>
  <button class="btn btn-ghost" type="button" onclick="window.print()"><?= icon('print') ?> چاپ</button>
</div>

<?php layout_footer();
