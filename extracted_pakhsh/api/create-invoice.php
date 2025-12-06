<?php
/**
 * API ثبت فاکتور - نسخه امن با محافظت همزمانی
 */
header('Content-Type: application/json; charset=utf-8');

require_once '../config/database.php';
require_once '../includes/auth.php';

$auth = new Auth($pdo);

// بررسی ورود
if (!$auth->isLoggedIn()) {
    http_response_code(401);
    die(json_encode(['success' => false, 'message' => 'لطفاً وارد شوید']));
}

// بررسی متد
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die(json_encode(['success' => false, 'message' => 'روش نامعتبر']));
}

// بررسی CSRF Token
$csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!empty($_SESSION['csrf_token']) && !empty($csrfToken)) {
    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        http_response_code(403);
        die(json_encode(['success' => false, 'message' => 'توکن امنیتی نامعتبر']));
    }
}

$user = $auth->getUser();

// دریافت و اعتبارسنجی ورودی‌ها
$customer_id = filter_input(INPUT_POST, 'customer_id', FILTER_VALIDATE_INT);
$items = $_POST['items'] ?? [];
$notes = trim(htmlspecialchars($_POST['notes'] ?? '', ENT_QUOTES, 'UTF-8'));
$latitude = filter_input(INPUT_POST, 'latitude', FILTER_VALIDATE_FLOAT);
$longitude = filter_input(INPUT_POST, 'longitude', FILTER_VALIDATE_FLOAT);
$visit_id = filter_input(INPUT_POST, 'visit_id', FILTER_VALIDATE_INT) ?: null;

// اعتبارسنجی مشتری
if (!$customer_id || $customer_id <= 0) {
    die(json_encode(['success' => false, 'message' => 'مشتری انتخاب نشده']));
}

// بررسی وجود مشتری
$stmt = $pdo->prepare("SELECT id, name FROM customers WHERE id = ? AND is_active = 1");
$stmt->execute([$customer_id]);
$customer = $stmt->fetch();
if (!$customer) {
    die(json_encode(['success' => false, 'message' => 'مشتری یافت نشد']));
}

// اعتبارسنجی آیتم‌ها
if (empty($items) || !is_array($items)) {
    die(json_encode(['success' => false, 'message' => 'سبد خرید خالی است']));
}

// پاکسازی و اعتبارسنجی آیتم‌ها
$cleanItems = [];
foreach ($items as $productId => $qty) {
    $productId = filter_var($productId, FILTER_VALIDATE_INT);
    $qty = filter_var($qty, FILTER_VALIDATE_INT);
    
    if ($productId > 0 && $qty > 0) {
        $cleanItems[$productId] = $qty;
    }
}

if (empty($cleanItems)) {
    die(json_encode(['success' => false, 'message' => 'کالای معتبری انتخاب نشده']));
}

