<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/jalali.php';

$auth = new Auth($pdo);
$auth->requireAuth();

$user = $auth->getUser();
$pageTitle = 'اعلان‌ها';
$currentPage = 'notifications';
$isAdmin = in_array($user['role'], ['admin', 'supervisor']);

$message = '';
$error = '';

// Handle sending notification
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isAdmin) {
    $title = trim($_POST['title'] ?? '');
    $notifMessage = trim($_POST['message'] ?? '');
    $targetUser = $_POST['target_user'] ?? '';
    
    if (empty($title) || empty($notifMessage)) {
        $error = 'عنوان و پیام الزامی است';
    } else {
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, sender_id, title, message, type) VALUES (?, ?, ?, ?, 'message')");
        $stmt->execute([$targetUser ?: null, $user['id'], $title, $notifMessage]);
        $message = 'اعلان ارسال شد';
    }
}

// Mark as read
if (isset($_GET['mark_read'])) {
    $id = (int)$_GET['mark_read'];
    $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ?");
    $stmt->execute([$id]);
    header('Location: notifications.php');
    exit;
}

// Mark all as read
if (isset($_GET['mark_all_read'])) {
    $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? OR user_id IS NULL");
    $stmt->execute([$user['id']]);
    header('Location: notifications.php');
    exit;
}

// Get notifications
$stmt = $pdo->prepare("SELECT n.*, u.full_name as sender_name, u.color_code as sender_color
    FROM notifications n
    LEFT JOIN users u ON n.sender_id = u.id
    WHERE (n.user_id = ? OR n.user_id IS NULL)
    ORDER BY n.created_at DESC");
$stmt->execute([$user['id']]);
$notifications = $stmt->fetchAll();

// Get visitors for targeting
$visitors = [];
if ($isAdmin) {
    $visitors = $pdo->query("SELECT id, full_name FROM users WHERE role = 'visitor' AND is_active = 1 ORDER BY full_name")->fetchAll();
}

// Count unread
$unreadCount = 0;
foreach ($notifications as $n) {
    if (!$n['is_read']) $unreadCount++;
}

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>اعلان‌ها</h1>
    <div class="header-actions">
        <?php if ($unreadCount > 0): ?>
        <a href="?mark_all_read=1" class="btn btn-secondary">علامت‌گذاری همه به عنوان خوانده شده</a>
        <?php endif; ?>
        <?php if ($isAdmin): ?>
        <button class="btn btn-primary" onclick="openModal('sendModal')">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/>
            </svg>
            ارسال اعلان
        </button>
        <?php endif; ?>
    </div>
</div>

<?php if ($message): ?>
<div class="alert alert-success"><?= $message ?></div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert alert-danger"><?= $error ?></div>
<?php endif; ?>

<!-- Notifications List -->
<div class="notifications-list">
    <?php if (empty($notifications)): ?>
    <div class="empty-state card">
        <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
            <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
        </svg>
        <h3>اعلانی وجود ندارد</h3>
    </div>
    <?php else: ?>
    <?php foreach ($notifications as $n): ?>
    <div class="notification-card <?= $n['is_read'] ? 'read' : 'unread' ?>">
        <div class="notification-icon <?= $n['type'] ?>">
            <?php if ($n['type'] === 'system'): ?>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="12" r="10"/>
                <path d="M12 16v-4M12 8h.01"/>
            </svg>
            <?php elseif ($n['type'] === 'achievement'): ?>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
            </svg>
            <?php else: ?>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                <polyline points="22,6 12,13 2,6"/>
            </svg>
            <?php endif; ?>
        </div>
        
        <div class="notification-content">
            <div class="notification-header">
                <h4><?= htmlspecialchars($n['title']) ?></h4>
                <?php if (!$n['is_read']): ?>
                <span class="unread-badge"></span>
                <?php endif; ?>
            </div>
            <p><?= nl2br(htmlspecialchars($n['message'])) ?></p>
            <div class="notification-meta">
                <?php if ($n['sender_name']): ?>
                <span class="sender">
                    <span class="sender-dot" style="background-color: <?= $n['sender_color'] ?>;"></span>
                    <?= htmlspecialchars($n['sender_name']) ?>
                </span>
                <?php endif; ?>
                <span class="date"><?= toPersianNum(jdate('Y/m/d H:i', strtotime($n['created_at']))) ?></span>
            </div>
        </div>
        
        <?php if (!$n['is_read']): ?>
        <a href="?mark_read=<?= $n['id'] ?>" class="mark-read-btn" title="علامت‌گذاری به عنوان خوانده شده">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="20 6 9 17 4 12"/>
            </svg>
        </a>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Send Notification Modal -->
<?php if ($isAdmin): ?>
<div class="modal" id="sendModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>ارسال اعلان</h3>
            <button class="modal-close" onclick="closeModal('sendModal')">&times;</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <div class="form-group">
                    <label>گیرنده</label>
                    <select name="target_user" class="form-control">
                        <option value="">همه ویزیتورها</option>
                        <?php foreach ($visitors as $v): ?>
                        <option value="<?= $v['id'] ?>"><?= htmlspecialchars($v['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>عنوان *</label>
                    <input type="text" name="title" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>پیام *</label>
                    <textarea name="message" class="form-control" rows="4" required></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('sendModal')">انصراف</button>
                <button type="submit" class="btn btn-primary">ارسال</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<style>
.header-actions {
    display: flex;
    gap: 0.5rem;
}

.empty-state {
    text-align: center;
    padding: 3rem;
}

.empty-state svg {
    color: var(--text-secondary);
    margin-bottom: 1rem;
}

.empty-state h3 {
    margin: 0;
    color: var(--text-secondary);
}

.notifications-list {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.notification-card {
    display: flex;
    gap: 1rem;
    padding: 1rem;
    background: var(--card-bg);
    border-radius: 12px;
    position: relative;
}

.notification-card.unread {
    background: linear-gradient(135deg, rgba(59, 130, 246, 0.05), var(--card-bg));
    border-right: 4px solid var(--primary);
}

.notification-icon {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.notification-icon.system {
    background: #dbeafe;
    color: #2563eb;
}

.notification-icon.message {
    background: #dcfce7;
    color: #16a34a;
}

.notification-icon.achievement {
    background: #fef3c7;
    color: #d97706;
}

.notification-content {
    flex: 1;
}

.notification-header {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-bottom: 0.25rem;
}

.notification-header h4 {
    margin: 0;
    font-size: 1rem;
}

.unread-badge {
    width: 8px;
    height: 8px;
    background: var(--primary);
    border-radius: 50%;
}

.notification-content p {
    margin: 0 0 0.5rem;
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.notification-meta {
    display: flex;
    align-items: center;
    gap: 1rem;
    font-size: 0.75rem;
    color: var(--text-secondary);
}

.sender {
    display: flex;
    align-items: center;
    gap: 0.25rem;
}

.sender-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
}

.mark-read-btn {
    color: var(--text-secondary);
    padding: 0.5rem;
    border-radius: 50%;
    transition: all 0.2s;
}

.mark-read-btn:hover {
    background: var(--bg-secondary);
    color: var(--primary);
}
</style>

<?php require_once 'includes/footer.php'; ?>
