<?php
/** POST api/loading.php → ثبت بارگیری (نوع کار ۴) */
declare(strict_types=1);
require __DIR__ . '/_boot.php';

Auth::requireCan('loading.create');
$in = requirePost();

try {
    $result = LoadingService::create($in, (int)Auth::id());
} catch (InvoiceException $e) {
    jsonError($e->getMessage(), 422);
}

jsonOk([
    'loading_id' => $result['loading_id'],
    'loading_no' => $result['loading_no'],
    'duplicate'  => $result['duplicate'],
    'view_url'   => url('loading-view.php?id=' . $result['loading_id']),
    'message'    => $result['duplicate']
        ? 'این بارگیری قبلاً ثبت شده بود.'
        : 'بارگیری ' . $result['loading_no'] . ' ثبت شد.',
]);
