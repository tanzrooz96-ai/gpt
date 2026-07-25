<?php
/**
 * POST /api/invoices.php                          ثبت فاکتور (همه‌ی انواع کار به‌جز ۴) — با idempotency key
 * GET  /api/invoices.php?id=..                    جزئیات فاکتور (کارمند فقط مال خودش)
 * GET  /api/invoices.php?scope=mine|all&...       لیست با صفحه‌بندی و فیلتر
 * POST /api/invoices.php {action:'status', ...}   تغییر وضعیت (سرپرست/ادمین)
 */
require_once __DIR__ . '/../includes/auth.php';

$u = api_require_login();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = (int) ($_GET['id'] ?? 0);
    if ($id > 0) {
        $inv = qOne('SELECT i.*, c.name AS customer_name, c.phone AS customer_phone, u.full_name AS employee_name
                     FROM invoices i
                     LEFT JOIN customers c ON c.id = i.customer_id
                     JOIN users u ON u.id = i.employee_id
                     WHERE i.id = ?', [$id]);
        if (!$inv || ($u['role'] === 'employee' && (int) $inv['employee_id'] !== $u['id'])) {
            json_out(['ok' => false, 'message' => 'فاکتور یافت نشد'], 404);
        }
        $inv['items'] = qAll('SELECT product_id, product_name, qty, unit_price, line_total, points FROM invoice_items WHERE invoice_id = ?', [$id]);
        $inv['payments'] = qAll('SELECT method, amount, kind FROM payments WHERE invoice_id = ?', [$id]);
        json_out(['ok' => true, 'invoice' => $inv]);
    }

    [$page, $pp, $off] = paginate(20);
    $where = [];
    $params = [];

    if ($u['role'] === 'employee' || ($_GET['scope'] ?? '') === 'mine') {
        $where[] = 'i.employee_id = ?';
        $params[] = $u['id'];
    }
    if (!empty($_GET['status']) && isset(STATUS_FA[$_GET['status']])) {
        $where[] = 'i.status = ?';
        $params[] = $_GET['status'];
    }
    if (!empty($_GET['work_type'])) {
        $where[] = 'i.work_type = ?';
        $params[] = (int) $_GET['work_type'];
    }
    if (!empty($_GET['customer_id'])) {
        $where[] = 'i.customer_id = ?';
        $params[] = (int) $_GET['customer_id'];
    }
    if (!empty($_GET['employee_id']) && $u['role'] !== 'employee') {
        $where[] = 'i.employee_id = ?';
        $params[] = (int) $_GET['employee_id'];
    }
    $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $total = (int) qVal("SELECT COUNT(*) FROM invoices i $w", $params, 0);
    $rows = qAll("SELECT i.id, i.invoice_no, i.work_type, i.status, i.requires_approval, i.delivery,
                         i.total_amount, i.paid_amount, i.debt_amount, i.discount_amount, i.points_total,
                         i.created_at, c.name AS customer_name, u.full_name AS employee_name
                  FROM invoices i
                  LEFT JOIN customers c ON c.id = i.customer_id
                  JOIN users u ON u.id = i.employee_id
                  $w ORDER BY i.id DESC LIMIT $pp OFFSET $off", $params);
    json_out(['ok' => true, 'invoices' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $pp]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'message' => 'متد نامعتبر'], 405);
}

api_require_csrf();
$d = json_in();

/* ---------- تغییر وضعیت سفارش (سرپرست/ادمین) ---------- */
if (($d['action'] ?? '') === 'status') {
    api_require_role('admin', 'supervisor');
    $id = (int) ($d['id'] ?? 0);
    $status = (string) ($d['status'] ?? '');
    if (!isset(STATUS_FA[$status])) {
        json_out(['ok' => false, 'message' => 'وضعیت نامعتبر'], 422);
    }
    $inv = qOne('SELECT id, status, requires_approval FROM invoices WHERE id = ?', [$id]);
    if (!$inv) {
        json_out(['ok' => false, 'message' => 'فاکتور یافت نشد'], 404);
    }
    q('UPDATE invoices SET status = ?, requires_approval = 0, approved_by = ? WHERE id = ?', [$status, $u['id'], $id]);
    log_event('invoice.status', 'تغییر وضعیت فاکتور ' . invoice_no_for($id) . ' به «' . STATUS_FA[$status] . '»');
    json_out(['ok' => true]);
}

