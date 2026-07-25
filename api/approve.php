<?php
/** POST api/approve.php → تایید فاکتوری که از سقف تخفیف/کف قیمت رد شده */
declare(strict_types=1);
require __DIR__ . '/_boot.php';

Auth::requireCan('invoice.approve');
$in = requirePost();

$id = (int)($in['id'] ?? 0);
if ($id <= 0) {
    jsonError('شناسه فاکتور نامعتبر است.');
}

InvoiceService::approve($id, (int)Auth::id());
jsonOk(['id' => $id, 'message' => 'فاکتور تایید شد.']);
