<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/jalali.php';

$auth = new Auth($pdo);
$auth->requireAuth();

$user = $auth->getUser();
$pageTitle = 'ثبت سفارش سریع';
$currentPage = 'my-customers';

// Filters
$search = $_GET['search'] ?? '';
$city = $_GET['city'] ?? '';
$region = $_GET['region'] ?? '';
$color = $_GET['color'] ?? '';

// Get unique cities and regions
$cities = $pdo->query("SELECT DISTINCT city FROM customers WHERE city IS NOT NULL AND city != '' AND is_active = 1 ORDER BY city")->fetchAll(PDO::FETCH_COLUMN);
$regions = $pdo->query("SELECT DISTINCT region FROM customers WHERE region IS NOT NULL AND region != '' AND is_active = 1 ORDER BY region")->fetchAll(PDO::FETCH_COLUMN);

// Build query
$where = "c.is_active = 1";
$params = [];

if ($search) {
    $where .= " AND (c.name LIKE ? OR c.phone LIKE ? OR c.address LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($city) {
    $where .= " AND c.city = ?";
    $params[] = $city;
}

if ($region) {
    $where .= " AND c.region = ?";
    $params[] = $region;
}

if ($color) {
    $where .= " AND c.color_status = ?";
    $params[] = $color;
}

// Get customers with last purchase info
$sql = "SELECT c.*, 
    (SELECT MAX(i.created_at) FROM invoices i WHERE i.customer_id = c.id) as last_purchase,
    (SELECT COUNT(*) FROM invoices i WHERE i.customer_id = c.id) as total_orders,
    (SELECT SUM(ii.quantity) FROM invoice_items ii JOIN invoices i ON ii.invoice_id = i.id WHERE i.customer_id = c.id) as total_packages
    FROM customers c
    WHERE $where
    ORDER BY c.name";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$customers = $stmt->fetchAll();

// Color stats
$colorStats = [
    'green' => 0,
    'yellow' => 0,
    'red' => 0,
    'gray' => 0
];
foreach ($customers as $c) {
    $status = $c['color_status'] ?? 'gray';
    // Map white and other values to gray
    if (!isset($colorStats[$status])) {
        $status = 'gray';
    }
    $colorStats[$status]++;
}

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>ثبت سفارش سریع</h1>
</div>

<!-- Color Stats -->
<div class="color-stats-row">
    <div class="color-stat <?= $color === '' ? 'active' : '' ?>" onclick="filterByColor('')">
        <span class="color-count"><?= toPersianNum(count($customers)) ?></span>
        <span class="color-label">همه</span>
    </div>
    <div class="color-stat green <?= $color === 'green' ? 'active' : '' ?>" onclick="filterByColor('green')">
        <span class="color-dot" style="background: #22c55e;"></span>
        <span class="color-count"><?= toPersianNum($colorStats['green']) ?></span>
        <span class="color-label">فعال</span>
    </div>
    <div class="color-stat yellow <?= $color === 'yellow' ? 'active' : '' ?>" onclick="filterByColor('yellow')">
        <span class="color-dot" style="background: #eab308;"></span>
        <span class="color-count"><?= toPersianNum($colorStats['yellow']) ?></span>
        <span class="color-label">متوسط</span>
    </div>
    <div class="color-stat red <?= $color === 'red' ? 'active' : '' ?>" onclick="filterByColor('red')">
        <span class="color-dot" style="background: #ef4444;"></span>
        <span class="color-count"><?= toPersianNum($colorStats['red']) ?></span>
        <span class="color-label">غیرفعال</span>
    </div>
    <div class="color-stat gray <?= $color === 'gray' ? 'active' : '' ?>" onclick="filterByColor('gray')">
        <span class="color-dot" style="background: #9ca3af;"></span>
        <span class="color-count"><?= toPersianNum($colorStats['gray']) ?></span>
        <span class="color-label">جدید</span>
    </div>
</div>

<!-- Filters -->
<div class="filters-card">
    <form method="GET" class="filters-form">
        <div class="filter-group">
            <input type="text" name="search" class="form-control" placeholder="جستجوی نام، تلفن، آدرس..." value="<?= htmlspecialchars($search) ?>">
        </div>
        <div class="filter-group">
            <select name="city" class="form-control">
                <option value="">همه شهرها</option>
                <?php foreach ($cities as $c): ?>
                <option value="<?= htmlspecialchars($c) ?>" <?= $city === $c ? 'selected' : '' ?>><?= htmlspecialchars($c) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-group">
            <select name="region" class="form-control">
                <option value="">همه مناطق</option>
                <?php foreach ($regions as $r): ?>
                <option value="<?= htmlspecialchars($r) ?>" <?= $region === $r ? 'selected' : '' ?>><?= htmlspecialchars($r) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <input type="hidden" name="color" value="<?= htmlspecialchars($color) ?>" id="colorFilter">
        <button type="submit" class="btn btn-primary">فیلتر</button>
        <a href="my-customers.php" class="btn btn-secondary">پاک کردن</a>
    </form>
