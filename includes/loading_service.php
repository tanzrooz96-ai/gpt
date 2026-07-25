<?php
/**
 * نوع کار ۴ — تحویل بار به افراد شرکت (بارگیری روزانه ویزیتور/راننده).
 *
 * این یک رکورد مستندسازی ساده است: تاریخ + تحویل‌گیرنده + لیست کالا و تعداد.
 * عمداً هیچ اثر مالی و هیچ کسری از موجودی ندارد — انبار جای دیگری مدیریت می‌شود.
 */

declare(strict_types=1);

final class LoadingService
{
    /**
     * @param array $in receiver_id, items[{product_id, qty}], note, idempotency_key, client_created_at
     * @return array{loading_id:int, loading_no:string, duplicate:bool}
     */
    public static function create(array $in, int $recordedBy): array
    {
        $idem = null;
        if (is_string($in['idempotency_key'] ?? null)
            && preg_match('/^[A-Za-z0-9_.\-]{8,64}$/', trim($in['idempotency_key']))) {
            $idem = trim($in['idempotency_key']);
        }

        if ($idem !== null) {
            $existing = DB::one('SELECT id, loading_no FROM loadings WHERE idempotency_key = ? LIMIT 1', [$idem]);
            if ($existing) {
                return [
                    'loading_id' => (int)$existing['id'],
                    'loading_no' => $existing['loading_no'],
                    'duplicate'  => true,
                ];
            }
        }

        $receiverId = (int)($in['receiver_id'] ?? 0);
        if ($receiverId <= 0) {
            throw new InvoiceException('تحویل‌گیرنده را انتخاب کنید.');
        }

        $receiver = DB::one('SELECT id, full_name FROM users WHERE id = ? AND is_active = 1 LIMIT 1', [$receiverId]);
        if (!$receiver) {
            throw new InvoiceException('کارمند تحویل‌گیرنده یافت نشد یا غیرفعال است.');
        }

        return DB::transaction(static function () use ($in, $recordedBy, $receiverId, $idem) {

            // --- اقلام ---
            $ids = [];
            foreach (($in['items'] ?? []) as $r) {
                $pid = (int)($r['product_id'] ?? 0);
                if ($pid > 0) {
                    $ids[$pid] = true;
                }
            }
            if (!$ids) {
                throw new InvoiceException('حداقل یک کالا باید انتخاب شود.');
            }
            if (count($ids) > 200) {
                throw new InvoiceException('تعداد اقلام بیش از حد مجاز است.');
            }

            $ids   = array_keys($ids);
            $ph    = implode(',', array_fill(0, count($ids), '?'));
            $found = [];
            foreach (DB::all("SELECT id, name FROM products WHERE id IN ($ph)", $ids) as $p) {
                $found[(int)$p['id']] = $p['name'];
            }

            $items    = [];
            $totalQty = 0;
            foreach (($in['items'] ?? []) as $r) {
                $pid = (int)($r['product_id'] ?? 0);
                $qty = (int)parseNumber($r['qty'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }
                if ($qty > 100000) {
                    throw new InvoiceException('تعداد وارد شده غیرمنطقی است.');
                }
                if (!isset($found[$pid])) {
                    throw new InvoiceException('یکی از کالاهای انتخاب‌شده یافت نشد.');
                }
                $items[]   = ['product_id' => $pid, 'product_name' => $found[$pid], 'qty' => $qty];
                $totalQty += $qty;
            }

            if (!$items) {
                throw new InvoiceException('حداقل یک کالا با تعداد معتبر باید وارد شود.');
            }

            $now       = date('Y-m-d H:i:s');
            $loadingNo = InvoiceService::nextLoadingNo();

            $note = trim((string)($in['note'] ?? ''));
            $note = $note === '' ? null : mb_substr($note, 0, 1000, 'UTF-8');

            $clientAt = null;
            if (is_string($in['client_created_at'] ?? null)) {
                $t = strtotime($in['client_created_at']);
                if ($t !== false && $t <= time() + 86400 && $t >= time() - (86400 * 90)) {
                    $clientAt = date('Y-m-d H:i:s', $t);
                }
            }

            $loadingId = DB::insert('loadings', [
                'loading_no'        => $loadingNo,
                'receiver_id'       => $receiverId,
                'recorded_by'       => $recordedBy,
                'note'              => $note,
                'total_qty'         => $totalQty,
                'idempotency_key'   => $idem,
                'client_created_at' => $clientAt,
                'created_at'        => $now,
            ]);

            foreach ($items as $it) {
                DB::insert('loading_items', [
                    'loading_id'   => $loadingId,
                    'product_id'   => $it['product_id'],
                    'product_name' => $it['product_name'],
                    'qty'          => $it['qty'],
                    'created_at'   => $now,
                ]);
            }

            Audit::log('loading_create', 'loading', $loadingId, [
                'no'       => $loadingNo,
                'receiver' => $receiverId,
                'qty'      => $totalQty,
            ]);

            return [
                'loading_id' => $loadingId,
                'loading_no' => $loadingNo,
                'duplicate'  => false,
            ];
        });
    }
}
