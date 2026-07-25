<?php
/**
 * POST api/invoice.php  → ثبت فاکتور
 *
 * پاسخ همیشه شامل invoice_no است. اگر همان idempotency_key قبلاً ثبت شده
 * باشد، duplicate=true برمی‌گردد و رکورد جدیدی ساخته نمی‌شود — این همان
 * چیزی است که sync آفلاین برای ایمن بودن به آن تکیه می‌کند.
 */
declare(strict_types=1);
require __DIR__ . '/_boot.php';

Auth::requireCan('invoice.create');
$in = requirePost();

try {
    $result = InvoiceService::create($in, (int)Auth::id());
} catch (InvoiceException $e) {
    jsonError($e->getMessage(), 422);
}

jsonOk([
    'invoice_id' => $result['invoice_id'],
    'invoice_no' => $result['invoice_no'],
    'duplicate'  => $result['duplicate'],
    'approval'   => $result['approval'] ?? false,
    'view_url'   => url('invoice-view.php?id=' . $result['invoice_id']),
    'message'    => $result['duplicate']
        ? 'این فاکتور قبلاً ثبت شده بود.'
        : 'فاکتور ' . $result['invoice_no'] . ' ثبت شد.',
]);
