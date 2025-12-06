<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/jalali.php';

$auth = new Auth($pdo);
$auth->requireAuth();

$user = $auth->getUser();
$pageTitle = 'فاکتورها';
$currentPage = 'invoices';

// Filters
$search = $_GET['search'] ?? '';
$user_filter = (int)($_GET['user_id'] ?? 0);
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

// Build query
$where = "1=1";
$params = [];

// Visitors can only see their own invoices
if ($user['role'] === 'visitor') {
    $where .= " AND i.user_id = ?";
    $params[] = $user['id'];
} elseif ($user_filter) {
    $where .= " AND i.user_id = ?";
    $params[] = $user_filter;
}

if ($search) {
    $where .= " AND (i.invoice_number LIKE ? OR c.name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($date_from) {
    $where .= " AND DATE(i.created_at) >= ?";
    $params[] = $date_from;
}

if ($date_to) {
    $where .= " AND DATE(i.created_at) <= ?";
    $params[] = $date_to;
}

// Count
$stmt = $pdo->prepare("SELECT COUNT(*) FROM invoices i JOIN customers c ON i.customer_id = c.id WHERE $where");
$stmt->execute($params);
$totalCount = $stmt->fetchColumn();
$totalPages = ceil($totalCount / $perPage);

// Get invoices
$sql = "SELECT i.*, u.full_name as user_name, u.color_code, c.name as customer_name
    FROM invoices i
    JOIN users u ON i.user_id = u.id
    JOIN customers c ON i.customer_id = c.id
    WHERE $where
    ORDER BY i.created_at DESC
    LIMIT $perPage OFFSET $offset";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$invoices = $stmt->fetchAll();

// Get users for filter
$users = [];
if ($user['role'] !== 'visitor') {
    $users = $pdo->query("SELECT id, full_name FROM users WHERE role = 'visitor' ORDER BY full_name")->fetchAll();
}