</div>

<!-- Customers List -->
<div class="customers-list">
    <?php if (empty($customers)): ?>
    <div class="empty-state">
        <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
            <circle cx="9" cy="7" r="4"/>
            <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
            <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
        </svg>
        <p>مشتری‌ای یافت نشد</p>
    </div>
    <?php else: ?>
    <?php foreach ($customers as $c): ?>
    <div class="customer-card" data-id="<?= $c['id'] ?>">
        <div class="customer-color-bar" style="background: <?= $c['color_status'] === 'green' ? '#22c55e' : ($c['color_status'] === 'yellow' ? '#eab308' : ($c['color_status'] === 'red' ? '#ef4444' : '#9ca3af')) ?>;"></div>
        <div class="customer-content">
            <div class="customer-main" onclick="toggleCustomerDetails(<?= $c['id'] ?>)">
                <div class="customer-info">
                    <h4><?= htmlspecialchars($c['name']) ?></h4>
                    <div class="customer-meta">
                        <?php if ($c['phone']): ?>
                        <span class="meta-item">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                            <?= htmlspecialchars($c['phone']) ?>
                        </span>
                        <?php endif; ?>
                        <?php if ($c['city'] || $c['region']): ?>
                        <span class="meta-item">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                            <?= htmlspecialchars(($c['city'] ? $c['city'] : '') . ($c['region'] ? ' - ' . $c['region'] : '')) ?>
                        </span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="customer-stats">
                    <div class="stat-item">
                        <span class="stat-value"><?= toPersianNum($c['total_orders'] ?? 0) ?></span>
                        <span class="stat-label">سفارش</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-value"><?= toPersianNum($c['total_packages'] ?? 0) ?></span>
                        <span class="stat-label">بسته</span>
                    </div>
                </div>
            </div>
            
            <div class="customer-details" id="details-<?= $c['id'] ?>">
                <?php if ($c['address']): ?>
                <div class="detail-row">
                    <span class="detail-label">آدرس:</span>
                    <span class="detail-value"><?= htmlspecialchars($c['address']) ?></span>
                </div>
                <?php endif; ?>
                <?php if ($c['last_purchase']): ?>
                <div class="detail-row">
                    <span class="detail-label">آخرین خرید:</span>
                    <span class="detail-value"><?= toPersianNum(jdate('Y/m/d', strtotime($c['last_purchase']))) ?></span>
                </div>
                <?php endif; ?>
                <?php if ($c['description']): ?>
                <div class="detail-row">
                    <span class="detail-label">توضیحات:</span>
                    <span class="detail-value"><?= htmlspecialchars($c['description']) ?></span>
                </div>
                <?php endif; ?>
                
                <div class="customer-actions">
                    <a href="new-invoice.php?customer_id=<?= $c['id'] ?>" class="btn btn-primary">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
                        ثبت سفارش
                    </a>
                    <button onclick="showHistory(<?= $c['id'] ?>)" class="btn btn-secondary">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        تاریخچه
                    </button>
                    <?php if ($c['phone']): ?>
                    <a href="tel:<?= $c['phone'] ?>" class="btn btn-ghost">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                        تماس
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</div>

<style>
.color-stats-row {
    display: flex;
    gap: var(--sp-3);
    margin-bottom: var(--sp-4);
    overflow-x: auto;
    padding-bottom: var(--sp-2);
}

.color-stat {
    display: flex;
    align-items: center;
    gap: var(--sp-2);
    padding: var(--sp-3) var(--sp-4);
    background: var(--bg-card);
    border: 2px solid var(--border-color);
    border-radius: var(--radius-lg);
    cursor: pointer;
    transition: var(--transition);
    white-space: nowrap;
}

.color-stat:hover {
    border-color: var(--primary);
}

.color-stat.active {
    border-color: var(--primary);
    background: var(--primary-light);
}

.color-dot {
    width: 12px;
    height: 12px;
    border-radius: 50%;
}

.color-count {
    font-weight: 700;
    font-size: 1.1rem;
}

.color-label {
    color: var(--text-muted);
    font-size: 0.85rem;
}

.filters-card {
    background: var(--bg-card);
    padding: var(--sp-4);
    border-radius: var(--radius-lg);
    border: 1px solid var(--border-color);
    margin-bottom: var(--sp-4);
}