try {
    // ========================================
    // شروع تراکنش با سطح ایزوله SERIALIZABLE
    // برای جلوگیری از Race Condition
    // ========================================
    $pdo->exec("SET TRANSACTION ISOLATION LEVEL SERIALIZABLE");
    $pdo->beginTransaction();
    
    $totalAmount = 0;
    $totalPoints = 0;
    $validItems = [];
    
    foreach ($cleanItems as $productId => $qty) {
        // ========================================
        // قفل سطر محصول با FOR UPDATE
        // جلوگیری از خواندن همزمان توسط درخواست‌های دیگر
        // ========================================
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ? AND is_active = 1 FOR UPDATE");
        $stmt->execute([$productId]);
        $product = $stmt->fetch();
        
        if (!$product) {
            continue;
        }
        
        // بررسی موجودی با قفل
        if ($product['stock'] < $qty) {
            $pdo->rollBack();
            die(json_encode([
                'success' => false, 
                'message' => "موجودی «{$product['name']}» کافی نیست. موجودی فعلی: {$product['stock']}"
            ]));
        }
        
        $validItems[] = [
            'product' => $product,
            'qty' => $qty,
            'price' => $product['price'],
            'points' => $product['points'] * $qty
        ];
        
        $totalAmount += $product['price'] * $qty;
        $totalPoints += $product['points'] * $qty;
    }
    
    if (empty($validItems)) {
        $pdo->rollBack();
        die(json_encode(['success' => false, 'message' => 'کالای معتبری انتخاب نشده']));
    }
    
    // ========================================
    // تولید شماره فاکتور یکتا با قفل
    // ========================================
    $today = date('Ymd');
    
    // قفل جدول فاکتورها برای تولید شماره یکتا
    $stmt = $pdo->query("SELECT COUNT(*) + 1 as num FROM invoices WHERE DATE(created_at) = CURDATE() FOR UPDATE");
    $num = $stmt->fetch()['num'];
    
    // تولید شماره با تلاش مجدد در صورت تکراری بودن
    $maxAttempts = 5;
    $invoiceNumber = null;
    
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        $candidate = "INV-{$today}-" . str_pad($num + $attempt, 4, '0', STR_PAD_LEFT);
        
        $stmt = $pdo->prepare("SELECT id FROM invoices WHERE invoice_number = ?");
        $stmt->execute([$candidate]);
        
        if (!$stmt->fetch()) {
            $invoiceNumber = $candidate;
            break;
        }
    }
    
    if (!$invoiceNumber) {
        // اگر باز هم تکراری بود، از timestamp استفاده کن
        $invoiceNumber = "INV-{$today}-" . time() . rand(10, 99);
    }
    
    // ایجاد فاکتور
    $stmt = $pdo->prepare("
        INSERT INTO invoices (invoice_number, user_id, customer_id, visit_id, total_amount, total_points, notes, latitude, longitude) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $invoiceNumber,
        $user['id'],
        $customer_id,
        $visit_id,
        $totalAmount,
        $totalPoints,
        $notes,
        $latitude ?: null,
        $longitude ?: null
    ]);
    
    $invoiceId = $pdo->lastInsertId();
    
    // افزودن آیتم‌ها و کاهش موجودی
    foreach ($validItems as $item) {
        // افزودن آیتم
        $stmt = $pdo->prepare("
            INSERT INTO invoice_items (invoice_id, product_id, quantity, unit_price, points) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $invoiceId,
            $item['product']['id'],
            $item['qty'],
            $item['price'],
            $item['points']
        ]);
        
        // کاهش موجودی (اتمیک)
        $stmt = $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?");
        $result = $stmt->execute([$item['qty'], $item['product']['id'], $item['qty']]);
        
        // بررسی موفقیت کاهش موجودی
        if ($stmt->rowCount() === 0) {
            $pdo->rollBack();
            die(json_encode([
                'success' => false, 
                'message' => "خطا در بروزرسانی موجودی «{$item['product']['name']}»"
            ]));
        }
    }
    
    // افزودن امتیاز به کاربر
    $stmt = $pdo->prepare("UPDATE users SET total_points = total_points + ?, invoice_count = invoice_count + 1 WHERE id = ?");
    $stmt->execute([$totalPoints, $user['id']]);
    
    // ثبت تاریخچه امتیاز
    $stmt = $pdo->prepare("
        INSERT INTO point_history (user_id, points, type, description, reference_id) 
        VALUES (?, ?, 'earned', ?, ?)
    ");
    $stmt->execute([$user['id'], $totalPoints, "فاکتور $invoiceNumber", $invoiceId]);
    
    // بروزرسانی مشتری
    $stmt = $pdo->prepare("UPDATE customers SET last_order = NOW(), color_status = 'green' WHERE id = ?");
    $stmt->execute([$customer_id]);
    
    // ثبت فعالیت
    logActivity($user['id'], 'invoice_created', json_encode([
        'invoice_number' => $invoiceNumber,
        'customer' => $customer['name'],
        'amount' => $totalAmount,
        'items_count' => count($validItems)
    ], JSON_UNESCAPED_UNICODE));
    
    // تأیید تراکنش
    $pdo->commit();
    
    // پاسخ موفق
    echo json_encode([
        'success' => true,
        'message' => 'فاکتور با موفقیت ثبت شد',
        'invoice_number' => $invoiceNumber,
        'invoice_id' => $invoiceId,
        'total_amount' => $totalAmount,
        'total_points' => $totalPoints,
        'items_count' => count($validItems)
    ]);
    
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    
    // لاگ خطا (در محیط تولید)
    error_log("Invoice Error: " . $e->getMessage());
    
    // بررسی نوع خطا
    if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
        echo json_encode(['success' => false, 'message' => 'شماره فاکتور تکراری است. لطفاً دوباره تلاش کنید.']);
    } elseif (strpos($e->getMessage(), 'Lock wait timeout') !== false) {
        echo json_encode(['success' => false, 'message' => 'سرور شلوغ است. لطفاً دوباره تلاش کنید.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'خطا در ثبت فاکتور. لطفاً دوباره تلاش کنید.']);
    }
    
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    
    error_log("Invoice Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'خطای غیرمنتظره رخ داد']);
}
