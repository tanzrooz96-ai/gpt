<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/jalali.php';

$auth = new Auth($pdo);
$auth->requireAuth();
$auth->requireRole(['admin', 'supervisor']);

$user = $auth->getUser();
$pageTitle = 'لاگ فعالیت‌ها';
$currentPage = 'activity';

// Filters
$filterUser = (int)($_GET['user_id'] ?? 0);
$filterAction = $_GET['action'] ?? '';
$filterDate = $_GET['date'] ?? '';

// Build query
$where = "1=1";
$params = [];

if ($filterUser) {
    $where .= " AND al.user_id = ?";
    $params[] = $filterUser;
}

if ($filterAction) {
    $where .= " AND al.action = ?";
    $params[] = $filterAction;
}

if ($filterDate) {
    $where .= " AND DATE(al.created_at) = ?";
    $params[] = $filterDate;
}

// Pagination
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;

// Get total count
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM activity_logs al WHERE $where");
$countStmt->execute($params);
$totalCount = $countStmt->fetchColumn();
$totalPages = ceil($totalCount / $perPage);

// Get logs
$sql = "SELECT al.*, u.full_name, u.color_code, u.profile_image 
        FROM activity_logs al 
        JOIN users u ON al.user_id = u.id 
        WHERE $where 
        ORDER BY al.created_at DESC 
        LIMIT $perPage OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

// Get users for filter
$users = $pdo->query("SELECT id, full_name FROM users ORDER BY full_name")->fetchAll();

// Get unique actions
$actions = $pdo->query("SELECT DISTINCT action FROM activity_logs ORDER BY action")->fetchAll(PDO::FETCH_COLUMN);

// Action labels
$actionLabels = [
    'login' => 'ورود',
    'logout' => 'خروج',
    'user_created' => 'ایجاد کاربر',
    'user_updated' => 'ویرایش کاربر',
    'user_deleted' => 'حذف کاربر',
    'customer_created' => 'ایجاد مشتری',
    'customers_imported' => 'ورود دسته‌ای مشتری',
    'product_created' => 'ایجاد کالا',
    'product_updated' => 'ویرایش کالا',
    'product_deleted' => 'حذف کالا',
    'invoice_created' => 'ثبت فاکتور',
    'visit_recorded' => 'ثبت ویزیت',
    'route_created' => 'ایجاد مسیر',
    'route_updated' => 'ویرایش مسیر',
    'route_deleted' => 'حذف مسیر',
    'schedule_updated' => 'بروزرسانی برنامه',
    'reward_purchased' => 'خرید جایزه',
];

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>لاگ فعالیت‌ها</h1>
    <div class="header-stats">
        <span class="badge badge-primary"><?= toPersianNum(number_format($totalCount)) ?> رکورد</span>
    </div>
</div>

