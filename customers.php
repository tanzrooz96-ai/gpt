<?php
/**
 * فهرست مشتریان با جست‌وجو و صفحه‌بندی.
 * کارمند فقط مشتری‌هایی را می‌بیند که خودش با آن‌ها کار کرده است.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';

Auth::requireLogin();
Auth::requireFeature('feature_customers');

// ---------------------------------------------------------------------
// ویرایش مشتری (ادمین/سرپرست)
// ---------------------------------------------------------------------
if (isPost()) {
    Auth::requireCan('customer.edit');
    Csrf::verify();

    $id      = inputInt('id', 0);
    $name    = trim((string)input('name', ''));
    $phone   = InvoiceService::normalizePhone(input('phone', ''));
    $address = trim((string)input('address', ''));

    if ($name === '') {
        flash('error', 'نام مشتری الزامی است.');
    } else {
        DB::update('customers', [
            'name'       => mb_substr($name, 0, 160, 'UTF-8'),
            'phone'      => $phone,
            'address'    => $address === '' ? null : mb_substr($address, 0, 400, 'UTF-8'),
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$id]);
        Audit::log('customer_update', 'customer', $id, ['name' => $name]);
        flash('success', 'اطلاعات مشتری به‌روز شد.');
    }
    redirect('customers.php' . ($_GET ? ('?' . http_build_query($_GET)) : ''));
}

require_once APP_ROOT . '/includes/invoice_service.php';

$q     = trim((string)input('q', ''));
$only  = (string)input('only', '');
$pg    = paginate(App::getInt('items_per_page', 25));
$seeAll = Auth::can('customer.view.all');

$where  = ['c.is_active = 1'];
$params = [];

if ($q !== '') {
    $like     = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
    $where[]  = '(c.name LIKE ? OR c.phone LIKE ?)';
    $params[] = $like;
    $params[] = '%' . str_replace(['%', '_'], ['\%', '\_'], Jalali::enDigits($q)) . '%';
}

if ($only === 'debt') {
    $where[] = 'c.balance_due > 0';
}

// کارمند فقط مشتریان خودش را می‌بیند — با EXISTS تا کل جدول فاکتور اسکن نشود
if (!$seeAll) {
    $where[]  = 'EXISTS (SELECT 1 FROM invoices i WHERE i.customer_id = c.id AND i.employee_id = ?)';
    $params[] = Auth::id();
}

$sql   = 'WHERE ' . implode(' AND ', $where);
$total = (int)DB::scalar("SELECT COUNT(*) FROM customers c $sql", $params);

$rows = DB::all(
    "SELECT c.id, c.name, c.phone, c.address, c.balance_due, c.debt_since, c.last_invoice_at
     FROM customers c $sql
     ORDER BY c.last_invoice_at IS NULL, c.last_invoice_at DESC
     LIMIT {$pg['perPage']} OFFSET {$pg['offset']}",
    $params
);

layout_header('مشتریان', ['sub' => faNum($total) . ' مشتری']);
?>

<form class="filters" method="get">
  <div class="field search-box" style="flex:2">
    <span class="ico" style="top:auto;bottom:13px;transform:none"><?= icon('search') ?></span>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="نام یا شماره تلفن…">
  </div>
  <button class="btn btn-ghost" type="submit"><?= icon('search') ?> جست‌وجو</button>
</form>

<div class="tabbar">
  <a href="<?= e(pageUrl(['only' => null, 'page' => null])) ?>" class="<?= $only === '' ? 'active' : '' ?>">همه</a>
  <a href="<?= e(pageUrl(['only' => 'debt', 'page' => null])) ?>" class="<?= $only === 'debt' ? 'active' : '' ?>">بدهکاران</a>
</div>

<?php if (!$rows): ?>
  <div class="card">
    <?php empty_state(
        $q !== '' ? 'مشتری‌ای با این مشخصات پیدا نشد.'
                  : 'هنوز مشتری‌ای ثبت نشده است. با ثبت اولین فاکتور، مشتری خودکار اضافه می‌شود.',
        'users'
    ); ?>
  </div>
<?php else: ?>

  <div class="card flush">
    <?php foreach ($rows as $c): ?>
      <?php $debt = (float)$c['balance_due']; ?>
      <a class="list-row" href="<?= e(url('customer-view.php?id=' . (int)$c['id'])) ?>">
        <span class="avatar<?= $debt > 0 ? '' : ' teal' ?>"><?= e(mb_substr($c['name'], 0, 1, 'UTF-8')) ?></span>

        <span class="main">
          <span class="title"><?= e($c['name']) ?></span>
          <span class="meta">
            <?php if ($c['phone']): ?><span><?= e(Jalali::faDigits($c['phone'])) ?></span><?php endif; ?>
            <?php if ($c['last_invoice_at']): ?>
              <span>آخرین خرید: <?= e(Jalali::ago($c['last_invoice_at'])) ?></span>
            <?php endif; ?>
          </span>
        </span>

        <span class="trail">
          <?php if ($debt > 0): ?>
            <span class="badge pending plain num"><?= money($debt) ?></span>
            <?php if ($c['debt_since']): ?>
              <span class="xsmall faint" style="display:block;margin-top:3px">
                از <?= e(Jalali::date($c['debt_since'])) ?>
              </span>
            <?php endif; ?>
          <?php elseif ($debt < 0): ?>
            <span class="badge green plain num"><?= money(abs($debt)) ?> بستانکار</span>
          <?php else: ?>
            <span class="badge shipped plain">تسویه</span>
          <?php endif; ?>
        </span>
      </a>
    <?php endforeach; ?>
  </div>

  <?= renderPagination($total, $pg['page'], $pg['perPage']) ?>
<?php endif; ?>

<?php layout_footer();
