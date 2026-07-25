<?php
/**
 * نوع ۴ — تحویل بار به افراد شرکت (مستندسازی ساده، بدون کسری انبار)
 * POST /api/loadouts.php {assignee_id|assignee_name, items:[{product_id, qty}], notes, idempotency_key}
 * GET  /api/loadouts.php?page=..   لیست (کارمند فقط ثبت‌های خودش)
 */
require_once __DIR__ . '/../includes/auth.php';

$u = api_require_login();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    [$page, $pp, $off] = paginate(20);
    $where = '';
    $params = [];
    if ($u['role'] === 'employee') {
        $where = 'WHERE l.employee_id = ?';
        $params[] = $u['id'];
    }
    $total = (int) qVal("SELECT COUNT(*) FROM loadouts l $where", $params, 0);
    $rows = qAll("SELECT l.id, l.assignee_name, l.notes, l.created_at, u.full_name AS employee_name,
                         (SELECT COUNT(*) FROM loadout_items li WHERE li.loadout_id = l.id) AS item_count
                  FROM loadouts l JOIN users u ON u.id = l.employee_id
                  $where ORDER BY l.id DESC LIMIT $pp OFFSET $off", $params);
    foreach ($rows as &$r) {
        $r['items'] = qAll('SELECT product_name, qty FROM loadout_items WHERE loadout_id = ?', [$r['id']]);
    }
    json_out(['ok' => true, 'loadouts' => $rows, 'total' => $total, 'page' => $page]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'message' => 'متد نامعتبر'], 405);
}

api_require_csrf();
if (!feature_enabled('feature_work_4')) {
    json_out(['ok' => false, 'message' => 'این بخش توسط ادمین غیرفعال شده است'], 403);
}
$d = json_in();

$idem = (string) ($d['idempotency_key'] ?? '');
if ($idem === '' || strlen($idem) > 36) {
    json_out(['ok' => false, 'message' => 'کلید idempotency الزامی است'], 422);
}
$dup = qOne('SELECT id FROM loadouts WHERE idempotency_key = ?', [$idem]);
if ($dup) {
    json_out(['ok' => true, 'id' => (int) $dup['id'], 'duplicate' => true]);
}

$assigneeId = (int) ($d['assignee_id'] ?? 0);
$assigneeName = trim((string) ($d['assignee_name'] ?? ''));
if ($assigneeId > 0) {
    $a = qOne('SELECT full_name FROM users WHERE id = ? AND is_active = 1', [$assigneeId]);
    if (!$a) {
        json_out(['ok' => false, 'message' => 'کارمند انتخابی یافت نشد'], 422);
    }
    $assigneeName = $a['full_name'];
}
if ($assigneeName === '') {
    json_out(['ok' => false, 'message' => 'نام تحویل‌گیرنده الزامی است'], 422);
}

$items = is_array($d['items'] ?? null) ? $d['items'] : [];
$productIds = array_values(array_unique(array_map(fn($i) => (int) ($i['product_id'] ?? 0), $items)));
$productMap = [];
if ($productIds) {
    $in = implode(',', array_fill(0, count($productIds), '?'));
    foreach (qAll("SELECT id, name FROM products WHERE id IN ($in)", $productIds) as $p) {
        $productMap[(int) $p['id']] = $p['name'];
    }
}
$lines = [];
foreach ($items as $it) {
    $pid = (int) ($it['product_id'] ?? 0);
    $qty = (int) ($it['qty'] ?? 0);
    if ($pid > 0 && $qty > 0 && $qty <= 100000 && isset($productMap[$pid])) {
        $lines[] = [$pid, $productMap[$pid], $qty];
    }
}
if (!$lines) {
    json_out(['ok' => false, 'message' => 'حداقل یک کالا انتخاب کنید'], 422);
}

$pdo = db();
$pdo->beginTransaction();
try {
    q('INSERT INTO loadouts (employee_id, assignee_id, assignee_name, notes, idempotency_key) VALUES (?,?,?,?,?)', [
        $u['id'],
        $assigneeId ?: null,
        mb_substr($assigneeName, 0, 100),
        mb_substr(trim((string) ($d['notes'] ?? '')), 0, 1000) ?: null,
        $idem,
    ]);
    $loId = (int) $pdo->lastInsertId();
    foreach ($lines as [$pid, $pname, $qty]) {
        q('INSERT INTO loadout_items (loadout_id, product_id, product_name, qty) VALUES (?,?,?,?)', [$loId, $pid, $pname, $qty]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    $dup = qOne('SELECT id FROM loadouts WHERE idempotency_key = ?', [$idem]);
    if ($dup) {
        json_out(['ok' => true, 'id' => (int) $dup['id'], 'duplicate' => true]);
    }
    log_event('loadout.error', 'خطا در ثبت بارگیری: ' . $e->getMessage(), 'error');
    json_out(['ok' => false, 'message' => 'خطا در ثبت بارگیری'], 500);
}

log_event('loadout.create', "ثبت بارگیری برای «{$assigneeName}» با " . count($lines) . ' قلم');
json_out(['ok' => true, 'id' => $loId]);
