<?php
/**
 * کوئری‌های گزارش‌گیری — همه در یک جا.
 *
 * قواعدی که همه‌جا رعایت شده:
 *   * هر کوئری LIMIT دارد.
 *   * فیلتر بازه همیشه روی created_at با ایندکس است (>= from و < to).
 *   * گروه‌بندی روزانه با DATE(created_at) انجام می‌شود ولی محدوده
 *     بازه از ایندکس استفاده می‌کند، پس اسکن کامل جدول رخ نمی‌دهد.
 *   * فاکتورهای لغوشده از همه گزارش‌های مالی کنار گذاشته می‌شوند.
 */

declare(strict_types=1);

final class Reports
{
    /** شرط استاندارد بازه + حذف لغوشده‌ها */
    private const ACTIVE = "i.status <> 'cancelled'";

    // -----------------------------------------------------------------
    // فروش
    // -----------------------------------------------------------------

    /** خلاصه کل بازه */
    public static function salesSummary(string $from, string $to, ?int $employeeId = null): array
    {
        $sql = 'SELECT COUNT(*) AS invoices,
                       COUNT(DISTINCT i.customer_id) AS customers,
                       COALESCE(SUM(i.subtotal), 0)      AS subtotal,
                       COALESCE(SUM(i.discount), 0)      AS discount,
                       COALESCE(SUM(i.total), 0)         AS total,
                       COALESCE(SUM(i.paid_amount), 0)   AS paid,
                       COALESCE(SUM(i.balance_due), 0)   AS balance,
                       COALESCE(SUM(i.points_earned), 0) AS points
                FROM invoices i
                WHERE i.created_at >= ? AND i.created_at < ? AND ' . self::ACTIVE;
        $params = [$from, $to];

        if ($employeeId) {
            $sql .= ' AND i.employee_id = ?';
            $params[] = $employeeId;
        }

        return DB::one($sql, $params) ?: [
            'invoices' => 0, 'customers' => 0, 'subtotal' => 0, 'discount' => 0,
            'total' => 0, 'paid' => 0, 'balance' => 0, 'points' => 0,
        ];
    }

    /**
     * سری زمانی فروش، گروه‌بندی روزانه.
     * @return array<array{d:string, total:float, paid:float, cnt:int}>
     */
    public static function salesByDay(string $from, string $to, ?int $employeeId = null, int $limit = 400): array
    {
        $sql = 'SELECT DATE(i.created_at) AS d,
                       COALESCE(SUM(i.total), 0)       AS total,
                       COALESCE(SUM(i.paid_amount), 0) AS paid,
                       COUNT(*)                        AS cnt
                FROM invoices i
                WHERE i.created_at >= ? AND i.created_at < ? AND ' . self::ACTIVE;
        $params = [$from, $to];

        if ($employeeId) {
            $sql .= ' AND i.employee_id = ?';
            $params[] = $employeeId;
        }

        $sql .= ' GROUP BY DATE(i.created_at) ORDER BY d LIMIT ' . (int)$limit;
        return DB::all($sql, $params);
    }

    /** مقایسه کارمندها */
    public static function employeeComparison(string $from, string $to, int $limit = 50): array
    {
        return DB::all(
            'SELECT u.id, u.full_name, u.role,
                    COUNT(i.id)                       AS invoices,
                    COALESCE(SUM(i.total), 0)         AS total,
                    COALESCE(SUM(i.paid_amount), 0)   AS paid,
                    COALESCE(SUM(i.balance_due), 0)   AS balance,
                    COALESCE(SUM(i.points_earned), 0) AS points,
                    SUM(CASE WHEN i.task_type IN (1,2) THEN 1 ELSE 0 END) AS visits
             FROM users u
             JOIN invoices i ON i.employee_id = u.id
                            AND i.created_at >= ? AND i.created_at < ?
                            AND i.status <> "cancelled"
             GROUP BY u.id, u.full_name, u.role
             ORDER BY total DESC
             LIMIT ' . (int)$limit,
            [$from, $to]
        );
    }