// Stats - get package counts
$statsWhere = $user['role'] === 'visitor' ? "WHERE i.user_id = {$user['id']}" : "";
$stats = $pdo->query("SELECT 
    COUNT(DISTINCT i.id) as total,
    SUM(i.total_amount) as total_amount,
    SUM(i.total_points) as total_points,
    (SELECT COALESCE(SUM(ii.quantity), 0) FROM invoice_items ii JOIN invoices inv ON ii.invoice_id = inv.id " . ($user['role'] === 'visitor' ? "WHERE inv.user_id = {$user['id']}" : "") . ") as total_packages
    FROM invoices i $statsWhere")->fetch();

$todayWhere = "WHERE DATE(i.created_at) = CURDATE()";
if ($user['role'] === 'visitor') {
    $todayWhere .= " AND i.user_id = {$user['id']}";
}
$todayStats = $pdo->query("SELECT 
    COUNT(DISTINCT i.id) as total,
    SUM(i.total_amount) as total_amount,
    (SELECT COALESCE(SUM(ii.quantity), 0) FROM invoice_items ii JOIN invoices inv ON ii.invoice_id = inv.id WHERE DATE(inv.created_at) = CURDATE() " . ($user['role'] === 'visitor' ? "AND inv.user_id = {$user['id']}" : "") . ") as today_packages
    FROM invoices i $todayWhere")->fetch();

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>فاکتورها</h1>
    <?php if ($user['role'] === 'visitor'): ?>
    <a href="new-invoice.php" class="btn btn-primary">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M12 5v14M5 12h14"/>
        </svg>
        فاکتور جدید
    </a>
    <?php endif; ?>
</div>

<!-- Stats -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon" style="background: var(--primary-light); color: var(--primary);">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                <polyline points="14 2 14 8 20 8"/>
                <line x1="16" y1="13" x2="8" y2="13"/>
                <line x1="16" y1="17" x2="8" y2="17"/>
            </svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= toPersianNum($stats['total'] ?? 0) ?></div>
            <div class="stat-label">کل فاکتورها</div>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon" style="background: #dcfce7; color: #16a34a;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                <polyline points="3.27 6.96 12 12.01 20.73 6.96"/>
                <line x1="12" y1="22.08" x2="12" y2="12"/>
            </svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= toPersianNum(formatNumber($stats['total_packages'] ?? 0)) ?></div>
            <div class="stat-label">کل بسته‌ها</div>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon" style="background: #fef3c7; color: #d97706;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                <line x1="16" y1="2" x2="16" y2="6"/>
                <line x1="8" y1="2" x2="8" y2="6"/>
                <line x1="3" y1="10" x2="21" y2="10"/>
            </svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= toPersianNum($todayStats['total'] ?? 0) ?> / <?= toPersianNum($todayStats['today_packages'] ?? 0) ?></div>
            <div class="stat-label">فاکتور/بسته امروز</div>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon" style="background: #dbeafe; color: #2563eb;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
            </svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= toPersianNum(formatNumber($stats['total_points'] ?? 0)) ?></div>
            <div class="stat-label">کل امتیازات</div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card filter-card">
    <form method="GET" class="filter-form">
        <div class="form-group">
            <input type="text" name="search" class="form-control" placeholder="جستجو شماره فاکتور یا مشتری..." value="<?= htmlspecialchars($search) ?>">
        </div>
        <?php if (!empty($users)): ?>
        <div class="form-group">
            <select name="user_id" class="form-control">
                <option value="">همه ویزیتورها</option>
                <?php foreach ($users as $u): ?>
                <option value="<?= $u['id'] ?>" <?= $user_filter == $u['id'] ? 'selected' : '' ?>><?= $u['full_name'] ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <div class="form-group">
            <input type="date" name="date_from" class="form-control" value="<?= $date_from ?>" placeholder="از تاریخ">
        </div>
        <div class="form-group">
            <input type="date" name="date_to" class="form-control" value="<?= $date_to ?>" placeholder="تا تاریخ">
        </div>
        <button type="submit" class="btn btn-primary">فیلتر</button>
        <a href="invoices.php" class="btn btn-secondary">پاک کردن</a>
    </form>
</div>

<!-- Results -->
<div class="results-info">
    نمایش <?= toPersianNum(count($invoices)) ?> از <?= toPersianNum($totalCount) ?> فاکتور
</div>

<!-- Invoices List -->
<div class="card">
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>شماره فاکتور</th>
                    <th>مشتری</th>
                    <th>ویزیتور</th>
                    <th>مبلغ</th>
                    <th>امتیاز</th>
                    <th>تاریخ</th>
                    <th>عملیات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($invoices as $inv): ?>
                <tr onclick="window.location='invoice-view.php?id=<?= $inv['id'] ?>'" style="cursor: pointer;" class="clickable-row">
                    <td>
                        <code><?= $inv['invoice_number'] ?></code>
                    </td>
                    <td><?= htmlspecialchars($inv['customer_name']) ?></td>
                    <td>
                        <div class="user-cell">
                            <div class="user-dot" style="background-color: <?= htmlspecialchars($inv['color_code'] ?? '#3b82f6') ?>;"></div>
                            <?= htmlspecialchars($inv['user_name']) ?>
                        </div>
                    </td>
                    <td><?= toPersianNum(formatNumber($inv['total_amount'])) ?> تومان</td>
                    <td>
                        <span class="points-badge"><?= toPersianNum($inv['total_points']) ?></span>
                    </td>
                    <td><?= dateToJalali($inv['created_at'], 'Y/m/d H:i') ?></td>
                    <td>
                        <a href="invoice-view.php?id=<?= $inv['id'] ?>" class="btn btn-sm btn-primary" onclick="event.stopPropagation()">مشاهده</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($totalPages > 1): ?>
<div class="pagination">
    <?php if ($page > 1): ?>
    <a href="?page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>&user_id=<?= $user_filter ?>&date_from=<?= $date_from ?>&date_to=<?= $date_to ?>" class="btn btn-secondary">قبلی</a>
    <?php endif; ?>
    
    <span class="page-info">صفحه <?= toPersianNum($page) ?> از <?= toPersianNum($totalPages) ?></span>
    
    <?php if ($page < $totalPages): ?>
    <a href="?page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>&user_id=<?= $user_filter ?>&date_from=<?= $date_from ?>&date_to=<?= $date_to ?>" class="btn btn-secondary">بعدی</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<style>
.filter-card {
    margin-bottom: 1.5rem;
    padding: 1rem;
}

.filter-form {
    display: flex;
    gap: 1rem;
    flex-wrap: wrap;
    align-items: flex-end;
}

.filter-form .form-group {
    flex: 1;
    min-width: 150px;
    margin: 0;
}

.results-info {
    margin-bottom: 1rem;
    color: var(--text-secondary);
}

.user-cell {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.user-dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
}

.points-badge {
    background: var(--primary-light);
    color: var(--primary);
    padding: 0.25rem 0.5rem;
    border-radius: 4px;
    font-size: 0.875rem;
    font-weight: 600;
}

.clickable-row:hover {
    background: var(--bg-tertiary);
}

.clickable-row:active {
    background: var(--primary-light);
}

.pagination {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 1rem;
    margin-top: 1.5rem;
}

.page-info {
    color: var(--text-secondary);
}
</style>

<?php require_once 'includes/footer.php'; ?>
