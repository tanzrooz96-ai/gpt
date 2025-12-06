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
    
    if ($action === 'record') {
        $customer_id = (int)($input['customer_id'] ?? $_POST['customer_id'] ?? 0);
        $visit_type = $input['visit_type'] ?? $_POST['visit_type'] ?? 'in_person';
        $result = $input['result'] ?? $_POST['result'] ?? 'no_order';
        $no_order_reason = $input['no_order_reason'] ?? $_POST['no_order_reason'] ?? null;
        $notes = trim($input['notes'] ?? $_POST['notes'] ?? '');
        $latitude = $input['latitude'] ?? $_POST['latitude'] ?? null;
        $longitude = $input['longitude'] ?? $_POST['longitude'] ?? null;
        
        if (!$customer_id) {
            echo json_encode(['success' => false, 'error' => 'مشتری انتخاب نشده']);
            exit;
        }
        
        try {
            $pdo->beginTransaction();
            
            // Insert visit
            $stmt = $pdo->prepare("INSERT INTO visits 
                (user_id, customer_id, visit_type, result, no_order_reason, notes, latitude, longitude, visit_date) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
            $stmt->execute([
                $user['id'], 
                $customer_id, 
                $visit_type, 
                $result, 
                $result === 'no_order' ? $no_order_reason : null,
                $notes,
                $latitude,
                $longitude
            ]);
            $visit_id = $pdo->lastInsertId();
            
            // Update customer
            $newColor = $result === 'ordered' ? 'green' : 'white';
            $stmt = $pdo->prepare("UPDATE customers SET last_visit = NOW(), color_status = ? WHERE id = ?");
            $stmt->execute([$newColor, $customer_id]);
            
            // Update user stats
            $stmt = $pdo->prepare("UPDATE users SET visit_count = visit_count + 1 WHERE id = ?");
            $stmt->execute([$user['id']]);
            
            $pdo->commit();
            
            echo json_encode([
                'success' => true, 
                'visit_id' => $visit_id,
                'redirect' => $result === 'ordered' ? "new-invoice.php?customer_id=$customer_id&visit_id=$visit_id" : null
            ]);
            
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'error' => 'خطا در ثبت ویزیت']);
        }
        
    } elseif ($action === 'reset') {
        $visit_id = (int)($input['visit_id'] ?? $_POST['visit_id'] ?? 0);
        
        if ($visit_id) {
            $stmt = $pdo->prepare("DELETE FROM visits WHERE id = ? AND user_id = ? AND DATE(visit_date) = CURDATE()");
            $stmt->execute([$visit_id, $user['id']]);
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'شناسه ویزیت نامعتبر']);
        }
        
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
    
} elseif ($method === 'GET') {
    $customer_id = (int)($_GET['customer_id'] ?? 0);
    $limit = min(20, (int)($_GET['limit'] ?? 5));
    
    if ($customer_id) {
        $stmt = $pdo->prepare("SELECT v.*, u.full_name, u.color_code
            FROM visits v
            JOIN users u ON v.user_id = u.id
            WHERE v.customer_id = ?
            ORDER BY v.visit_date DESC
            LIMIT $limit");
        $stmt->execute([$customer_id]);
        $visits = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'visits' => $visits]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Customer ID required']);
    }
    
} else {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
}
