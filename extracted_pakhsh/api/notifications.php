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

if ($method === 'GET') {
    // Get notifications for user
    $stmt = $pdo->prepare("SELECT n.*, u.full_name as sender_name
        FROM notifications n
        LEFT JOIN users u ON n.sender_id = u.id
        WHERE (n.user_id = ? OR n.user_id IS NULL)
        ORDER BY n.created_at DESC
        LIMIT 20");
    $stmt->execute([$user['id']]);
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get unread count
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications 
        WHERE (user_id = ? OR user_id IS NULL) AND is_read = 0");
    $stmt->execute([$user['id']]);
    $unreadCount = $stmt->fetchColumn();
    
    echo json_encode([
        'success' => true,
        'notifications' => $notifications,
        'unread_count' => (int)$unreadCount
    ]);
    
} elseif ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $action = $input['action'] ?? $_POST['action'] ?? '';
    
    if ($action === 'mark_read') {
        $id = (int)($input['id'] ?? $_POST['id'] ?? 0);
        if ($id) {
            $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND (user_id = ? OR user_id IS NULL)");
            $stmt->execute([$id, $user['id']]);
        } else {
            // Mark all as read
            $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? OR user_id IS NULL");
            $stmt->execute([$user['id']]);
        }
        echo json_encode(['success' => true]);
        
    } elseif ($action === 'send' && in_array($user['role'], ['admin', 'supervisor'])) {
        $title = trim($input['title'] ?? $_POST['title'] ?? '');
        $message = trim($input['message'] ?? $_POST['message'] ?? '');
        $targetUser = $input['user_id'] ?? $_POST['user_id'] ?? null;
        
        if (empty($title) || empty($message)) {
            echo json_encode(['success' => false, 'error' => 'عنوان و پیام الزامی است']);
            exit;
        }
        
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, sender_id, title, message, type) VALUES (?, ?, ?, ?, 'message')");
        $stmt->execute([$targetUser ?: null, $user['id'], $title, $message]);
        
        echo json_encode(['success' => true]);
        
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
    
} else {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
}
