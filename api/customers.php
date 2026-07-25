<?php
/**
 * GET  api/customers.php?q=...      → جست‌وجوی مشتری (برای مرحله ۱ فاکتور)
 * GET  api/customers.php?sync=1     → فهرست سبک برای کش آفلاین
 * POST api/customers.php            → ثبت سریع مشتری جدید
 */
declare(strict_types=1);
require __DIR__ . '/_boot.php';

// ---------------------------------------------------------------------
// جست‌وجو / همگام‌سازی
// ---------------------------------------------------------------------
if (!isPost()) {

    // فهرست سبک برای IndexedDB — تا جست‌وجو در حالت آفلاین هم کار کند
    if (inputInt('sync', 0) === 1) {
        $rows = DB::all(
            'SELECT id, name, phone FROM customers WHERE is_active = 1 ORDER BY id LIMIT 20000'
        );
        $out = [];
        foreach ($rows as $r) {
            $out[] = ['id' => (int)$r['id'], 'n' => $r['name'], 'p' => $r['phone']];
        }
        jsonOk(['customers' => $out, 'count' => count($out), 'at' => date('c')]);
    }

    $q = trim((string)input('q', ''));

    // جست‌وجو با شماره تلفن هم باید با ارقام فارسی کار کند
    $qDigits = Jalali::enDigits($q);

    if ($q === '') {
        // پیش‌فرض: آخرین مشتری‌های همین کارمند — سریع‌ترین مسیر برای کار روزمره
        $rows = DB::all(
            'SELECT c.id, c.name, c.phone, c.address, c.balance_due
             FROM customers c
             WHERE c.is_active = 1
             ORDER BY c.last_invoice_at IS NULL, c.last_invoice_at DESC
             LIMIT 20'
        );
    } else {
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
        $likeDigits = '%' . str_replace(['%', '_'], ['\%', '\_'], $qDigits) . '%';
        $rows = DB::all(
            'SELECT id, name, phone, address, balance_due
             FROM customers
             WHERE is_active = 1 AND (name LIKE ? OR phone LIKE ?)
             ORDER BY (name = ?) DESC, name
             LIMIT 30',
            [$like, $likeDigits, $q]
        );
    }

    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'id'      => (int)$r['id'],
            'name'    => $r['name'],
            'phone'   => $r['phone'],
            'address' => $r['address'],
            'debt'    => (float)$r['balance_due'],
        ];
    }

    jsonOk(['customers' => $out]);
}

// ---------------------------------------------------------------------
// ثبت مشتری جدید
// ---------------------------------------------------------------------
Auth::requireCan('customer.create');
$in = requirePost();

try {
    $id = InvoiceService::createCustomer(
        (string)($in['name'] ?? ''),
        (string)($in['phone'] ?? ''),
        (string)($in['address'] ?? ''),
        (int)Auth::id()
    );
} catch (InvoiceException $e) {
    jsonError($e->getMessage());
}

$c = DB::one('SELECT id, name, phone, address, balance_due FROM customers WHERE id = ? LIMIT 1', [$id]);

jsonOk(['customer' => [
    'id'      => (int)$c['id'],
    'name'    => $c['name'],
    'phone'   => $c['phone'],
    'address' => $c['address'],
    'debt'    => (float)$c['balance_due'],
]]);
