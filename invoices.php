<?php
/**
 * فهرست فاکتورها.
 * کارمند فقط فاکتورهای خودش را می‌بیند؛ سرپرست و ادمین همه را.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';

Auth::requireLogin();

$pg     = paginate(App::getInt('items_per_page', 25));
$status = (string)input('status', '');
$type   = inputInt('type', 0);
$rangeK = (string)input('range', 'last30');
$q      = trim((string)input('q', ''));
$empId  = inputInt('emp', 0);

$range  = Jalali::range($rangeK);

$where  = ['i.created_at >= ?', 'i.created_at < ?'];
$params = [$range['from'], $range['to']];

// دسترسی: کارمند فقط داده خودش
[$ownWhere, $ownParams] = Auth::ownershipFilter('i.employee_id');
$where[] = $ownWhere;
$params  = array_merge($params, $ownParams);

if (isset(ORDER_STATUS[$status])) {
    $where[]  = 'i.status = ?';
    $params[] = $status;
}
if (isset(TASK_TYPES[$type])) {
    $where[]  = 'i.task_type = ?';
    $params[] = $type;
}
if ($empId > 0 && Auth::can('invoice.view.all')) {
    $where[]  = 'i.employee_id = ?';
    $params[] = $empId;
}
if ($q !== '') {
    $where[]  = '(i.invoice_no LIKE ? OR c.name LIKE ?)';
    $like     = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
    $params[] = $like;
    $params[] = $like;
}

$sql = 'WHERE ' . implode(' AND ', $where);

$total = (int)DB::scalar(
    "SELECT COUNT(*) FROM invoices i JOIN customers c ON c.id = i.customer_id $sql",
    $params
);

$sums = DB::one(
    "SELECT COALESCE(SUM(i.total), 0) AS total, COALESCE(SUM(i.paid_amount), 0) AS paid
     FROM invoices i JOIN customers c ON c.id = i.customer_id
     $sql AND i.status <> 'cancelled'",
    $params
) ?: ['total' => 0, 'paid' => 0];

$rows = DB::all(
    "SELECT i.id, i.invoice_no, i.task_type, i.total, i.paid_amount, i.balance_due,
            i.status, i.created_at, i.requires_approval, i.approved_at,
            c.name AS customer, u.full_name AS employee
     FROM invoices i
     JOIN customers c ON c.id = i.customer_id
     JOIN users u     ON u.id = i.employee_id
     $sql
     ORDER BY i.created_at DESC, i.id DESC
     LIMIT {$pg['perPage']} OFFSET {$pg['offset']}",
    $params
);

$employees = Auth::can('invoice.view.all')
    ? DB::all('SELECT id, full_name FROM users WHERE role <> "admin" OR id = ? ORDER BY full_name LIMIT 200', [Auth::id()])
    : [];

layout_header(Auth::isEmployee() ? 'فاکتورهای من' : 'فاکتورها', ['sub' => $range['label']]);
?>

<div class="stat-grid">
  <div class="stat">
    <div class="stat-label">تعداد فاکتور</div>
    <div class="stat-value"><?= faNum($total) ?></div>
  </div>
  <div class="stat gold">
    <div class="stat-label">جمع فروش</div>
    <div class="stat-value"><?= money($sums['total']) ?><span class="stat-unit">تومان</span></div>
  </div>
  <div class="stat green">
    <div class="stat-label">جمع دریافتی</div>
    <div class="stat-value"><?= money($sums['paid']) ?><span class="stat-unit">تومان</span></div>
  </div>
</div>

<form class="filters" method="get">
  <div class="field" style="flex:2;min-width:170px">
    <label for="fq">جست‌وجو</label>
    <input id="fq" type="search" name="q" value="<?= e($q) ?>" placeholder="شماره فاکتور یا نام مشتری">
  </div>

  <div class="field">
    <label for="frange">بازه</label>
    <select id="frange" name="range">
      <?php foreach ([
          'today' => 'امروز', 'yesterday' => 'دیروز', 'week' => 'این هفته',
          'last7' => '۷ روز اخیر', 'month' => 'این ماه', 'last_month' => 'ماه قبل',
          'last30' => '۳۰ روز اخیر', 'year' => 'امسال',
      ] as $k => $label): ?>
        <option value="<?= e($k) ?>" <?= $rangeK === $k ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="field">
    <label for="fstatus">وضعیت</label>
    <select id="fstatus" name="status">
      <option value="">همه</option>
      <?php foreach (ORDER_STATUS as $k => $label): ?>
        <option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="field">
    <label for="ftype">نوع کار</label>
    <select id="ftype" name="type">
      <option value="0">همه</option>
      <?php foreach (TASK_TYPES as $k => $t): ?>
        <?php if (!$t['invoice']) { continue; } ?>
        <option value="<?= (int)$k ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($t['label']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>

  <?php if ($employees): ?>
  <div class="field">
    <label for="femp">کارمند</label>
    <select id="femp" name="emp">
      <option value="0">همه</option>
      <?php foreach ($employees as $u): ?>
        <option value="<?= (int)$u['id'] ?>" <?= $empId === (int)$u['id'] ? 'selected' : '' ?>>
          <?= e($u['full_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <?php endif; ?>

  <button class="btn btn-ghost" type="submit"><?= icon('filter') ?> اعمال</button>
</form>

<?php if (!$rows): ?>
  <div class="card"><?php empty_state('فاکتوری در این بازه پیدا نشد.', 'receipt'); ?></div>
<?php else: ?>

  <div class="card flush">
    <?php foreach ($rows as $i): ?>
      <a class="list-row" href="<?= e(url('invoice-view.php?id=' . (int)$i['id'])) ?>">
        <span class="main">
          <span class="title">
            <?= e($i['customer']) ?>
            <?php if ((int)$i['requires_approval'] === 1 && !$i['approved_at']): ?>
              <span class="badge pending">نیاز به تایید</span>
            <?php endif; ?>
          </span>
          <span class="meta">
            <span><?= e(Jalali::faDigits($i['invoice_no'])) ?></span>
            <span><?= e(taskLabel((int)$i['task_type'])) ?></span>
            <span><?= e(Jalali::dateTime($i['created_at'])) ?></span>
            <?php if (Auth::can('invoice.view.all')): ?>
              <span class="teal"><?= e($i['employee']) ?></span>
            <?php endif; ?>
          </span>
        </span>
        <span class="trail">
          <span class="num bold"><?= money($i['total']) ?></span><br>
          <?= status_badge($i['status']) ?>
          <?php if ((float)$i['balance_due'] > 0): ?>
            <span class="xsmall red" style="display:block;margin-top:3px">
              مانده <?= money($i['balance_due']) ?>
            </span>
          <?php endif; ?>
        </span>
      </a>
    <?php endforeach; ?>
  </div>

  <?= renderPagination($total, $pg['page'], $pg['perPage']) ?>
<?php endif; ?>

<?php layout_footer();
