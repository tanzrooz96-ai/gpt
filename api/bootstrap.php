<?php
/**
 * داده‌ی اولیه برای صفحات ثبت کار + کش آفلاین (IndexedDB):
 * کالاهای فعال، مشتریان، لیست کارمندان فعال (برای بارگیری)، تنظیمات لازم کلاینت.
 */
require_once __DIR__ . '/../includes/auth.php';

$u = api_require_login();

$products = qAll('SELECT id, name, image_path, points FROM products WHERE is_active = 1 ORDER BY sort_order, name');
$customers = qAll('SELECT id, name, phone, address FROM customers ORDER BY id DESC LIMIT 5000');
$employees = qAll("SELECT id, full_name FROM users WHERE is_active = 1 ORDER BY full_name");

$features = [];
foreach (array_keys(WORK_TYPES) as $t) {
    $features['work_' . $t] = feature_enabled('feature_work_' . $t);
}

json_out([
    'ok' => true,
    'user' => $u,
    'products' => $products,
    'customers' => $customers,
    'employees' => $employees,
    'features' => $features,
    'limits' => [
        'enabled' => setting('limits_enabled', '0') === '1',
        'min_unit_price' => (int) setting('limit_min_unit_price', 0),
        'max_discount' => (int) setting('limit_max_discount', 0),
    ],
    'server_time' => date('Y-m-d H:i:s'),
]);