    // -----------------------------------------------------------------
    // جریان نقدینگی
    // -----------------------------------------------------------------

    /** به تفکیک روش پرداخت */
    public static function cashflowByMethod(string $from, string $to, ?int $employeeId = null): array
    {
        $sql = 'SELECT p.method, COALESCE(SUM(p.amount), 0) AS amount, COUNT(*) AS cnt
                FROM payments p
                JOIN invoices i ON i.id = p.invoice_id
                WHERE p.created_at >= ? AND p.created_at < ? AND ' . self::ACTIVE;
        $params = [$from, $to];

        if ($employeeId) {
            $sql .= ' AND p.employee_id = ?';
            $params[] = $employeeId;
        }

        $sql .= ' GROUP BY p.method LIMIT 10';

        $out = [];
        foreach (DB::all($sql, $params) as $r) {
            $out[$r['method']] = ['amount' => (float)$r['amount'], 'cnt' => (int)$r['cnt']];
        }
        // روش‌های بدون تراکنش هم با صفر برگردند تا نمودار کامل باشد
        foreach (array_keys(PAYMENT_METHODS) as $m) {
            $out[$m] = $out[$m] ?? ['amount' => 0.0, 'cnt' => 0];
        }
        return $out;
    }

    /** جریان نقدینگی روزانه به تفکیک روش */
    public static function cashflowByDay(string $from, string $to, int $limit = 400): array
    {
        return DB::all(
            'SELECT DATE(p.created_at) AS d, p.method, COALESCE(SUM(p.amount), 0) AS amount
             FROM payments p
             JOIN invoices i ON i.id = p.invoice_id
             WHERE p.created_at >= ? AND p.created_at < ? AND i.status <> "cancelled"
             GROUP BY DATE(p.created_at), p.method
             ORDER BY d
             LIMIT ' . (int)$limit,
            [$from, $to]
        );
    }

    // -----------------------------------------------------------------
    // امتیاز و پورسانت
    // -----------------------------------------------------------------

    public static function commissionLeaderboard(string $from, string $to, int $limit = 50): array
    {
        $rows = DB::all(
            'SELECT u.id, u.full_name,
                    COALESCE(SUM(i.points_earned), 0) AS points,
                    COALESCE(SUM(i.total), 0)         AS total,
                    COUNT(i.id)                       AS invoices
             FROM users u
             JOIN invoices i ON i.employee_id = u.id
                            AND i.created_at >= ? AND i.created_at < ?
                            AND i.status <> "cancelled"
             GROUP BY u.id, u.full_name
             HAVING points > 0
             ORDER BY points DESC
             LIMIT ' . (int)$limit,
            [$from, $to]
        );

        // نرخ تبدیل از تنظیمات ادمین می‌آید، نه هاردکد
        foreach ($rows as &$r) {
            $r['commission'] = App::commissionFor((int)$r['points']);
        }
        return $rows;
    }

    // -----------------------------------------------------------------
    // بدهی مشتریان
    // -----------------------------------------------------------------

    /**
     * بدهکاران — از ستون denormalize شده balance_due می‌خواند،
     * پس نیازی به aggregate روی کل تاریخچه نیست.
     */
    public static function debtors(int $limit, int $offset, string $orderBy = 'amount'): array
    {
        $order = $orderBy === 'oldest'
            ? 'c.debt_since IS NULL, c.debt_since ASC'
            : 'c.balance_due DESC';

        return DB::all(
            "SELECT c.id, c.name, c.phone, c.balance_due, c.debt_since, c.last_invoice_at,
                    DATEDIFF(NOW(), c.debt_since) AS days
             FROM customers c
             WHERE c.balance_due > 0 AND c.is_active = 1
             ORDER BY $order
             LIMIT " . (int)$limit . ' OFFSET ' . (int)$offset
        );
    }

