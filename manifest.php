<?php
/**
 * مانیفست PWA — به‌صورت پویا ساخته می‌شود تا نام شرکت و مسیر نصب
 * (base_path) را از تنظیمات بگیرد.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/manifest+json; charset=utf-8');
// چون به تم کاربر وابسته است، کش عمومی نمی‌شود
header('Cache-Control: private, max-age=600');

$name  = (string)App::get('company_name', 'سامانه پخش');
$start = url('index.php');

echo json_encode([
    'name'             => $name . ' — سامانه پخش',
    'short_name'       => mb_substr($name, 0, 12, 'UTF-8'),
    'description'      => 'سامانه مدیریت عملیات پخش مواد غذایی',
    'lang'             => 'fa',
    'dir'              => 'rtl',
    'start_url'        => $start,
    'scope'            => url(''),
    'display'          => 'standalone',
    'orientation'      => 'portrait-primary',
    // رنگ صفحه شروع و نوار وضعیت با تم انتخابی کاربر هماهنگ می‌شود
    'background_color' => themeColor(),
    'theme_color'      => themeColor(),
    'categories'       => ['business', 'productivity'],
    'icons' => [
        ['src' => url('assets/icons/icon.svg'),               'sizes' => 'any',     'type' => 'image/svg+xml'],
        ['src' => url('assets/icons/icon-192.png'),           'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => url('assets/icons/icon-512.png'),           'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => url('assets/icons/icon-maskable-512.png'),  'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
    'shortcuts' => [
        [
            'name'  => 'ویزیت تلفنی',
            'url'   => url('task.php?type=1'),
            'icons' => [['src' => url('assets/icons/icon-192.png'), 'sizes' => '192x192']],
        ],
        [
            'name'  => 'دریافت پول',
            'url'   => url('task.php?type=6'),
            'icons' => [['src' => url('assets/icons/icon-192.png'), 'sizes' => '192x192']],
        ],
        [
            'name'  => 'فاکتورها',
            'url'   => url('invoices.php'),
            'icons' => [['src' => url('assets/icons/icon-192.png'), 'sizes' => '192x192']],
        ],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
