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

$user = $auth->getUser();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $action = $input['action'] ?? $_POST['action'] ?? '';
    
    if ($action === 'save_order') {
        $route_id = (int)($input['route_id'] ?? 0);
        $orders = $input['orders'] ?? [];
        
        if ($route_id && !empty($orders)) {
            foreach ($orders as $customer_id => $sort_order) {
                $stmt = $pdo->prepare("UPDATE customer_routes SET sort_order = ? WHERE route_id = ? AND customer_id = ?");
                $stmt->execute([(int)$sort_order, $route_id, (int)$customer_id]);
            }
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Invalid data']);
        }
    } elseif ($action === 'add_customer') {
        $route_id = (int)($input['route_id'] ?? 0);
        $customer_id = (int)($input['customer_id'] ?? 0);
        
        // Check if already exists
        $stmt = $pdo->prepare("SELECT id FROM customer_routes WHERE route_id = ? AND customer_id = ?");
        $stmt->execute([$route_id, $customer_id]);
        if ($stmt->fetch()) {
            echo json_encode(['success' => false, 'error' => 'مشتری قبلاً اضافه شده']);
            exit;
        }
        
        // Get max sort order
        $stmt = $pdo->prepare("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM customer_routes WHERE route_id = ?");
        $stmt->execute([$route_id]);
        $sortOrder = $stmt->fetchColumn();
        
        $stmt = $pdo->prepare("INSERT INTO customer_routes (route_id, customer_id, sort_order) VALUES (?, ?, ?)");
        if ($stmt->execute([$route_id, $customer_id, $sortOrder])) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'خطا در افزودن']);
        }
    } elseif ($action === 'remove_customer') {
        $route_id = (int)($input['route_id'] ?? 0);
        $customer_id = (int)($input['customer_id'] ?? 0);
        
        $stmt = $pdo->prepare("DELETE FROM customer_routes WHERE route_id = ? AND customer_id = ?");
        $stmt->execute([$route_id, $customer_id]);
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
} elseif ($method === 'GET') {
    $route_id = (int)($_GET['route_id'] ?? 0);
    
    if ($route_id) {
        $stmt = $pdo->prepare("SELECT c.id, c.name, c.phone, c.address, c.color_status, cr.sort_order
            FROM customers c
            JOIN customer_routes cr ON c.id = cr.customer_id
            WHERE cr.route_id = ?
            ORDER BY cr.sort_order");
        $stmt->execute([$route_id]);
        $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'customers' => $customers]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Route ID required']);
    }
} else {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
}