.filters-form {
    display: flex;
    gap: var(--sp-3);
    flex-wrap: wrap;
    align-items: center;
}

.filter-group {
    flex: 1;
    min-width: 150px;
}

.filter-group .form-control {
    margin: 0;
}

.customers-list {
    display: flex;
    flex-direction: column;
    gap: var(--sp-3);
}

.customer-card {
    display: flex;
    background: var(--bg-card);
    border-radius: var(--radius-lg);
    border: 1px solid var(--border-color);
    overflow: hidden;
    transition: var(--transition);
}

.customer-card:hover {
    box-shadow: var(--shadow-md);
}

.customer-color-bar {
    width: 6px;
    flex-shrink: 0;
}

.customer-content {
    flex: 1;
    min-width: 0;
}

.customer-main {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: var(--sp-4);
    cursor: pointer;
    gap: var(--sp-4);
}

.customer-info {
    flex: 1;
    min-width: 0;
}

.customer-info h4 {
    margin: 0 0 var(--sp-2);
    font-size: 1rem;
}

.customer-meta {
    display: flex;
    flex-wrap: wrap;
    gap: var(--sp-3);
}

.meta-item {
    display: flex;
    align-items: center;
    gap: var(--sp-1);
    color: var(--text-muted);
    font-size: 0.85rem;
}

.customer-stats {
    display: flex;
    gap: var(--sp-4);
}

.stat-item {
    text-align: center;
}

.stat-value {
    display: block;
    font-weight: 700;
    font-size: 1.1rem;
    color: var(--primary);
}

.stat-label {
    font-size: 0.75rem;
    color: var(--text-muted);
}

.customer-details {
    display: none;
    padding: 0 var(--sp-4) var(--sp-4);
    border-top: 1px solid var(--border-color);
    margin-top: -1px;
    background: var(--bg-tertiary);
}

.customer-details.show {
    display: block;
}

.detail-row {
    display: flex;
    gap: var(--sp-2);
    padding: var(--sp-2) 0;
    font-size: 0.9rem;
}

.detail-label {
    color: var(--text-muted);
    flex-shrink: 0;
}

.customer-actions {
    display: flex;
    gap: var(--sp-2);
    margin-top: var(--sp-3);
    padding-top: var(--sp-3);
    border-top: 1px solid var(--border-color);
}

.empty-state {
    text-align: center;
    padding: var(--sp-7);
    color: var(--text-muted);
}

.empty-state svg {
    margin-bottom: var(--sp-4);
    opacity: 0.5;
}

