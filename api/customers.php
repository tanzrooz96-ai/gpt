<?php
/**
 * GET  /api/customers.php?q=...&page=1        جست‌وجو/لیست (همه‌ی نقش‌ها — برای انتخاب در فاکتور)
 * GET  /api/customers.php?id=12               جزئیات + خلاصه‌ی مانده (ادمین/سرپرست)
 * POST /api/customers.php {name, phone, address}   ثبت سریع مشتری جدید
 * POST /api/customers.php {id, name, ...}          ویرایش (ادمین/سرپرست)
 */
require_once __DIR__ . '/../includes/auth.php';

$u = api_require_login();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = (int) ($_GET['id'] ?? 0);
    if ($id > 0) {
        api_require_role('admin', 'supervisor');
        $c = qOne('SELECT * FROM customers WHERE id = ?', [$id]);
        if (!$c) {
            json_out(['ok' => false, 'message' => 'مشتری یافت نشد'], 404);
        }
        $debt = qVal("SELECT COALESCE(SUM(debt_amount),0) FROM invoices WHERE customer_id = ? AND status <> 'canceled'", [$id], 0)
              - qVal("SELECT COALESCE(SUM(amount),0) FROM payments WHERE customer_id = ? AND kind = 'debt'", [$id], 0);
        json_out(['ok' => true, 'customer' => $c, 'debt' => (int) $debt]);
    }

    [$page, $pp, $off] = paginate(30);
    $qs = trim((string) ($_GET['q'] ?? ''));
    $params = [];
    $where = '';
    if ($qs !== '') {
        $where = 'WHERE name LIKE ? OR phone LIKE ?';
        $like = '%' . $qs . '%';
        $params = [$like, $like];
    }
    $total = (int) qVal("SELECT COUNT(*) FROM customers $where", $params, 0);
    $rows = qAll("SELECT id, name, phone, address FROM customers $where ORDER BY id DESC LIMIT $pp OFFSET $off", $params);
    json_out(['ok' => true, 'customers' => $rows, 'total' => $total, 'page' => $page]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    api_require_csrf();
    $d = json_in();
    $name = trim((string) ($d['name'] ?? ''));
    $phone = trim((string) ($d['phone'] ?? ''));
    $address = trim((string) ($d['address'] ?? ''));
    if ($name === '') {
        json_out(['ok' => false, 'message' => 'نام مشتری الزامی است'], 422);
    }

    $id = (int) ($d['id'] ?? 0);
    if ($id > 0) {
        api_require_role('admin', 'supervisor');
        q('UPDATE customers SET name = ?, phone = ?, address = ? WHERE id = ?', [
            mb_substr($name, 0, 150),
            $phone !== '' ? mb_substr($phone, 0, 20) : null,
            $address !== '' ? mb_substr($address, 0, 500) : null,
            $id,
        ]);
        log_event('customer.update', "ویرایش مشتری #$id: $name");
        json_out(['ok' => true, 'id' => $id]);
    }

    q('INSERT INTO customers (name, phone, address, created_by) VALUES (?,?,?,?)', [
        mb_substr($name, 0, 150),
        $phone !== '' ? mb_substr($phone, 0, 20) : null,
        $address !== '' ? mb_substr($address, 0, 500) : null,
        $u['id'],
    ]);
    $id = (int) db()->lastInsertId();
    log_event('customer.create', "ثبت مشتری جدید #$id: $name");
    json_out(['ok' => true, 'id' => $id, 'customer' => ['id' => $id, 'name' => $name, 'phone' => $phone, 'address' => $address]]);
}

json_out(['ok' => false, 'message' => 'متد نامعتبر'], 405);