/* ---------- ثبت فاکتور جدید ---------- */

$workType = (int) ($d['work_type'] ?? 0);
if (!isset(WORK_TYPES[$workType]) || $workType === 4) {
    json_out(['ok' => false, 'message' => 'نوع کار نامعتبر'], 422);
}
if (!feature_enabled('feature_work_' . $workType)) {
    json_out(['ok' => false, 'message' => 'این بخش توسط ادمین غیرفعال شده است'], 403);
}

$idem = (string) ($d['idempotency_key'] ?? '');
if ($idem === '' || strlen($idem) > 36) {
    json_out(['ok' => false, 'message' => 'کلید idempotency الزامی است'], 422);
}

// جلوگیری از ثبت تکراری (sync آفلاین ممکن است دوبار بفرستد)
$dup = qOne('SELECT id, invoice_no FROM invoices WHERE idempotency_key = ?', [$idem]);
if ($dup) {
    json_out(['ok' => true, 'id' => (int) $dup['id'], 'invoice_no' => $dup['invoice_no'], 'duplicate' => true]);
}

/* --- مشتری: موجود یا جدید --- */
$customerId = (int) ($d['customer_id'] ?? 0);
$newCustomer = $d['new_customer'] ?? null;
if ($customerId > 0) {
    if (!qOne('SELECT id FROM customers WHERE id = ?', [$customerId])) {
        json_out(['ok' => false, 'message' => 'مشتری یافت نشد'], 422);
    }
} elseif (is_array($newCustomer) && trim((string) ($newCustomer['name'] ?? '')) !== '') {
    q('INSERT INTO customers (name, phone, address, created_by) VALUES (?,?,?,?)', [
        mb_substr(trim($newCustomer['name']), 0, 150),
        trim((string) ($newCustomer['phone'] ?? '')) ?: null,
        trim((string) ($newCustomer['address'] ?? '')) ?: null,
        $u['id'],
    ]);
    $customerId = (int) db()->lastInsertId();
} else {
    json_out(['ok' => false, 'message' => 'انتخاب یا ثبت مشتری الزامی است'], 422);
}

/* --- اقلام --- */
$items = is_array($d['items'] ?? null) ? $d['items'] : [];
$productIds = array_values(array_unique(array_map(fn($i) => (int) ($i['product_id'] ?? 0), $items)));
$productMap = [];
if ($productIds) {
    $in = implode(',', array_fill(0, count($productIds), '?'));
    foreach (qAll("SELECT id, name, points FROM products WHERE id IN ($in)", $productIds) as $p) {
        $productMap[(int) $p['id']] = $p;
    }
}

$lines = [];
$total = 0;
$pointsTotal = 0;
foreach ($items as $it) {
    $pid = (int) ($it['product_id'] ?? 0);
    $qty = (int) ($it['qty'] ?? 0);
    $price = (int) ($it['unit_price'] ?? 0);
    if ($pid <= 0 || $qty <= 0 || !isset($productMap[$pid])) {
        continue;
    }
    if ($qty > 100000 || $price < 0 || $price > 10_000_000_000) {
        json_out(['ok' => false, 'message' => 'مقدار یا قیمت خارج از محدوده است'], 422);
    }
    $p = $productMap[$pid];
    $lineTotal = $qty * $price;
    $linePoints = $qty * (int) $p['points'];
    $lines[] = [$pid, $p['name'], $qty, $price, $lineTotal, $linePoints];
    $total += $lineTotal;
    $pointsTotal += $linePoints;
}

// انواع فروش باید حداقل یک قلم داشته باشند؛ ویزیت (۱و۲) و دریافت بدهی (۶) و تحویل فاکتور (۸) می‌توانند بدون قلم باشند
if (!$lines && in_array($workType, [3, 5, 7], true)) {
    json_out(['ok' => false, 'message' => 'حداقل یک کالا انتخاب کنید'], 422);
}

/* --- پرداخت‌ها --- */
$payments = is_array($d['payments'] ?? null) ? $d['payments'] : [];
$paid = 0;
$cleanPays = [];
foreach ($payments as $p) {
    $method = (string) ($p['method'] ?? '');
    $amount = (int) ($p['amount'] ?? 0);
    if (!isset(METHOD_FA[$method]) || $amount <= 0) {
        continue;
    }
    $cleanPays[] = [$method, $amount];
    $paid += $amount;
}

