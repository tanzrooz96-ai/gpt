<?php
/**
 * POST api/sync.php → ارسال دسته‌ای کارهای صف‌شده در حالت آفلاین.
 *
 * هر آیتم مستقل پردازش می‌شود: خطای یکی، بقیه را متوقف نمی‌کند.
 * وضعیت هر آیتم جداگانه برمی‌گردد تا کلاینت بداند کدام را از صف حذف کند
 * و کدام را دوباره تلاش کند.
 *
 * وضعیت‌های ممکن:
 *   done      — ثبت شد (یا قبلاً ثبت شده بود) → از صف حذف شود
 *   rejected  — داده نامعتبر است، تلاش دوباره فایده ندارد → از صف حذف شود
 *   retry     — خطای موقت → در صف بماند
 */
declare(strict_types=1);
require __DIR__ . '/_boot.php';

$in    = requirePost();
$items = $in['items'] ?? [];

if (!is_array($items) || !$items) {
    jsonOk(['results' => []]);
}
if (count($items) > 50) {
    jsonError('تعداد آیتم‌های ارسالی بیش از حد مجاز است.', 413);
}

$userId  = (int)Auth::id();
$results = [];

foreach ($items as $item) {
    $localId = (string)($item['local_id'] ?? '');
    $kind    = (string)($item['kind'] ?? 'invoice');
    $payload = $item['payload'] ?? [];

    if (!is_array($payload)) {
        $results[] = ['local_id' => $localId, 'status' => 'rejected', 'error' => 'داده نامعتبر'];
        continue;
    }

    try {
        if ($kind === 'loading') {
            if (!Auth::can('loading.create')) {
                throw new InvoiceException('دسترسی ثبت بارگیری ندارید.');
            }
            $r = LoadingService::create($payload, $userId);
            $results[] = [
                'local_id'  => $localId,
                'status'    => 'done',
                'duplicate' => $r['duplicate'],
                'no'        => $r['loading_no'],
                'id'        => $r['loading_id'],
            ];
        } else {
            if (!Auth::can('invoice.create')) {
                throw new InvoiceException('دسترسی ثبت فاکتور ندارید.');
            }
            $r = InvoiceService::create($payload, $userId);
            $results[] = [
                'local_id'  => $localId,
                'status'    => 'done',
                'duplicate' => $r['duplicate'],
                'no'        => $r['invoice_no'],
                'id'        => $r['invoice_id'],
            ];
        }

    } catch (InvoiceException $e) {
        // خطای اعتبارسنجی — تلاش دوباره همین داده نتیجه‌ای ندارد
        $results[] = [
            'local_id' => $localId,
            'status'   => 'rejected',
            'error'    => $e->getMessage(),
        ];
        Audit::log('sync_rejected', $kind, null, ['error' => $e->getMessage()]);

    } catch (Throwable $e) {
        // خطای موقت (قطعی دیتابیس و...) — در صف بماند
        DB::rollback();
        Audit::error('sync', $e->getMessage(), $e->getFile(), $e->getLine());
        $results[] = [
            'local_id' => $localId,
            'status'   => 'retry',
            'error'    => 'خطای موقت سرور',
        ];
    }
}

jsonOk(['results' => $results, 'synced_at' => date('c')]);
