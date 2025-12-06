<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/jalali.php';

$auth = new Auth($pdo);
$auth->requireAuth();
$auth->requireRole(['admin', 'supervisor']);

$user = $auth->getUser();
$pageTitle = 'گزارشات';
$currentPage = 'reports';

// Date filters
$period = $_GET['period'] ?? 'week';
$startDate = $_GET['start'] ?? date('Y-m-d', strtotime('-7 days'));
$endDate = $_GET['end'] ?? date('Y-m-d');

// Calculate dates based on period
if ($period === 'today') {
    $startDate = $endDate = date('Y-m-d');
} elseif ($period === 'week') {
    $startDate = date('Y-m-d', strtotime('-7 days'));
    $endDate = date('Y-m-d');
} elseif ($period === 'month') {
    $startDate = date('Y-m-01');
    $endDate = date('Y-m-d');
}

// Sales Summary
$stmt = $pdo->prepare("SELECT 
    COUNT(*) as total_invoices,
    SUM(total_amount) as total_sales,
    AVG(total_amount) as avg_sale,
    SUM(total_points) as total_points
    FROM invoices 
    WHERE DATE(created_at) BETWEEN ? AND ?");
$stmt->execute([$startDate, $endDate]);
$salesSummary = $stmt->fetch();

// Visits Summary
$stmt = $pdo->prepare("SELECT 
    COUNT(*) as total_visits,
    SUM(CASE WHEN result = 'ordered' THEN 1 ELSE 0 END) as orders,
    SUM(CASE WHEN result = 'no_order' THEN 1 ELSE 0 END) as no_orders
    FROM visits 
    WHERE visit_date_only BETWEEN ? AND ?");
$stmt->execute([$startDate, $endDate]);
$visitsSummary = $stmt->fetch();

// Daily Sales Chart Data
$stmt = $pdo->prepare("SELECT DATE(created_at) as date, COUNT(*) as count, SUM(total_amount) as amount
    FROM invoices 
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY DATE(created_at)
    ORDER BY date");
$stmt->execute([$startDate, $endDate]);
$dailySales = $stmt->fetchAll();

// Top Visitors
$stmt = $pdo->prepare("SELECT u.id, u.full_name, u.color_code,
    COUNT(i.id) as invoice_count,
    SUM(i.total_amount) as total_sales,
    SUM(i.total_points) as total_points
    FROM users u
    LEFT JOIN invoices i ON u.id = i.user_id AND DATE(i.created_at) BETWEEN ? AND ?
    WHERE u.role = 'visitor'
    GROUP BY u.id
    ORDER BY total_sales DESC
    LIMIT 10");
$stmt->execute([$startDate, $endDate]);
$topVisitors = $stmt->fetchAll();

// Top Products
$stmt = $pdo->prepare("SELECT p.name, p.code,
    SUM(ii.quantity) as total_qty,
    SUM(ii.quantity * ii.unit_price) as total_sales
    FROM invoice_items ii
    JOIN products p ON ii.product_id = p.id
    JOIN invoices i ON ii.invoice_id = i.id
    WHERE DATE(i.created_at) BETWEEN ? AND ?
    GROUP BY ii.product_id
    ORDER BY total_sales DESC
    LIMIT 10");
$stmt->execute([$startDate, $endDate]);
$topProducts = $stmt->fetchAll();

// Customer Colors Distribution
$colorStats = $pdo->query("SELECT color_status, COUNT(*) as count FROM customers GROUP BY color_status")->fetchAll(PDO::FETCH_KEY_PAIR);

// No Order Reasons
$stmt = $pdo->prepare("SELECT no_order_reason, COUNT(*) as count 
    FROM visits 
    WHERE result = 'no_order' AND visit_date_only BETWEEN ? AND ?
    GROUP BY no_order_reason
    ORDER BY count DESC");
$stmt->execute([$startDate, $endDate]);
$noOrderReasons = $stmt->fetchAll();

$reasonLabels = [
    'closed' => 'بسته بود',
    'no_answer' => 'جواب نداد',
    'has_stock' => 'موجود داشت',
    'later' => 'بعداً',
    'not_now' => 'فعلاً نمیخواد',
    'other' => 'سایر'
];

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>گزارشات</h1>
</div>

<!-- Period Filter -->
<div class="card filter-card">
    <form method="GET" class="filter-form">
        <div class="period-buttons">
            <button type="submit" name="period" value="today" class="btn <?= $period === 'today' ? 'btn-primary' : 'btn-secondary' ?>">امروز</button>
            <button type="submit" name="period" value="week" class="btn <?= $period === 'week' ? 'btn-primary' : 'btn-secondary' ?>">هفته</button>
            <button type="submit" name="period" value="month" class="btn <?= $period === 'month' ? 'btn-primary' : 'btn-secondary' ?>">ماه</button>
        </div>
        <div class="date-inputs">
            <input type="date" name="start" class="form-control" value="<?= $startDate ?>">
            <span>تا</span>
            <input type="date" name="end" class="form-control" value="<?= $endDate ?>">
            <button type="submit" name="period" value="custom" class="btn btn-primary">اعمال</button>
        </div>
    </form>
</div>

<!-- Summary Stats -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon" style="background: #dcfce7; color: #16a34a;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="12" y1="1" x2="12" y2="23"/>
                <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
            </svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= toPersianNum(formatNumber($salesSummary['total_sales'] ?? 0)) ?></div>
            <div class="stat-label">فروش کل (تومان)</div>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon" style="background: var(--primary-light); color: var(--primary);">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                <polyline points="14 2 14 8 20 8"/>
            </svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= toPersianNum($salesSummary['total_invoices'] ?? 0) ?></div>
            <div class="stat-label">تعداد فاکتور</div>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon" style="background: #dbeafe; color: #2563eb;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                <circle cx="9" cy="7" r="4"/>
            </svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= toPersianNum($visitsSummary['total_visits'] ?? 0) ?></div>
            <div class="stat-label">ویزیت‌ها</div>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon" style="background: #fef3c7; color: #d97706;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                <polyline points="22 4 12 14.01 9 11.01"/>
            </svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= $visitsSummary['total_visits'] > 0 ? toPersianNum(round(($visitsSummary['orders'] / $visitsSummary['total_visits']) * 100)) . '%' : '۰%' ?></div>
            <div class="stat-label">نرخ تبدیل</div>
        </div>
    </div>
</div>

<div class="reports-grid">
    <!-- Daily Sales Chart -->
    <div class="card chart-card">
        <h3>روند فروش روزانه</h3>
        <canvas id="salesChart"></canvas>
    </div>
    
    <!-- Customer Status -->
    <div class="card chart-card">
        <h3>وضعیت مشتریان</h3>
        <canvas id="customerChart"></canvas>
    </div>
</div>

<div class="reports-grid">
    <!-- Top Visitors -->
    <div class="card">
        <h3>برترین ویزیتورها</h3>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>ویزیتور</th>
                        <th>فاکتور</th>
                        <th>فروش</th>
                        <th>امتیاز</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($topVisitors as $v): ?>
                    <tr>
                        <td>
                            <div class="user-cell">
                                <div class="user-dot" style="background-color: <?= htmlspecialchars($v['color_code'] ?? '#3b82f6') ?>;"></div>
                                <?= htmlspecialchars($v['full_name']) ?>
                            </div>
                        </td>
                        <td><?= toPersianNum($v['invoice_count'] ?? 0) ?></td>
                        <td><?= toPersianNum(formatNumber($v['total_sales'] ?? 0)) ?></td>
                        <td><?= toPersianNum($v['total_points'] ?? 0) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Top Products -->
    <div class="card">
        <h3>پرفروش‌ترین کالاها</h3>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>کالا</th>
                        <th>تعداد</th>
                        <th>فروش</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($topProducts as $p): ?>
                    <tr>
                        <td><?= htmlspecialchars($p['name']) ?></td>
                        <td><?= toPersianNum($p['total_qty']) ?></td>
                        <td><?= toPersianNum(formatNumber($p['total_sales'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- No Order Reasons -->
<div class="card">
    <h3>دلایل عدم سفارش</h3>
    <div class="reasons-grid">
        <?php foreach ($noOrderReasons as $r): ?>
        <div class="reason-card">
            <div class="reason-count"><?= toPersianNum($r['count']) ?></div>
            <div class="reason-label"><?= $reasonLabels[$r['no_order_reason']] ?? $r['no_order_reason'] ?></div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Sales Chart
const salesCtx = document.getElementById('salesChart').getContext('2d');
new Chart(salesCtx, {
    type: 'line',
    data: {
        labels: <?= json_encode(array_map(fn($d) => jdate('m/d', strtotime($d['date'])), $dailySales)) ?>,
        datasets: [{
            label: 'فروش',
            data: <?= json_encode(array_column($dailySales, 'amount')) ?>,
            borderColor: '#3b82f6',
            backgroundColor: 'rgba(59, 130, 246, 0.1)',
            fill: true,
            tension: 0.4
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: { display: false }
        },
        scales: {
            y: { beginAtZero: true }
        }
    }
});

// Customer Status Chart
const customerCtx = document.getElementById('customerChart').getContext('2d');
new Chart(customerCtx, {
    type: 'doughnut',
    data: {
        labels: ['سفید', 'سبز', 'زرد', 'نارنجی', 'قرمز', 'بنفش'],
        datasets: [{
            data: [
                <?= $colorStats['white'] ?? 0 ?>,
                <?= $colorStats['green'] ?? 0 ?>,
                <?= $colorStats['yellow'] ?? 0 ?>,
                <?= $colorStats['orange'] ?? 0 ?>,
                <?= $colorStats['red'] ?? 0 ?>,
                <?= $colorStats['purple'] ?? 0 ?>
            ],
            backgroundColor: ['#f3f4f6', '#22c55e', '#eab308', '#f97316', '#ef4444', '#a855f7']
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: { position: 'bottom' }
        }
    }
});
</script>

<style>
.filter-card {
    margin-bottom: 1.5rem;
    padding: 1rem;
}

.filter-form {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 1rem;
}

.period-buttons {
    display: flex;
    gap: 0.5rem;
}

.date-inputs {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.date-inputs .form-control {
    width: auto;
}

.reports-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 1.5rem;
    margin-bottom: 1.5rem;
}

.chart-card {
    min-height: 300px;
}

.chart-card h3 {
    margin-bottom: 1rem;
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

.reasons-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 1rem;
}

.reason-card {
    text-align: center;
    padding: 1rem;
    background: var(--bg-secondary);
    border-radius: 8px;
}

.reason-count {
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--primary);
}

.reason-label {
    font-size: 0.875rem;
    color: var(--text-secondary);
}

@media (max-width: 1024px) {
    .reports-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 768px) {
    .filter-form {
        flex-direction: column;
        align-items: stretch;
    }
    
    .date-inputs {
        flex-wrap: wrap;
    }
}
</style>

<?php require_once 'includes/footer.php'; ?>