    public static function debtTotals(): array
    {
        return DB::one(
            'SELECT COUNT(*) AS cnt, COALESCE(SUM(balance_due), 0) AS total,
                    COALESCE(SUM(CASE WHEN debt_since < (NOW() - INTERVAL 30 DAY)
                                      THEN balance_due ELSE 0 END), 0) AS over30,
                    COALESCE(SUM(CASE WHEN debt_since < (NOW() - INTERVAL 90 DAY)
                                      THEN balance_due ELSE 0 END), 0) AS over90
             FROM customers WHERE balance_due > 0 AND is_active = 1'
        ) ?: ['cnt' => 0, 'total' => 0, 'over30' => 0, 'over90' => 0];
    }

    // -----------------------------------------------------------------
    // کالاها
    // -----------------------------------------------------------------

    /** پرفروش‌ترین کالاها در بازه */
    public static function topProducts(string $from, string $to, int $limit = 25, string $by = 'amount'): array
    {
        $order = match ($by) {
            'qty'    => 'qty DESC',
            'points' => 'points DESC',
            default  => 'amount DESC',
        };

        return DB::all(
            "SELECT ii.product_id,
                    COALESCE(p.name, ii.product_name) AS name,
                    p.image_path,
                    SUM(ii.qty)          AS qty,
                    SUM(ii.line_total)   AS amount,
                    SUM(ii.points_total) AS points,
                    COUNT(DISTINCT ii.invoice_id) AS invoices
             FROM invoice_items ii
             JOIN invoices i   ON i.id = ii.invoice_id
             LEFT JOIN products p ON p.id = ii.product_id
             WHERE ii.created_at >= ? AND ii.created_at < ? AND i.status <> 'cancelled'
             GROUP BY ii.product_id, name, p.image_path
             ORDER BY $order
             LIMIT " . (int)$limit,
            [$from, $to]
        );
    }

    // -----------------------------------------------------------------
    // انواع کار
    // -----------------------------------------------------------------

    public static function byTaskType(string $from, string $to, ?int $employeeId = null): array
    {
        $sql = 'SELECT i.task_type, COUNT(*) AS cnt, COALESCE(SUM(i.total), 0) AS total
                FROM invoices i
                WHERE i.created_at >= ? AND i.created_at < ? AND ' . self::ACTIVE;
        $params = [$from, $to];

        if ($employeeId) {
            $sql .= ' AND i.employee_id = ?';
            $params[] = $employeeId;
        }

        $sql .= ' GROUP BY i.task_type ORDER BY cnt DESC LIMIT 20';
        return DB::all($sql, $params);
    }

    // -----------------------------------------------------------------
    // کمکی نمودار
    // -----------------------------------------------------------------

    /**
     * پرکردن روزهای خالی بازه با صفر، تا نمودار گسست نداشته باشد.
     * @param array $rows ردیف‌هایی با کلید d = 'Y-m-d'
     * @return array{labels:array, map:array}
     */
    public static function fillDays(string $from, string $to, array $rows, string $key = 'd'): array
    {
        $byDate = [];
        foreach ($rows as $r) {
            $byDate[$r[$key]] = $r;
        }

        $labels = [];
        $dates  = [];
        $start  = strtotime($from);
        $end    = strtotime($to);

        // سقف ۳۶۶ روز تا نمودار بی‌نهایت بزرگ نشود
        for ($t = $start, $n = 0; $t < $end && $n < 366; $t += 86400, $n++) {
            $d = date('Y-m-d', $t);
            $dates[]  = $d;
            $labels[] = Jalali::format('j/n', $t);
        }

        return ['labels' => $labels, 'dates' => $dates, 'map' => $byDate];
    }

    /** استخراج یک ستون از map روزها با صفر برای روزهای خالی */
    public static function seriesFor(array $filled, string $column): array
    {
        $out = [];
        foreach ($filled['dates'] as $d) {
            $out[] = isset($filled['map'][$d]) ? (float)$filled['map'][$d][$column] : 0;
        }
        return $out;
    }
}
