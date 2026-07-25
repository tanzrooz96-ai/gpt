<?php
/**
 * منطق کاری ثبت فاکتور.
 *
 * تنها مسیر ساخت فاکتور در کل سیستم همین کلاس است — چه از فرم آنلاین،
 * چه از صف آفلاین. این تضمین می‌کند قوانین مالی در دو جا تکرار (و واگرا) نشوند.
 *
 * قرارداد مالی:
 *   subtotal    = مجموع اقلام
 *   total       = subtotal − discount
 *   paid_amount = مجموع پرداخت‌ها
 *   balance_due = total − paid_amount      (منفی = بستانکار شدن مشتری)
 *   مانده حساب مشتری با همین balance_due جمع می‌شود.
 */

declare(strict_types=1);

final class InvoiceException extends RuntimeException
{
}

final class InvoiceService
{
    /**
     * ساخت فاکتور. در صورت تکراری بودن idempotency_key همان فاکتور قبلی
     * برگردانده می‌شود (بدون ثبت دوباره).
     *
     * @param array $in ساختار ورودی:
     *   task_type       int
     *   customer_id     int|null
     *   customer_new    array{name, phone?, address?}|null
     *   items           array<array{product_id:int, qty:int, unit_price:float}>
     *   discount        float
     *   payments        array<array{method:string, amount:float, ref_no?:string}>
     *   delivery_type   string
     *   note            string
     *   idempotency_key string|null
     *   client_created_at string|null
     * @return array{invoice_id:int, invoice_no:string, duplicate:bool}
     */
    public static function create(array $in, int $employeeId): array
    {
        $taskType = (int)($in['task_type'] ?? 0);
        if (!isset(TASK_TYPES[$taskType]) || !TASK_TYPES[$taskType]['invoice']) {
            throw new InvoiceException('نوع کار نامعتبر است.');
        }

        $idem = self::normalizeKey($in['idempotency_key'] ?? null);

        // اگر همین کار قبلاً ثبت شده، دوباره ثبت نکن
        if ($idem !== null) {
            $existing = DB::one(
                'SELECT id, invoice_no FROM invoices WHERE idempotency_key = ? LIMIT 1',
                [$idem]
            );
            if ($existing) {
                return [
                    'invoice_id' => (int)$existing['id'],
                    'invoice_no' => $existing['invoice_no'],
                    'duplicate'  => true,
                ];
            }
        }

        return DB::transaction(static function () use ($in, $employeeId, $taskType, $idem) {

            // ---------- مشتری ----------
            $customerId = self::resolveCustomer($in, $employeeId);

            // ---------- اقلام ----------
            [$items, $subtotal, $points] = self::buildItems($in['items'] ?? [], $taskType);

            if (!$items && !taskIsPaymentOnly($taskType) && !App::enabled('allow_empty_visit')) {
                throw new InvoiceException('حداقل یک کالا باید انتخاب شود.');
            }

            // ---------- تخفیف و جمع ----------
            $discount = max(0.0, moneyRound(parseNumber($in['discount'] ?? 0)));
            if ($discount > $subtotal) {
                throw new InvoiceException('تخفیف نمی‌تواند از مبلغ کل فاکتور بیشتر باشد.');
            }
            $total = moneyRound($subtotal - $discount);

            // ---------- پرداخت‌ها ----------
            [$payments, $paid] = self::buildPayments($in['payments'] ?? []);

            // پرداخت بیشتر از مبلغ فاکتور فقط برای «دریافت پول بابت بدهی» معنا دارد
            if ($paid > $total && !taskIsPaymentOnly($taskType)) {
                throw new InvoiceException('مجموع پرداخت‌ها از مبلغ فاکتور بیشتر است.');
            }
            if (taskIsPaymentOnly($taskType) && $paid <= 0) {
                throw new InvoiceException('مبلغ دریافتی را وارد کنید.');
            }

            $balanceDue = moneyRound($total - $paid);

            // ---------- کنترل سقف تخفیف / کف قیمت ----------
            $needsApproval = self::needsApproval($items, $discount, $subtotal);

            // ---------- ثبت ----------
            $now        = date('Y-m-d H:i:s');
            $invoiceNo  = self::nextInvoiceNo();
            $delivery   = array_key_exists((string)($in['delivery_type'] ?? ''), DELIVERY_TYPES)
                ? (string)$in['delivery_type'] : 'normal';

            $invoiceId = DB::insert('invoices', [
                'invoice_no'        => $invoiceNo,
                'task_type'         => $taskType,
                'customer_id'       => $customerId,
                'employee_id'       => $employeeId,
                'subtotal'          => $subtotal,
                'discount'          => $discount,
                'total'             => $total,
                'paid_amount'       => $paid,
                'balance_due'       => $balanceDue,
                'points_earned'     => $points,
                'status'            => 'pending',
                'delivery_type'     => $delivery,
                'note'              => self::trimText($in['note'] ?? null, 1000),
                'requires_approval' => $needsApproval ? 1 : 0,
                'idempotency_key'   => $idem,
                'client_created_at' => self::parseClientTime($in['client_created_at'] ?? null),
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);

            foreach ($items as $it) {
                DB::insert('invoice_items', [
                    'invoice_id'   => $invoiceId,
                    'product_id'   => $it['product_id'],
                    'product_name' => $it['product_name'],
                    'qty'          => $it['qty'],
                    'unit_price'   => $it['unit_price'],
                    'line_total'   => $it['line_total'],
                    'points_each'  => $it['points_each'],
                    'points_total' => $it['points_total'],
                    'created_at'   => $now,
                ]);
            }

            foreach ($payments as $p) {
                DB::insert('payments', [
                    'invoice_id'  => $invoiceId,
                    'customer_id' => $customerId,
                    'employee_id' => $employeeId,
                    'method'      => $p['method'],
                    'amount'      => $p['amount'],
                    'ref_no'      => $p['ref_no'],
                    'created_at'  => $now,
                ]);
            }

            // ---------- اثر روی حساب مشتری ----------
            self::applyToCustomerBalance($customerId, $invoiceId, $balanceDue, $employeeId, $now);

            DB::update('customers', [
                'last_invoice_at' => $now,
                'updated_at'      => $now,
            ], 'id = ?', [$customerId]);

            Audit::log('invoice_create', 'invoice', $invoiceId, [
                'no'      => $invoiceNo,
                'type'    => $taskType,
                'total'   => $total,
                'paid'    => $paid,
                'balance' => $balanceDue,
            ]);

            return [
                'invoice_id' => $invoiceId,
                'invoice_no' => $invoiceNo,
                'duplicate'  => false,
                'approval'   => $needsApproval,
            ];
        });
    }

    // -----------------------------------------------------------------
    // اجزا
    // -----------------------------------------------------------------

    private static function resolveCustomer(array $in, int $employeeId): int
    {
        $customerId = (int)($in['customer_id'] ?? 0);

        if ($customerId > 0) {
            $exists = DB::scalar('SELECT id FROM customers WHERE id = ? LIMIT 1', [$customerId]);
            if (!$exists) {
                throw new InvoiceException('مشتری انتخاب‌شده یافت نشد.');
            }
            return $customerId;
        }

        // ثبت سریع مشتری جدید — نام الزامی، بقیه اختیاری
        $new  = $in['customer_new'] ?? null;
        $name = trim((string)($new['name'] ?? ''));
        if ($name === '') {
            throw new InvoiceException('نام مشتری الزامی است.');
        }

        return self::createCustomer(
            $name,
            (string)($new['phone'] ?? ''),
            (string)($new['address'] ?? ''),
            $employeeId
        );
    }

    /** ساخت مشتری جدید — اگر نام و تلفن دقیقاً تکراری بود، همان قبلی برگردانده می‌شود */
    public static function createCustomer(string $name, string $phone, string $address, int $userId): int
    {
        $name    = self::trimText($name, 160) ?? '';
        $phone   = self::normalizePhone($phone);
        $address = self::trimText($address, 400);

        if ($name === '') {
            throw new InvoiceException('نام مشتری الزامی است.');
        }

        $dupe = $phone !== null
            ? DB::one('SELECT id FROM customers WHERE name = ? AND phone = ? LIMIT 1', [$name, $phone])
            : DB::one('SELECT id FROM customers WHERE name = ? AND phone IS NULL LIMIT 1', [$name]);

        if ($dupe) {
            return (int)$dupe['id'];
        }

        $now = date('Y-m-d H:i:s');
        $id  = DB::insert('customers', [
            'name'       => $name,
            'phone'      => $phone,
            'address'    => $address,
            'created_by' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        Audit::log('customer_create', 'customer', $id, ['name' => $name]);
        return $id;
    }

    /**
     * ساخت اقلام با snapshot نام و امتیاز کالا.
     * @return array{0:array, 1:float, 2:int}
     */
    private static function buildItems(array $raw, int $taskType): array
    {
        if (taskIsPaymentOnly($taskType) || !$raw) {
            return [[], 0.0, 0];
        }

        // یک کوئری برای همه کالاها — نه یکی به‌ازای هر قلم
        $ids = [];
        foreach ($raw as $r) {
            $pid = (int)($r['product_id'] ?? 0);
            if ($pid > 0) {
                $ids[$pid] = true;
            }
        }
        if (!$ids) {
            return [[], 0.0, 0];
        }
        if (count($ids) > 200) {
            throw new InvoiceException('تعداد اقلام فاکتور بیش از حد مجاز است.');
        }

        $ids   = array_keys($ids);
        $ph    = implode(',', array_fill(0, count($ids), '?'));
        $found = [];
        foreach (DB::all("SELECT id, name, points FROM products WHERE id IN ($ph)", $ids) as $p) {
            $found[(int)$p['id']] = $p;
        }

        $items    = [];
        $subtotal = 0.0;
        $points   = 0;

        foreach ($raw as $r) {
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

            $price = moneyRound(parseNumber($r['unit_price'] ?? 0));
            if ($price < 0) {
                throw new InvoiceException('قیمت واحد نمی‌تواند منفی باشد.');
            }

            $p           = $found[$pid];
            $lineTotal   = moneyRound($qty * $price);
            $pointsEach  = (int)$p['points'];
            $pointsTotal = $pointsEach * $qty;

            $items[] = [
                'product_id'   => $pid,
                'product_name' => $p['name'],
                'qty'          => $qty,
                'unit_price'   => $price,
                'line_total'   => $lineTotal,
                'points_each'  => $pointsEach,
                'points_total' => $pointsTotal,
            ];

            $subtotal += $lineTotal;
            $points   += $pointsTotal;
        }

        return [$items, moneyRound($subtotal), $points];
    }

    /** @return array{0:array, 1:float} */
    private static function buildPayments(array $raw): array
    {
        $payments = [];
        $paid     = 0.0;

        foreach ($raw as $p) {
            $method = (string)($p['method'] ?? '');
            $amount = moneyRound(parseNumber($p['amount'] ?? 0));

            if ($amount <= 0) {
                continue;
            }
            if (!isset(PAYMENT_METHODS[$method])) {
                throw new InvoiceException('روش پرداخت نامعتبر است.');
            }

            $payments[] = [
                'method' => $method,
                'amount' => $amount,
                'ref_no' => self::trimText($p['ref_no'] ?? null, 64),
            ];
            $paid += $amount;
        }

        return [$payments, moneyRound($paid)];
    }

    /**
     * آیا این فاکتور به تایید سرپرست نیاز دارد؟
     * هر دو کنترل به‌صورت پیش‌فرض غیرفعال‌اند و فقط از تنظیمات ادمین روشن می‌شوند.
     */
    private static function needsApproval(array $items, float $discount, float $subtotal): bool
    {
        // --- سقف تخفیف ---
        if (App::enabled('enforce_discount_cap') && $discount > 0) {
            $capPercent = App::getFloat('discount_cap_percent', 100);
            $capAmount  = App::getFloat('discount_cap_amount', 0);

            if ($subtotal > 0 && ($discount / $subtotal * 100) > $capPercent) {
                return true;
            }
            if ($capAmount > 0 && $discount > $capAmount) {
                return true;
            }
        }

        // --- کف قیمت ---
        // چون کالا قیمت ثابت ندارد، مبنا میانگین قیمت فروش ۹۰ روز گذشته همان کالاست.
        if (App::enabled('enforce_price_floor') && $items) {
            $floorPercent = App::getFloat('price_floor_percent', 0);
            if ($floorPercent > 0) {
                $ids = array_column($items, 'product_id');
                $ph  = implode(',', array_fill(0, count($ids), '?'));
                $avg = [];
                $rows = DB::all(
                    "SELECT product_id, AVG(unit_price) AS avg_price
                     FROM invoice_items
                     WHERE product_id IN ($ph)
                       AND created_at > (NOW() - INTERVAL 90 DAY)
                       AND unit_price > 0
                     GROUP BY product_id",
                    $ids
                );
                foreach ($rows as $r) {
                    $avg[(int)$r['product_id']] = (float)$r['avg_price'];
                }

                foreach ($items as $it) {
                    $ref = $avg[$it['product_id']] ?? 0.0;
                    // کالای تازه که سابقه فروش ندارد مشمول کف قیمت نمی‌شود
                    if ($ref > 0 && $it['unit_price'] < ($ref * $floorPercent / 100)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * اثر فاکتور روی مانده حساب مشتری + ثبت در دفتر حساب.
     * مقدار مثبت یعنی بدهی مشتری زیاد شده، منفی یعنی پرداخت کرده.
     */
    private static function applyToCustomerBalance(
        int $customerId,
        int $invoiceId,
        float $delta,
        int $userId,
        string $now
    ): void {
        if (moneyEquals($delta, 0)) {
            return;
        }

        // قفل ردیف مشتری تا دو ثبت هم‌زمان مانده را خراب نکنند
        $row = DB::one('SELECT balance_due, debt_since FROM customers WHERE id = ? FOR UPDATE', [$customerId]);
        $before = (float)($row['balance_due'] ?? 0);
        $after  = moneyRound($before + $delta);

        // «از کِی بدهکار است» — با تسویه کامل پاک می‌شود، با بدهی تازه دوباره ثبت
        $debtSince = $row['debt_since'] ?? null;
        if ($after > 0.005 && $before <= 0.005) {
            $debtSince = $now;
        } elseif ($after <= 0.005) {
            $debtSince = null;
        }

        DB::update('customers', [
            'balance_due' => $after,
            'debt_since'  => $debtSince,
            'updated_at'  => $now,
        ], 'id = ?', [$customerId]);

        DB::insert('customer_ledger', [
            'customer_id'   => $customerId,
            'invoice_id'    => $invoiceId,
            'entry_type'    => $delta > 0 ? 'debt' : 'credit',
            'amount'        => abs($delta),
            'balance_after' => $after,
            'created_by'    => $userId,
            'created_at'    => $now,
        ]);
    }

    /** شماره فاکتور: F-<سال شمسی>-<شماره ترتیبی> مثل F-1405-00042 */
    private static function nextInvoiceNo(): string
    {
        [$jy] = Jalali::today();
        $seq  = DB::nextCounter('invoice', (string)$jy);
        return sprintf('%s-%d-%05d', App::get('invoice_prefix', 'F'), $jy, $seq);
    }

    public static function nextLoadingNo(): string
    {
        [$jy] = Jalali::today();
        $seq  = DB::nextCounter('loading', (string)$jy);
        return sprintf('%s-%d-%05d', App::get('loading_prefix', 'L'), $jy, $seq);
    }

    // -----------------------------------------------------------------
    // تغییر وضعیت
    // -----------------------------------------------------------------

    /**
     * تغییر وضعیت سفارش توسط سرپرست/ادمین.
     * لغو سفارش، اثر مالی‌اش روی حساب مشتری را برمی‌گرداند.
     */
    public static function changeStatus(int $invoiceId, string $status, int $userId): void
    {
        if (!isset(ORDER_STATUS[$status])) {
            throw new InvoiceException('وضعیت نامعتبر است.');
        }

        DB::transaction(static function () use ($invoiceId, $status, $userId) {
            $inv = DB::one(
                'SELECT id, status, customer_id, balance_due, invoice_no
                 FROM invoices WHERE id = ? FOR UPDATE',
                [$invoiceId]
            );
            if (!$inv) {
                throw new InvoiceException('فاکتور یافت نشد.');
            }

            $old = $inv['status'];
            if ($old === $status) {
                return;
            }

            $now = date('Y-m-d H:i:s');

            // اثر مالی: لغو → برگرداندن، بازگشت از لغو → اعمال دوباره
            $delta = (float)$inv['balance_due'];
            if ($status === 'cancelled' && $old !== 'cancelled') {
                self::applyToCustomerBalance((int)$inv['customer_id'], $invoiceId, -$delta, $userId, $now);
            } elseif ($old === 'cancelled' && $status !== 'cancelled') {
                self::applyToCustomerBalance((int)$inv['customer_id'], $invoiceId, $delta, $userId, $now);
            }

            DB::update('invoices', [
                'status'            => $status,
                'status_changed_by' => $userId,
                'status_changed_at' => $now,
                'updated_at'        => $now,
            ], 'id = ?', [$invoiceId]);

            Audit::log('invoice_status', 'invoice', $invoiceId, [
                'no'   => $inv['invoice_no'],
                'from' => $old,
                'to'   => $status,
            ]);
        });
    }

    /** تایید فاکتوری که از سقف تخفیف/کف قیمت رد شده */
    public static function approve(int $invoiceId, int $userId): void
    {
        $now = date('Y-m-d H:i:s');
        DB::update('invoices', [
            'approved_by' => $userId,
            'approved_at' => $now,
            'updated_at'  => $now,
        ], 'id = ? AND requires_approval = 1', [$invoiceId]);

        Audit::log('invoice_approve', 'invoice', $invoiceId);
    }

    // -----------------------------------------------------------------
    // ابزار
    // -----------------------------------------------------------------

    private static function normalizeKey($key): ?string
    {
        if (!is_string($key)) {
            return null;
        }
        $key = trim($key);
        if ($key === '' || !preg_match('/^[A-Za-z0-9_.\-]{8,64}$/', $key)) {
            return null;
        }
        return $key;
    }

    private static function trimText($v, int $max): ?string
    {
        if ($v === null) {
            return null;
        }
        $s = trim((string)$v);
        if ($s === '') {
            return null;
        }
        return mb_substr($s, 0, $max, 'UTF-8');
    }

    /** شماره تلفن: ارقام فارسی → لاتین، حذف فاصله و خط تیره */
    public static function normalizePhone($v): ?string
    {
        if ($v === null) {
            return null;
        }
        $s = preg_replace('/[^0-9+]/', '', Jalali::enDigits(trim((string)$v))) ?? '';
        return $s === '' ? null : mb_substr($s, 0, 20, 'UTF-8');
    }

    private static function parseClientTime($v): ?string
    {
        if (!is_string($v) || trim($v) === '') {
            return null;
        }
        $t = strtotime($v);
        if ($t === false) {
            return null;
        }
        // زمان ساعتِ گوشیِ کارمند ممکن است اشتباه باشد؛ بازه معقول را محدود می‌کنیم
        if ($t > time() + 86400 || $t < time() - (86400 * 90)) {
            return null;
        }
        return date('Y-m-d H:i:s', $t);
    }
}