@media (max-width: 640px) {
    .filters-form {
        flex-direction: column;
    }
    
    .filter-group {
        width: 100%;
    }
    
    .customer-main {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .customer-stats {
        width: 100%;
        justify-content: flex-start;
        margin-top: var(--sp-3);
        padding-top: var(--sp-3);
        border-top: 1px solid var(--border-color);
    }
    
    .customer-actions {
        flex-direction: column;
    }
    
    .customer-actions .btn {
        width: 100%;
        justify-content: center;
    }
}
</style>

<script>
function filterByColor(color) {
    document.getElementById('colorFilter').value = color;
    document.querySelector('.filters-form').submit();
}

function toggleCustomerDetails(id) {
    const details = document.getElementById('details-' + id);
    details.classList.toggle('show');
}

// نمایش تاریخچه خرید مشتری
async function showHistory(customerId) {
    const modal = document.getElementById('historyModal');
    const statsDiv = document.getElementById('historyStats');
    const listDiv = document.getElementById('historyList');
    
    modal.classList.add('active');
    listDiv.innerHTML = '<div class="loading-spinner">در حال بارگذاری...</div>';
    statsDiv.innerHTML = '';
    
    try {
        const resp = await fetch('api/customer-history.php?customer_id=' + customerId + '&limit=5');
        const data = await resp.json();
        
        if (!data.success) {
            listDiv.innerHTML = '<div class="empty-state">خطا در دریافت اطلاعات</div>';
            return;
        }
        
        document.getElementById('historyModalTitle').textContent = 'تاریخچه خرید: ' + data.customer.name;
        
        // آمار
        statsDiv.innerHTML = `
            <div class="stat-item">
                <span class="stat-value">${toPersian(data.stats.total_orders)}</span>
                <span class="stat-label">کل سفارش‌ها</span>
            </div>
            <div class="stat-item success">
                <span class="stat-value">${toPersian(data.stats.total_qty)}</span>
                <span class="stat-label">کل بسته‌ها</span>
            </div>
            <div class="stat-item">
                <span class="stat-value">${data.stats.last_order || '-'}</span>
                <span class="stat-label">آخرین خرید</span>
            </div>
        `;
        
        // لیست خریدها
        if (data.history.length === 0) {
            listDiv.innerHTML = '<div class="empty-state">هنوز خریدی ثبت نشده</div>';
            return;
        }
        
        let html = '';
        data.history.forEach(inv => {
            const itemsHtml = inv.items.map(item => 
                `<span class="item-tag">${item.name} × ${toPersian(item.qty)}</span>`
            ).join('');
            
            html += `
                <div class="history-item">
                    <div class="history-header">
                        <div class="history-date">
                            <span class="date">${inv.date}</span>
                            <span class="time">${inv.time}</span>
                        </div>
                        <div class="history-invoice-num">${inv.invoice_number}</div>
                    </div>
                    <div class="history-visitor">
                        <span class="visitor-badge" style="background: ${inv.visitor.color}20; color: ${inv.visitor.color}; border: 1px solid ${inv.visitor.color}">
                            ${inv.visitor.code || ''} ${inv.visitor.name}
                        </span>
                    </div>
                    <div class="history-items">${itemsHtml}</div>
                    <div class="history-total">
                        <span>${toPersian(inv.total_qty)} بسته</span>
                        <span class="amount">${formatPrice(inv.total_amount)}</span>
                    </div>
                </div>
            `;
        });
        
        listDiv.innerHTML = html;
        
    } catch (e) {
        listDiv.innerHTML = '<div class="empty-state">خطا در اتصال</div>';
        console.error(e);
    }
}

function toPersian(num) {
    if (!num && num !== 0) return '-';
    return num.toString().replace(/\d/g, d => '۰۱۲۳۴۵۶۷۸۹'[d]);
}

function formatPrice(num) {
    if (!num) return '-';
    return toPersian(parseInt(num).toLocaleString('en-US')) + ' ریال';
}

function closeModal(id) {
    document.getElementById(id).classList.remove('active');
}

// Close modal on backdrop click
document.querySelectorAll('.modal').forEach(modal => {
    modal.addEventListener('click', e => {
        if (e.target === modal) closeModal(modal.id);
    });
});
</script>

<!-- History Modal -->
<div class="modal" id="historyModal">
    <div class="modal-content modal-lg">
        <div class="modal-header">
            <h3 id="historyModalTitle">تاریخچه خرید</h3>
            <button class="modal-close" onclick="closeModal('historyModal')">&times;</button>
        </div>
        <div class="modal-body">
            <div class="history-stats" id="historyStats"></div>
            <div class="history-list" id="historyList"></div>
        </div>
    </div>
</div>

<style>
/* History Modal Styles */
.history-stats {
    display: flex;
    gap: var(--sp-4);
    margin-bottom: var(--sp-4);
    padding: var(--sp-4);
    background: var(--bg-tertiary);
    border-radius: var(--radius);
}

.history-stats .stat-item {
    text-align: center;
    flex: 1;
}

.history-stats .stat-value {
    display: block;
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--primary);
}

.history-stats .stat-item.success .stat-value {
    color: var(--success);
}

.history-stats .stat-label {
    font-size: 0.85rem;
    color: var(--text-muted);
}

.history-list {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.history-item {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    padding: 1rem;
    background: var(--bg-tertiary);
    border-radius: var(--radius);
}

.history-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.history-date {
    display: flex;
    gap: 0.5rem;
    align-items: center;
}

.history-date .date {
    font-weight: 600;
}

.history-date .time {
    font-size: 0.8rem;
    color: var(--text-muted);
}

.history-invoice-num {
    font-size: 0.8rem;
    color: var(--primary);
    font-weight: 600;
}

.visitor-badge {
    display: inline-block;
    padding: 0.25rem 0.75rem;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 600;
}

.history-items {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.item-tag {
    display: inline-block;
    padding: 0.2rem 0.5rem;
    background: var(--bg-secondary);
    border-radius: var(--radius-sm);
    font-size: 0.75rem;
    color: var(--text-secondary);
}

.history-total {
    display: flex;
    justify-content: space-between;
    padding-top: 0.5rem;
    border-top: 1px dashed var(--border-color);
    font-size: 0.9rem;
}

.history-total .amount {
    font-weight: 600;
    color: var(--success);
}

.loading-spinner {
    text-align: center;
    padding: 2rem;
    color: var(--text-muted);
}

.empty-state {
    padding: 2rem;
    text-align: center;
    color: var(--text-muted);
}
</style>

<?php require_once 'includes/footer.php'; ?>