<!-- Filters -->
<div class="card mb-4">
    <form method="GET" class="filter-form">
        <div class="filter-group">
            <label>کاربر</label>
            <select name="user_id" class="form-control">
                <option value="">همه کاربران</option>
                <?php foreach ($users as $u): ?>
                <option value="<?= $u['id'] ?>" <?= $filterUser == $u['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($u['full_name']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-group">
            <label>نوع فعالیت</label>
            <select name="action" class="form-control">
                <option value="">همه</option>
                <?php foreach ($actions as $a): ?>
                <option value="<?= $a ?>" <?= $filterAction === $a ? 'selected' : '' ?>>
                    <?= $actionLabels[$a] ?? $a ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-group">
            <label>تاریخ</label>
            <input type="date" name="date" class="form-control" value="<?= $filterDate ?>">
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">فیلتر</button>
            <a href="activity-log.php" class="btn btn-secondary">پاک کردن</a>
        </div>
    </form>
</div>

<!-- Logs -->
<div class="card">
    <?php if (empty($logs)): ?>
    <div class="empty-state">
        <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1">
            <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
        </svg>
        <p>هیچ فعالیتی یافت نشد</p>
    </div>
    <?php else: ?>
    <div class="activity-list">
        <?php 
        $currentDate = '';
        foreach ($logs as $log): 
            $logDate = jdate('Y/m/d', strtotime($log['created_at']));
            if ($logDate !== $currentDate):
                $currentDate = $logDate;
        ?>
        <div class="date-divider">
            <span><?= $logDate ?></span>
        </div>
        <?php endif; ?>
        
        <div class="activity-item">
            <div class="activity-avatar" style="background: <?= htmlspecialchars($log['color_code'] ?? '#3b82f6') ?>">
                <?php if ($log['profile_image']): ?>
                <img src="assets/uploads/profiles/<?= htmlspecialchars($log['profile_image']) ?>" alt="">
                <?php else: ?>
                <?= mb_substr($log['full_name'], 0, 1) ?>
                <?php endif; ?>
            </div>
            <div class="activity-content">
                <div class="activity-header">
                    <strong><?= htmlspecialchars($log['full_name']) ?></strong>
                    <span class="activity-action"><?= $actionLabels[$log['action']] ?? $log['action'] ?></span>
                </div>
                <?php if ($log['details']): ?>
                <div class="activity-details"><?= htmlspecialchars($log['details']) ?></div>
                <?php endif; ?>
                <div class="activity-meta">
                    <span class="activity-time"><?= jdate('H:i', strtotime($log['created_at'])) ?></span>
                    <?php if ($log['ip_address']): ?>
                    <span class="activity-ip"><?= $log['ip_address'] ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    
    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
    <div class="pagination">
        <?php if ($page > 1): ?>
        <a href="?page=<?= $page - 1 ?>&user_id=<?= $filterUser ?>&action=<?= urlencode($filterAction) ?>&date=<?= $filterDate ?>" class="btn btn-secondary">قبلی</a>
        <?php endif; ?>
        
        <span class="pagination-info">
            صفحه <?= toPersianNum($page) ?> از <?= toPersianNum($totalPages) ?>
        </span>
        
        <?php if ($page < $totalPages): ?>
        <a href="?page=<?= $page + 1 ?>&user_id=<?= $filterUser ?>&action=<?= urlencode($filterAction) ?>&date=<?= $filterDate ?>" class="btn btn-secondary">بعدی</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>

<style>
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1.5rem;
}

.filter-form {
    display: flex;
    gap: 1rem;
    padding: 1rem;
    flex-wrap: wrap;
    align-items: flex-end;
}

.filter-group {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.filter-group label {
    font-size: 0.875rem;
    color: var(--text-secondary);
}

.filter-actions {
    display: flex;
    gap: 0.5rem;
}

.activity-list {
    padding: 1rem;
}

.date-divider {
    text-align: center;
    margin: 1.5rem 0;
    position: relative;
}

.date-divider span {
    background: var(--bg-secondary);
    padding: 0.5rem 1rem;
    border-radius: var(--radius);
    font-size: 0.875rem;
    color: var(--text-secondary);
    position: relative;
    z-index: 1;
}

.date-divider::before {
    content: '';
    position: absolute;
    left: 0;
    right: 0;
    top: 50%;
    height: 1px;
    background: var(--border-color);
}

.activity-item {
    display: flex;
    gap: 1rem;
    padding: 1rem;
    border-radius: var(--radius);
    transition: var(--transition);
}

.activity-item:hover {
    background: var(--bg-tertiary);
}

.activity-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: 600;
    flex-shrink: 0;
    overflow: hidden;
}

.activity-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.activity-content {
    flex: 1;
    min-width: 0;
}

.activity-header {
    display: flex;
    gap: 0.5rem;
    align-items: baseline;
    flex-wrap: wrap;
}

.activity-action {
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.activity-details {
    margin-top: 0.25rem;
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.activity-meta {
    margin-top: 0.5rem;
    display: flex;
    gap: 1rem;
    font-size: 0.75rem;
    color: var(--text-tertiary);
}

.pagination {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 1rem;
    padding: 1rem;
    border-top: 1px solid var(--border-color);
}

.empty-state {
    text-align: center;
    padding: 4rem 2rem;
    color: var(--text-secondary);
}

.empty-state svg {
    margin-bottom: 1rem;
    opacity: 0.5;
}

.mb-4 {
    margin-bottom: 1.5rem;
}

@media (max-width: 768px) {
    .filter-form {
        flex-direction: column;
    }
    
    .filter-group {
        width: 100%;
    }
}
</style>

<?php require_once 'includes/footer.php'; ?>
