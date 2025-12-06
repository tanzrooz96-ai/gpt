<?php
/**
 * API برای دریافت تاریخچه خرید مشتری
 */
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/jalali.php';

header('Content-Type: application/json; charset=utf-8');

$auth = new Auth($pdo);
if (!$auth->check()) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$customerId = (int)($_GET['customer_id'] ?? 0);
$limit = min(10, max(1, (int)($_GET['limit'] ?? 5)));

if (!$customerId) {
    echo json_encode(['success' => false, 'error' => 'Customer ID required']);
    exit;
}

try {
    // دریافت اطلاعات مشتری
    $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
    $stmt->execute([$customerId]);
    $customer = $stmt->fetch();
    
    if (!$customer) {
        echo json_encode(['success' => false, 'error' => 'Customer not found']);
        exit;
    }
    
    // دریافت تاریخچه خریدها (فاکتورها)
    $stmt = $pdo->prepare("
        SELECT i.*,
               u.full_name as visitor_name,
               u.visitor_code,
               u.color_code as visitor_color,
               (SELECT SUM(quantity) FROM invoice_items WHERE invoice_id = i.id) as total_qty
        FROM invoices i
        JOIN users u ON i.user_id = u.id
        WHERE i.customer_id = ?
        ORDER BY i.created_at DESC
        LIMIT ?
    ");
    $stmt->execute([$customerId, $limit]);
    $invoices = $stmt->fetchAll();
    
    $history = [];
    foreach ($invoices as $inv) {
        // Get items for this invoice
        $stmtItems = $pdo->prepare("
            SELECT ii.quantity, p.name as product_name, p.code as product_code
            FROM invoice_items ii
            JOIN products p ON ii.product_id = p.id
            WHERE ii.invoice_id = ?
            LIMIT 5
        ");
        $stmtItems->execute([$inv['id']]);
        $items = $stmtItems->fetchAll();
        
        $history[] = [
            'id' => $inv['id'],
            'invoice_number' => $inv['invoice_number'],
            'date' => jdate('Y/m/d', strtotime($inv['created_at'])),
            'time' => date('H:i', strtotime($inv['created_at'])),
            'visitor' => [
                'name' => $inv['visitor_name'],
                'code' => $inv['visitor_code'],
                'color' => $inv['visitor_color'] ?: '#3B82F6'
            ],
            'total_qty' => (int)$inv['total_qty'],
            'total_amount' => (int)$inv['total_amount'],
            'status' => $inv['status'],
            'items' => array_map(function($item) {
                return [
                    'name' => $item['product_name'],
                    'code' => $item['product_code'],
                    'qty' => (int)$item['quantity']
                ];
            }, $items)
        ];
    }
    
    // دریافت آمار کلی
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_orders,
            COALESCE(SUM(total_amount), 0) as total_amount,
            COALESCE(SUM((SELECT SUM(quantity) FROM invoice_items WHERE invoice_id = i.id)), 0) as total_qty,
            MAX(created_at) as last_order
        FROM invoices i
        WHERE customer_id = ?
    ");
    $stmt->execute([$customerId]);
    $stats = $stmt->fetch();
    
    echo json_encode([
        'success' => true,
        'customer' => [
            'id' => $customer['id'],
            'name' => $customer['name'],
            'phone' => $customer['phone'],
            'address' => $customer['address'],
            'city' => $customer['city'] ?? '',
            'region' => $customer['region'] ?? '',
            'color' => $customer['color_status'] ?? 'gray'
        ],
        'stats' => [
            'total_orders' => (int)$stats['total_orders'],
            'total_amount' => (int)$stats['total_amount'],
            'total_qty' => (int)$stats['total_qty'],
            'last_order' => $stats['last_order'] ? jdate('Y/m/d', strtotime($stats['last_order'])) : null
        ],
        'history' => $history
    ]);
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
