<?php
/**
 * صف سفارش‌ها برای سرپرست/ادمین — تغییر وضعیت بدون خروج از لیست.
 * فقط برچسب وضعیت عوض می‌شود؛ تخصیص راننده و پیگیری لحظه‌ای در کار نیست.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';
require APP_ROOT . '/includes/invoice_service.php';

Auth::requireCan('invoice.view.all');

if (isPost()) {
    Auth::requireCan('invoice.status.change');
    Csrf::verify();

    try {
        InvoiceService::changeStatus(inputInt('id', 0), (string)input('status', ''), (int)Auth::id());
        flash('success', 'وضعیت سفارش به‌روز شد.');
    } catch (InvoiceException $e) {
        flash('error', $e->getMessage());
    }
    redirect('orders.php' . ($_GET ? ('?' . http_build_query($_GET)) : ''));
}

$status   = (string)input('status', 'pending');
$approval = inputInt('approval', 0);
$rangeK   = (string)input('range', 'last30');
$range    = Jalali::range($rangeK);
$pg       = paginate(App::getInt('items_per_page', 25));

$where  = ['i.created_at >= ?', 'i.created_at < ?'];
$params = [$range['from'], $range['to']];

if (isset(ORDER_STATUS[$status])) {
    $where[]  = 'i.status = ?';
    $params[] = $status;
}
if ($approval === 1) {
    $where[] = 'i.requires_approval = 1 AND i.approved_at IS NULL';
}

$sql   = 'WHERE ' . implode(' AND ', $where);
$total = (int)DB::scalar("SELECT COUNT(*) FROM invoices i $sql", $params);

$rows = DB::all(
    "SELECT i.id, i.invoice_no, i.task_type, i.total, i.paid_amount, i.balance_due,
            i.status, i.delivery_type, i.created_at, i.requires_approval, i.approved_at,
            c.name AS customer, c.phone AS customer_phone, u.full_name AS employee
     FROM invoices i
     JOIN customers c ON c.id = i.customer_id
     JOIN users u     ON u.id = i.employee_id
     $sql
     ORDER BY (i.delivery_type = 'urgent') DESC, i.created_at DESC
     LIMIT {$pg['perPage']} OFFSET {$pg['offset']}",
    $params
);

// شمارنده تب‌ها — یک کوئری برای همه وضعیت‌ها
$counts = [];
foreach (DB::all(
    'SELECT status, COUNT(*) AS c FROM invoices
     WHERE created_at >= ? AND created_at < ? GROUP BY status LIMIT 10',
    [$range['from'], $range['to']]
) as $r) {
    $counts[$r['status']] = (int)$r['c'];
}

layout_header('سفارش‌ها', ['sub' => $range['label']]);
?>

<div class="tabbar">
  <?php foreach (ORDER_STATUS as $k => $label): ?>
    <a href="<?= e(pageUrl(['status' => $k, 'approval' => null, 'page' => null])) ?>"
       class="<?= ($status === $k && !$approval) ? 'active' : '' ?>">
      <?= e($label) ?>
      <?php if (!empty($counts[$k])): ?> (<?= faNum($counts[$k]) ?>)<?php endif; ?>
    </a>
  <?php endforeach; ?>
  <a href="<?= e(pageUrl(['status' => '', 'approval' => null, 'page' => null])) ?>"
     class="<?= (!isset(ORDER_STATUS[$status]) && !$approval) ? 'active' : '' ?>">همه</a>
  <a href="<?= e(pageUrl(['approval' => 1, 'status' => '', 'page' => null])) ?>"
     class="<?= $approval ? 'active' : '' ?>">نیاز به تایید</a>
</div>

<form class="filters" method="get">
  <input type="hidden" name="status" value="<?= e($status) ?>">
  <input type="hidden" name="approval" value="<?= (int)$approval ?>">
  <div class="field">
    <label for="frange">بازه زمانی</label>
    <select id="frange" name="range" onchange="this.form.submit()">
      <?php foreach ([
          'today' => 'امروز', 'yesterday' => 'دیروز', 'week' => 'این هفته',
          'last7' => '۷ روز اخیر', 'month' => 'این ماه', 'last30' => '۳۰ روز اخیر',
          'year' => 'امسال',
      ] as $k => $lbl): ?>
        <option value="<?= e($k) ?>" <?= $rangeK === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
</form>

<?php if (!$rows): ?>
  <div class="card"><?php empty_state('سفارشی با این فیلتر پیدا نشد.', 'receipt'); ?></div>
<?php else: ?>

  <?php foreach ($rows as $i): ?>
    <div class="card" style="padding:14px">
      <div class="between mb-2">
        <div style="min-width:0">
          <a class="bold" href="<?= e(url('invoice-view.php?id=' . (int)$i['id'])) ?>">
            <?= e($i['customer']) ?>
          </a>
          <?php if ($i['delivery_type'] === 'urgent'): ?>
            <span class="badge cancelled">فوری</span>
          <?php elseif ($i['delivery_type'] === 'tomorrow'): ?>
            <span class="badge muted">فردا</span>
          <?php endif; ?>
          <?php if ((int)$i['requires_approval'] === 1 && !$i['approved_at']): ?>
            <span class="badge pending">نیاز به تایید</span>
          <?php endif; ?>
          <div class="meta small faint">
            <?= e(Jalali::faDigits($i['invoice_no'])) ?> •
            <?= e(taskLabel((int)$i['task_type'])) ?> •
            <?= e(Jalali::dateTime($i['created_at'])) ?> •
            <span class="teal"><?= e($i['employee']) ?></span>
          </div>
        </div>
        <div class="left nowrap">
          <div class="num bold gold"><?= money($i['total']) ?></div>
          <?php if ((float)$i['balance_due'] > 0): ?>
            <div class="xsmall red num">مانده <?= money($i['balance_due']) ?></div>
          <?php endif; ?>
        </div>
      </div>

      <div class="btn-row">
        <?php foreach (ORDER_STATUS as $k => $label): ?>
          <form method="post" style="flex:1;min-width:96px">
            <?= Csrf::field() ?>
            <input type="hidden" name="id" value="<?= (int)$i['id'] ?>">
            <input type="hidden" name="status" value="<?= e($k) ?>">
            <button type="submit" class="btn btn-sm btn-block
              <?= $k === 'shipped' ? 'btn-teal' : ($k === 'cancelled' ? 'btn-danger' : 'btn-ghost') ?>"
              <?= $i['status'] === $k ? 'disabled aria-disabled="true"' : '' ?>>
              <?= e($label) ?>
            </button>
          </form>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endforeach; ?>

  <?= renderPagination($total, $pg['page'], $pg['perPage']) ?>
<?php endif; ?>

<?php layout_footer();