$discount = max(0, (int) ($d['discount_amount'] ?? 0));
$debt = max(0, (int) ($d['debt_amount'] ?? 0));

// دریافت بدهی (نوع ۶): کل پرداخت به‌عنوان تسویه‌ی بدهی ثبت می‌شود
$isDebtCollection = ($workType === 6);
if ($isDebtCollection) {
    if ($paid <= 0) {
        json_out(['ok' => false, 'message' => 'مبلغ دریافتی را وارد کنید'], 422);
    }
    $total = 0;
    $discount = 0;
    $debt = 0;
} else {
    // جمع پرداخت + مانده + تخفیف باید دقیقاً برابر کل فاکتور باشد
    if ($paid + $debt + $discount !== $total) {
        json_out(['ok' => false, 'message' => 'جمع پرداخت، مانده و تخفیف با مبلغ کل فاکتور برابر نیست'], 422);
    }
}

/* --- سقف تخفیف / کف قیمت (اختیاری، از تنظیمات) --- */
$requiresApproval = 0;
if (setting('limits_enabled', '0') === '1' && !$isDebtCollection) {
    $maxDisc = (int) setting('limit_max_discount', 0);
    $minPrice = (int) setting('limit_min_unit_price', 0);
    if ($maxDisc > 0 && $discount > $maxDisc) {
        $requiresApproval = 1;
    }
    if ($minPrice > 0) {
        foreach ($lines as $l) {
            if ($l[3] < $minPrice) {
                $requiresApproval = 1;
                break;
            }
        }
    }
}

$delivery = in_array($d['delivery'] ?? '', array_keys(DELIVERY_FA), true) ? $d['delivery'] : 'normal';
$notes = mb_substr(trim((string) ($d['notes'] ?? '')), 0, 1000);

/* --- ثبت اتمی --- */
$pdo = db();
$pdo->beginTransaction();
try {
    q('INSERT INTO invoices (work_type, customer_id, employee_id, status, requires_approval, delivery,
                             total_amount, paid_amount, debt_amount, discount_amount, points_total, notes, idempotency_key)
       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', [
        $workType, $customerId, $u['id'], 'pending', $requiresApproval, $delivery,
        $total, $paid, $debt, $discount, $pointsTotal, $notes ?: null, $idem,
    ]);
    $invId = (int) $pdo->lastInsertId();
    $invoiceNo = invoice_no_for($invId);
    q('UPDATE invoices SET invoice_no = ? WHERE id = ?', [$invoiceNo, $invId]);

    foreach ($lines as $l) {
        q('INSERT INTO invoice_items (invoice_id, product_id, product_name, qty, unit_price, line_total, points)
           VALUES (?,?,?,?,?,?,?)', [$invId, $l[0], $l[1], $l[2], $l[3], $l[4], $l[5]]);
    }
    foreach ($cleanPays as [$method, $amount]) {
        q('INSERT INTO payments (invoice_id, customer_id, employee_id, method, amount, kind) VALUES (?,?,?,?,?,?)', [
            $invId, $customerId, $u['id'], $method, $amount, $isDebtCollection ? 'debt' : 'invoice',
        ]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    // مسابقه‌ی همزمانی روی کلید یکتا: رکورد قبلی را برگردان
    $dup = qOne('SELECT id, invoice_no FROM invoices WHERE idempotency_key = ?', [$idem]);
    if ($dup) {
        json_out(['ok' => true, 'id' => (int) $dup['id'], 'invoice_no' => $dup['invoice_no'], 'duplicate' => true]);
    }
    log_event('invoice.error', 'خطا در ثبت فاکتور: ' . $e->getMessage(), 'error');
    json_out(['ok' => false, 'message' => 'خطا در ثبت فاکتور'], 500);
}

log_event('invoice.create', 'ثبت ' . WORK_TYPES[$workType]['title'] . ' — ' . $invoiceNo .
    ' — مبلغ ' . number_format($total) . ($requiresApproval ? ' (نیازمند تایید سرپرست)' : ''));

json_out([
    'ok' => true,
    'id' => $invId,
    'invoice_no' => $invoiceNo,
    'requires_approval' => (bool) $requiresApproval,
]);
