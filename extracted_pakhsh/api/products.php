<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

$auth = new Auth($pdo);
if (!$auth->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    // Check if requesting invoice items
    $invoiceId = (int)($_GET['invoice_id'] ?? 0);
    if ($invoiceId) {
        $stmt = $pdo->prepare("SELECT ii.*, p.name as product_name, p.code as product_code, p.unit
            FROM invoice_items ii
            JOIN products p ON ii.product_id = p.id
            WHERE ii.invoice_id = ?
            ORDER BY ii.id");
        $stmt->execute([$invoiceId]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'items' => $items]);
        exit;
    }
    
    $search = $_GET['search'] ?? '';
    $category = $_GET['category'] ?? '';
    $featured = isset($_GET['featured']);
    $limit = min(100, (int)($_GET['limit'] ?? 50));
    
    $where = "is_active = 1";
    $params = [];
    
    if ($search) {
        $where .= " AND (name LIKE ? OR code LIKE ? OR barcode LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    
    if ($category) {
        $where .= " AND category = ?";
        $params[] = $category;
    }
    
    if ($featured) {
        $where .= " AND is_featured = 1";
    }
    
    $sql = "SELECT id, name, code, barcode, category, brand, price, stock, unit, points, image, is_featured
            FROM products 
            WHERE $where 
            ORDER BY is_featured DESC, category, name 
            LIMIT $limit";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['success' => true, 'products' => $products]);
    
} elseif ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $action = $input['action'] ?? '';
    
    if ($action === 'update_stock') {
        $product_id = (int)($input['product_id'] ?? 0);
        $stock = (int)($input['stock'] ?? 0);
        
        if ($product_id) {
            $stmt = $pdo->prepare("UPDATE products SET stock = ? WHERE id = ?");
            $stmt->execute([$stock, $product_id]);
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Invalid product']);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
    
} else {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
}
