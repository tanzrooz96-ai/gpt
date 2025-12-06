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
    $search = $_GET['search'] ?? '';
    $limit = min(50, (int)($_GET['limit'] ?? 20));
    $region_id = (int)($_GET['region_id'] ?? 0);
    $color = $_GET['color'] ?? '';
    
    $where = "1=1";
    $params = [];
    
    if ($search) {
        $where .= " AND (name LIKE ? OR phone LIKE ? OR code LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    
    if ($region_id) {
        $where .= " AND region_id = ?";
        $params[] = $region_id;
    }
    
    if ($color) {
        $where .= " AND color_status = ?";
        $params[] = $color;
    }
    
    $sql = "SELECT id, name, phone, address, color_status, customer_type 
            FROM customers 
            WHERE $where 
            ORDER BY name 
            LIMIT $limit";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['success' => true, 'customers' => $customers]);
    
} else {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
}
