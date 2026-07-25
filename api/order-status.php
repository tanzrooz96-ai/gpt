<?php
/** POST api/order-status.php → تغییر وضعیت سفارش (سرپرست/ادمین) */
declare(strict_types=1);
require __DIR__ . '/_boot.php';

Auth::requireCan('invoice.status.change');
$in = requirePost();

$id     = (int)($in['id'] ?? 0);
$status = (string)($in['status'] ?? '');

try {
    InvoiceService::changeStatus($id, $status, (int)Auth::id());
} catch (InvoiceException $e) {
    jsonError($e->getMessage(), 422);
}

jsonOk([
    'id'      => $id,
    'status'  => $status,
    'label'   => ORDER_STATUS[$status] ?? $status,
    'message' => 'وضعیت سفارش به «' . (ORDER_STATUS[$status] ?? $status) . '» تغییر کرد.',
]);
