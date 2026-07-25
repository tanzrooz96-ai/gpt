<?php
/**
 * GET  api/products.php            → کالاهای فعال (برای گرید فاکتور و کش آفلاین)
 * POST api/products.php            → افزودن/ویرایش/تغییر وضعیت (ادمین و سرپرست)
 */
declare(strict_types=1);
require __DIR__ . '/_boot.php';

Auth::requireCan('product.view');

// ---------------------------------------------------------------------
// خواندن
// ---------------------------------------------------------------------
if (!isPost()) {
    $onlyActive = inputInt('all', 0) !== 1 || !Auth::can('product.manage');

    $rows = DB::all(
        'SELECT id, name, image_path, points, is_active, sort_order
         FROM products
         ' . ($onlyActive ? 'WHERE is_active = 1' : '') . '
         ORDER BY sort_order, name
         LIMIT 2000'
    );

    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'id'     => (int)$r['id'],
            'name'   => $r['name'],
            'points' => (int)$r['points'],
            'active' => (int)$r['is_active'] === 1,
            'image'  => $r['image_path'] ? url('uploads/products/' . $r['image_path']) : null,
        ];
    }

    jsonOk(['products' => $out, 'count' => count($out)]);
}

// ---------------------------------------------------------------------
// نوشتن
// ---------------------------------------------------------------------
Auth::requireCan('product.manage');
$in     = requirePost();
$action = (string)($in['action'] ?? '');
$now    = date('Y-m-d H:i:s');

if ($action === 'toggle') {
    $id = (int)($in['id'] ?? 0);
    $p  = DB::one('SELECT id, is_active, name FROM products WHERE id = ? LIMIT 1', [$id]);
    if (!$p) {
        jsonError('کالا یافت نشد.', 404);
    }

    $new = (int)$p['is_active'] === 1 ? 0 : 1;
    DB::update('products', ['is_active' => $new, 'updated_at' => $now], 'id = ?', [$id]);
    Audit::log('product_toggle', 'product', $id, ['name' => $p['name'], 'active' => $new]);

    jsonOk(['id' => $id, 'active' => $new === 1]);
}

if ($action === 'save') {
    $id     = (int)($in['id'] ?? 0);
    $name   = trim((string)($in['name'] ?? ''));
    $points = (int)parseNumber($in['points'] ?? 1);

    if ($name === '') {
        jsonError('نام کالا الزامی است.');
    }
    if ($points < 0 || $points > 100000) {
        jsonError('امتیاز کالا باید عددی بین ۰ تا ۱۰۰۰۰۰ باشد.');
    }
    $name = mb_substr($name, 0, 160, 'UTF-8');

    if ($id > 0) {
        DB::update('products', [
            'name'       => $name,
            'points'     => $points,
            'sort_order' => (int)parseNumber($in['sort_order'] ?? 0),
            'updated_at' => $now,
        ], 'id = ?', [$id]);
        Audit::log('product_update', 'product', $id, ['name' => $name, 'points' => $points]);
    } else {
        $dupe = DB::scalar('SELECT id FROM products WHERE name = ? LIMIT 1', [$name]);
        if ($dupe) {
            jsonError('کالایی با همین نام از قبل وجود دارد.');
        }
        $id = DB::insert('products', [
            'name'       => $name,
            'points'     => $points,
            'sort_order' => (int)parseNumber($in['sort_order'] ?? 0),
            'is_active'  => 1,
            'created_by' => Auth::id(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        Audit::log('product_create', 'product', $id, ['name' => $name, 'points' => $points]);
    }

    jsonOk(['id' => $id]);
}

jsonError('عملیات نامعتبر است.');
