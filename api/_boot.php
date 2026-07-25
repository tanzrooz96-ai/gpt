<?php
/**
 * راه‌انداز مشترک همه endpointهای API.
 * خروجی همیشه JSON است — حتی خطاها (مدیریت خطا در bootstrap این را می‌داند).
 */
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/invoice_service.php';
require APP_ROOT . '/includes/loading_service.php';

header('Content-Type: application/json; charset=utf-8');
// پاسخ API هرگز کش نشود
header('Cache-Control: no-store, must-revalidate');

Auth::requireLogin();

/** فقط POST — و با توکن CSRF معتبر */
function requirePost(): array
{
    if (!isPost()) {
        jsonError('این درخواست باید با روش POST ارسال شود.', 405);
    }
    Csrf::verify();

    $json = jsonInput();
    return $json ?: $_POST;
}
