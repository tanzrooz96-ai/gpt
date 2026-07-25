<?php
/**
 * GET  /api/products.php                    لیست کالاهای فعال (همه) / همه‌ی کالاها با all=1 (ادمین/سرپرست)
 * POST /api/products.php                    ساخت/ویرایش کالا — multipart (عکس) یا JSON (ادمین/سرپرست)
 * POST /api/products.php {toggle: id}       فعال/غیرفعال
 */
require_once __DIR__ . '/../includes/auth.php';

$u = api_require_login();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!empty($_GET['all'])) {
        api_require_role('admin', 'supervisor');
        $rows = qAll('SELECT * FROM products ORDER BY sort_order, name');
    } else {
        $rows = qAll('SELECT id, name, image_path, points FROM products WHERE is_active = 1 ORDER BY sort_order, name');
    }
    json_out(['ok' => true, 'products' => $rows]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    api_require_csrf();
    api_require_role('admin', 'supervisor');

    // JSON: فعال/غیرفعال یا ویرایش بدون عکس
    if (str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
        $d = json_in();
        if (!empty($d['toggle'])) {
            $id = (int) $d['toggle'];
            q('UPDATE products SET is_active = 1 - is_active WHERE id = ?', [$id]);
            $p = qOne('SELECT name, is_active FROM products WHERE id = ?', [$id]);
            log_event('product.toggle', 'تغییر وضعیت کالا: ' . ($p['name'] ?? $id));
            json_out(['ok' => true, 'is_active' => (int) ($p['is_active'] ?? 0)]);
        }
        json_out(['ok' => false, 'message' => 'درخواست نامعتبر'], 422);
    }

    // multipart: ساخت یا ویرایش با عکس
    $id = (int) ($_POST['id'] ?? 0);
    $name = trim((string) ($_POST['name'] ?? ''));
    $points = max(0, (int) ($_POST['points'] ?? 1));
    if ($name === '') {
        json_out(['ok' => false, 'message' => 'نام کالا الزامی است'], 422);
    }

    $imagePath = null;
    if (!empty($_FILES['image']['tmp_name']) && is_uploaded_file($_FILES['image']['tmp_name'])) {
        $imagePath = product_image_store($_FILES['image']['tmp_name']);
        if ($imagePath === null) {
            json_out(['ok' => false, 'message' => 'فایل عکس نامعتبر است (jpg/png/webp، حداکثر ۵MB)'], 422);
        }
    }

    if ($id > 0) {
        $old = qOne('SELECT image_path FROM products WHERE id = ?', [$id]);
        if ($imagePath !== null) {
            q('UPDATE products SET name = ?, points = ?, image_path = ? WHERE id = ?', [mb_substr($name, 0, 150), $points, $imagePath, $id]);
            if (!empty($old['image_path']) && is_file(APP_ROOT . '/' . $old['image_path'])) {
                @unlink(APP_ROOT . '/' . $old['image_path']);
            }
        } else {
            q('UPDATE products SET name = ?, points = ? WHERE id = ?', [mb_substr($name, 0, 150), $points, $id]);
        }
        log_event('product.update', "ویرایش کالا #$id: $name");
        json_out(['ok' => true, 'id' => $id]);
    }

    q('INSERT INTO products (name, points, image_path) VALUES (?,?,?)', [mb_substr($name, 0, 150), $points, $imagePath]);
    $id = (int) db()->lastInsertId();
    log_event('product.create', "ثبت کالای جدید #$id: $name");
    json_out(['ok' => true, 'id' => $id]);
}

json_out(['ok' => false, 'message' => 'متد نامعتبر'], 405);

/** ذخیره‌ی امن عکس کالا: اعتبارسنجی نوع واقعی + ری‌سایز به حداکثر ۶۰۰px با GD */
function product_image_store(string $tmp): ?string
{
    if (filesize($tmp) > 5 * 1024 * 1024) {
        return null;
    }
    $info = @getimagesize($tmp);
    if ($info === false) {
        return null;
    }
    [$w, $h, $type] = $info;
    $img = match ($type) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp),
        IMAGETYPE_PNG  => @imagecreatefrompng($tmp),
        IMAGETYPE_WEBP => @imagecreatefromwebp($tmp),
        default        => null,
    };
    if (!$img) {
        return null;
    }

    $max = 600;
    if ($w > $max || $h > $max) {
        $scale = min($max / $w, $max / $h);
        $nw = (int) round($w * $scale);
        $nh = (int) round($h * $scale);
        $resized = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($resized, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);
        $img = $resized;
    }

    $dir = UPLOAD_DIR . '/products';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $rel = 'uploads/products/p_' . bin2hex(random_bytes(8)) . '.jpg';
    imagejpeg($img, APP_ROOT . '/' . $rel, 84);
    imagedestroy($img);
    return $rel;
}
