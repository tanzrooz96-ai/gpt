<?php
/**
 * بازمحاسبه مانده حساب مشتریان از روی فاکتورها.
 *
 * ستون customers.balance_due برای سرعت گزارش‌گیری denormalize شده است.
 * این ابزار آن را از صفر و بر اساس فاکتورهای غیرلغو بازمی‌سازد — برای
 * وقتی که داده دستی در دیتابیس تغییر کرده یا از بک‌آپ بازیابی شده است.
 *
 * اجرا:  php tools/recalc.php          (فقط گزارش اختلاف‌ها)
 *        php tools/recalc.php --apply  (اعمال اصلاح)
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('این ابزار فقط از خط فرمان اجرا می‌شود.');
}

require dirname(__DIR__) . '/includes/bootstrap.php';

$apply = in_array('--apply', $argv, true);

echo $apply ? "حالت: اعمال اصلاح\n" : "حالت: فقط گزارش (برای اعمال --apply بدهید)\n";
echo str_repeat('-', 62) . "\n";

$fixed = 0;
$checked = 0;
$lastId = 0;

// صفحه‌به‌صفحه تا روی دیتابیس بزرگ حافظه پر نشود
while (true) {
    $customers = DB::all(
        'SELECT id, name, balance_due, debt_since FROM customers
         WHERE id > ? ORDER BY id LIMIT 500',
        [$lastId]
    );
    if (!$customers) {
        break;
    }

    foreach ($customers as $c) {
        $checked++;
        $lastId = (int)$c['id'];

        // مانده واقعی = مجموع (total − paid) روی فاکتورهای غیرلغو
        $real = (float)DB::scalar(
            'SELECT COALESCE(SUM(total - paid_amount), 0) FROM invoices
             WHERE customer_id = ? AND status <> "cancelled"',
            [$lastId]
        );
        $stored = (float)$c['balance_due'];

        if (abs($real - $stored) < 0.005) {
            continue;
        }

        printf("  #%-5d %-30s ثبت‌شده: %14s   واقعی: %14s\n",
            $lastId,
            mb_substr($c['name'], 0, 28, 'UTF-8'),
            number_format($stored, 2),
            number_format($real, 2)
        );
        $fixed++;

        if (!$apply) {
            continue;
        }

        // قدیمی‌ترین فاکتور تسویه‌نشده = مبنای «از کِی بدهکار است»
        $debtSince = null;
        if ($real > 0.005) {
            $debtSince = DB::scalar(
                'SELECT MIN(created_at) FROM invoices
                 WHERE customer_id = ? AND status <> "cancelled" AND balance_due > 0',
                [$lastId]
            ) ?: date('Y-m-d H:i:s');
        }

        DB::update('customers', [
            'balance_due' => round($real, 2),
            'debt_since'  => $debtSince,
            'updated_at'  => date('Y-m-d H:i:s'),
        ], 'id = ?', [$lastId]);
    }
}

echo str_repeat('-', 62) . "\n";
echo "بررسی‌شده: {$checked} مشتری\n";
echo ($apply ? "اصلاح‌شده: " : "نیازمند اصلاح: ") . "{$fixed}\n";

if ($fixed > 0 && $apply) {
    Audit::log('balance_recalc', 'customers', null, ['fixed' => $fixed, 'checked' => $checked]);
}
