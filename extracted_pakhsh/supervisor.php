<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/jalali.php';

$auth = new Auth($pdo);
$auth->requireAuth();
$auth->requireRole(['supervisor', 'admin']);

$user = $auth->getUser();
$pageTitle = 'پنل سوپروایزر';
$currentPage = 'supervisor';

// Get all visitors
$visitors = $pdo->query("SELECT * FROM users WHERE role = 'visitor' AND is_active = 1 ORDER BY full_name")->fetchAll();

// Today's stats
$today = date('Y-m-d');
$yesterday = date('Y-m-d', strtotime('-1 day'));

// Get today's visits count per visitor
$todayVisits = $pdo->query("
    SELECT user_id, COUNT(*) as count 
    FROM visits 
    WHERE DATE(created_at) = CURDATE()
    GROUP BY user_id
")->fetchAll(PDO::FETCH_KEY_PAIR);

// Get today's invoices count and amount per visitor
$todayInvoices = $pdo->query("
    SELECT user_id, COUNT(*) as count, SUM(total_amount) as amount,
           (SELECT SUM(ii.quantity) FROM invoice_items ii JOIN invoices i2 ON ii.invoice_id = i2.id WHERE i2.user_id = i.user_id AND DATE(i2.created_at) = CURDATE()) as packages
    FROM invoices i
    WHERE DATE(created_at) = CURDATE()
    GROUP BY user_id
")->fetchAll(PDO::FETCH_UNIQUE);

// Get yesterday's invoices for comparison
$yesterdayInvoices = $pdo->query("
    SELECT user_id, COUNT(*) as count, SUM(total_amount) as amount
    FROM invoices
    WHERE DATE(created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)
    GROUP BY user_id
")->fetchAll(PDO::FETCH_UNIQUE);

// Pending orders count
$pendingCount = $pdo->query("SELECT COUNT(*) FROM invoices WHERE status = 'pending'")->fetchColumn();

// Today's total stats
$todayTotalStats = $pdo->query("
    SELECT 
        (SELECT COUNT(*) FROM visits WHERE DATE(created_at) = CURDATE()) as visits,
        (SELECT COUNT(*) FROM invoices WHERE DATE(created_at) = CURDATE()) as invoices,
        (SELECT COALESCE(SUM(total_amount), 0) FROM invoices WHERE DATE(created_at) = CURDATE()) as amount,
        (SELECT COALESCE(SUM(ii.quantity), 0) FROM invoice_items ii JOIN invoices i ON ii.invoice_id = i.id WHERE DATE(i.created_at) = CURDATE()) as packages
")->fetch();

// Recent activity (last 20 activities)
$recentActivity = $pdo->query("
    SELECT 'invoice' as type, i.id, i.invoice_number as title, u.full_name as user_name, u.color_code, 
           c.name as customer_name, i.total_amount as amount, i.created_at,
           (SELECT SUM(quantity) FROM invoice_items WHERE invoice_id = i.id) as qty
    FROM invoices i 
    JOIN users u ON i.user_id = u.id 
    JOIN customers c ON i.customer_id = c.id
    WHERE DATE(i.created_at) = CURDATE()
    ORDER BY i.created_at DESC
    LIMIT 15
")->fetchAll();

// Customers not visited today (high priority)
$notVisitedCustomers = $pdo->query("
    SELECT c.*, 
           DATEDIFF(CURDATE(), c.last_visit) as days_since_visit,
           DATEDIFF(CURDATE(), c.last_order) as days_since_order
    FROM customers c
    WHERE c.is_active = 1 
    AND (c.last_visit < CURDATE() OR c.last_visit IS NULL)
    AND c.color_status IN ('green', 'yellow')
    ORDER BY c.last_order ASC
    LIMIT 10
")->fetchAll();

// Customer color distribution
$colorStats = $pdo->query("
    SELECT 
        color_status,
        COUNT(*) as count
    FROM customers
    WHERE is_active = 1
    GROUP BY color_status
")->fetchAll(PDO::FETCH_KEY_PAIR);

$colorLabels = [
    'green' => ['label' => 'سبز (خوب)', 'color' => '#22c55e'],
    'yellow' => ['label' => 'زرد (متوسط)', 'color' => '#eab308'],
    'red' => ['label' => 'قرمز (ضعیف)', 'color' => '#ef4444'],
    'gray' => ['label' => 'خاکستری (جدید)', 'color' => '#9ca3af'],
    'orange' => ['label' => 'نارنجی', 'color' => '#f97316'],
    'purple' => ['label' => 'بنفش', 'color' => '#a855f7'],
    'white' => ['label' => 'سفید', 'color' => '#d1d5db']
];

// 10-day order stats
$tenDayOrders = $pdo->query("
    SELECT 
        COUNT(*) as order_count,
        COALESCE(SUM(total_amount), 0) as total_amount,
        COALESCE(SUM((SELECT SUM(quantity) FROM invoice_items WHERE invoice_id = i.id)), 0) as total_packages
    FROM invoices i
    WHERE i.created_at >= DATE_SUB(CURDATE(), INTERVAL 10 DAY)
")->fetch();

// Weekly comparison
$thisWeekOrders = $pdo->query("
    SELECT COUNT(*) as count, COALESCE(SUM(total_amount), 0) as amount
    FROM invoices
    WHERE YEARWEEK(created_at, 1) = YEARWEEK(CURDATE(), 1)
")->fetch();

$lastWeekOrders = $pdo->query("
    SELECT COUNT(*) as count, COALESCE(SUM(total_amount), 0) as amount
    FROM invoices
    WHERE YEARWEEK(created_at, 1) = YEARWEEK(DATE_SUB(CURDATE(), INTERVAL 7 DAY), 1)
")->fetch();

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>📊 پنل نظارت سوپروایزر</h1>
    <div class="header-actions">
        <a href="pending-orders.php" class="btn btn-warning">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
            </svg>
            سفارشات (<?= toPersianNum($pendingCount) ?>)
        </a>
    </div>
</div>

<!-- Today's Summary -->
<div class="summary-cards">
    <div class="summary-card">
        <div class="summary-icon" style="background: rgba(59, 130, 246, 0.1); color: #3b82f6;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                <circle cx="9" cy="7" r="4"/>
                <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
            </svg>
        </div>
        <div class="summary-content">
            <div class="summary-value"><?= toPersianNum($todayTotalStats['visits'] ?? 0) ?></div>
            <div class="summary-label">ویزیت امروز</div>
        </div>
    </div>
    
    <div class="summary-card">
        <div class="summary-icon" style="background: rgba(34, 197, 94, 0.1); color: #22c55e;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                <polyline points="14 2 14 8 20 8"/>
            </svg>
        </div>
        <div class="summary-content">
            <div class="summary-value"><?= toPersianNum($todayTotalStats['invoices'] ?? 0) ?></div>
            <div class="summary-label">فاکتور امروز</div>
        </div>
    </div>
    
    <div class="summary-card">
        <div class="summary-icon" style="background: rgba(168, 85, 247, 0.1); color: #a855f7;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
            </svg>
        </div>
        <div class="summary-content">
            <div class="summary-value"><?= toPersianNum($todayTotalStats['packages'] ?? 0) ?></div>
            <div class="summary-label">بسته فروخته</div>
        </div>
    </div>
    
    <div class="summary-card">
        <div class="summary-icon" style="background: rgba(245, 158, 11, 0.1); color: #f59e0b;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
            </svg>
        </div>
        <div class="summary-content">
            <div class="summary-value"><?= toPersianNum(formatNumber($todayTotalStats['amount'] ?? 0)) ?></div>
            <div class="summary-label">فروش امروز (ریال)</div>
        </div>
    </div>
</div>

<!-- Visitors Performance -->
<div class="card">
    <div class="card-header">
        <h3>🎯 عملکرد ویزیتورها - امروز</h3>
        <a href="team-performance.php" class="btn btn-sm btn-secondary">گزارش کامل</a>
    </div>
    <div class="visitors-grid">
        <?php foreach ($visitors as $v): 
            $vVisits = $todayVisits[$v['id']] ?? 0;
            $vInvoices = $todayInvoices[$v['id']]['count'] ?? 0;
            $vPackages = $todayInvoices[$v['id']]['packages'] ?? 0;
            $vAmount = $todayInvoices[$v['id']]['amount'] ?? 0;
            $yInvoices = $yesterdayInvoices[$v['id']]['count'] ?? 0;
            
            // Calculate performance trend
            $trend = 0;
            if ($yInvoices > 0) {
                $trend = round((($vInvoices - $yInvoices) / $yInvoices) * 100);
            } elseif ($vInvoices > 0) {
                $trend = 100;
            }
        ?>
        <div class="visitor-perf-card">
            <div class="visitor-header">
                <div class="visitor-avatar" style="background: <?= $v['color_code'] ?>">
                    <?= mb_substr($v['full_name'], 0, 1) ?>
                </div>
                <div class="visitor-info">
                    <div class="visitor-name"><?= htmlspecialchars($v['full_name']) ?></div>
                    <div class="visitor-code"><?= $v['visitor_code'] ?? 'کد ندارد' ?></div>
                </div>
                <?php if ($trend != 0): ?>
                <div class="trend-badge <?= $trend > 0 ? 'positive' : 'negative' ?>">
                    <?= $trend > 0 ? '↑' : '↓' ?> <?= toPersianNum(abs($trend)) ?>%
                </div>
                <?php endif; ?>
            </div>
            <div class="visitor-stats">
                <div class="stat-item">
                    <span class="stat-value"><?= toPersianNum($vVisits) ?></span>
                    <span class="stat-label">ویزیت</span>
                </div>
                <div class="stat-item">
                    <span class="stat-value"><?= toPersianNum($vInvoices) ?></span>
                    <span class="stat-label">فاکتور</span>
                </div>
                <div class="stat-item">
                    <span class="stat-value"><?= toPersianNum($vPackages) ?></span>
                    <span class="stat-label">بسته</span>
                </div>
            </div>
            <div class="visitor-actions">
                <a href="invoices.php?user_id=<?= $v['id'] ?>" class="btn btn-sm btn-ghost">فاکتورها</a>
                <a href="activity-log.php?user_id=<?= $v['id'] ?>" class="btn btn-sm btn-ghost">فعالیت</a>
                <button class="btn btn-sm btn-primary" onclick="sendMessageToVisitor(<?= $v['id'] ?>, '<?= addslashes($v['full_name']) ?>')">پیام</button>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="two-column-layout">
    <!-- Recent Activity -->
    <div class="card">
        <div class="card-header">
            <h3>🕐 آخرین فعالیت‌ها</h3>
        </div>
        <div class="activity-list">
            <?php if (empty($recentActivity)): ?>
            <div class="empty-activity">هنوز فعالیتی ثبت نشده</div>
            <?php else: ?>
            <?php foreach ($recentActivity as $act): ?>
            <div class="activity-item">
                <div class="activity-icon" style="background: <?= $act['color_code'] ?>">
                    <?= mb_substr($act['user_name'], 0, 1) ?>
                </div>
                <div class="activity-content">
                    <div class="activity-title">
                        <strong><?= htmlspecialchars($act['user_name']) ?></strong>
                        فاکتور به
                        <strong><?= htmlspecialchars($act['customer_name']) ?></strong>
                    </div>
                    <div class="activity-meta">
                        <span><?= toPersianNum($act['qty']) ?> بسته</span>
                        <span>•</span>
                        <span><?= toPersianNum(jdate('H:i', strtotime($act['created_at']))) ?></span>
                    </div>
                </div>
                <a href="invoice-view.php?id=<?= $act['id'] ?>" class="btn btn-sm btn-ghost">مشاهده</a>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Not Visited Customers -->
    <div class="card">
        <div class="card-header">
            <h3>⚠️ مشتریان بدون ویزیت اخیر</h3>
        </div>
        <div class="priority-list">
            <?php if (empty($notVisitedCustomers)): ?>
            <div class="empty-activity">همه مشتریان فعال ویزیت شده‌اند 👍</div>
            <?php else: ?>
            <?php foreach ($notVisitedCustomers as $c): ?>
            <div class="priority-item">
                <div class="priority-color" style="background: <?= $c['color_status'] === 'green' ? '#22c55e' : ($c['color_status'] === 'yellow' ? '#eab308' : '#9ca3af') ?>;"></div>
                <div class="priority-content">
                    <div class="priority-name"><?= htmlspecialchars($c['name']) ?></div>
                    <div class="priority-meta">
                        <?php if ($c['days_since_visit']): ?>
                        <span class="priority-tag"><?= toPersianNum($c['days_since_visit']) ?> روز از آخرین ویزیت</span>
                        <?php else: ?>
                        <span class="priority-tag">هنوز ویزیت نشده</span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ($c['phone']): ?>
                <a href="tel:<?= $c['phone'] ?>" class="btn btn-sm btn-ghost">تماس</a>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Quick Actions -->
<div class="quick-actions-section">
    <h3>دسترسی سریع</h3>
    <div class="quick-actions-grid">
        <a href="pending-orders.php" class="quick-action-btn highlight">
            <div class="qa-icon" style="background: rgba(245, 158, 11, 0.1); color: #f59e0b;">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                </svg>
            </div>
            <span>سفارشات در انتظار</span>
            <span class="qa-badge"><?= toPersianNum($pendingCount) ?></span>
        </a>
        <a href="invoices.php" class="quick-action-btn">
            <div class="qa-icon" style="background: rgba(34, 197, 94, 0.1); color: #22c55e;">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                    <polyline points="14 2 14 8 20 8"/>
                </svg>
            </div>
            <span>فاکتورها</span>
        </a>
        <a href="customers.php" class="quick-action-btn">
            <div class="qa-icon" style="background: rgba(59, 130, 246, 0.1); color: #3b82f6;">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                    <circle cx="12" cy="7" r="4"/>
                </svg>
            </div>
            <span>مشتریان</span>
        </a>
        <a href="team-performance.php" class="quick-action-btn">
            <div class="qa-icon" style="background: rgba(168, 85, 247, 0.1); color: #a855f7;">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/>
                    <line x1="6" y1="20" x2="6" y2="14"/>
                </svg>
            </div>
            <span>گزارش عملکرد</span>
        </a>
        <a href="reports.php" class="quick-action-btn">
            <div class="qa-icon" style="background: rgba(239, 68, 68, 0.1); color: #ef4444;">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21.21 15.89A10 10 0 1 1 8 2.83"/><path d="M22 12A10 10 0 0 0 12 2v10z"/>
                </svg>
            </div>
            <span>گزارشات کلی</span>
        </a>
        <a href="activity-log.php" class="quick-action-btn">
            <div class="qa-icon" style="background: rgba(107, 114, 128, 0.1); color: #6b7280;">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
                </svg>
            </div>
            <span>لاگ فعالیت‌ها</span>
        </a>
    </div>
</div>

<!-- Stats Grid: 10-Day Stats & Customer Colors -->
<div class="stats-row">
    <!-- 10-Day Stats -->
    <div class="card">
        <div class="card-header">
            <h3>📅 آمار ۱۰ روز اخیر</h3>
        </div>
        <div class="ten-day-stats">
            <div class="tds-item">
                <div class="tds-value"><?= toPersianNum($tenDayOrders['order_count'] ?? 0) ?></div>
                <div class="tds-label">سفارش</div>
            </div>
            <div class="tds-item">
                <div class="tds-value"><?= toPersianNum($tenDayOrders['total_packages'] ?? 0) ?></div>
                <div class="tds-label">بسته</div>
            </div>
            <div class="tds-item">
                <div class="tds-value"><?= toPersianNum(formatNumber($tenDayOrders['total_amount'] ?? 0)) ?></div>
                <div class="tds-label">ریال</div>
            </div>
        </div>
        <div class="week-comparison">
            <div class="week-item">
                <span class="week-label">این هفته:</span>
                <span class="week-value"><?= toPersianNum($thisWeekOrders['count'] ?? 0) ?> سفارش</span>
            </div>
            <div class="week-item">
                <span class="week-label">هفته قبل:</span>
                <span class="week-value"><?= toPersianNum($lastWeekOrders['count'] ?? 0) ?> سفارش</span>
            </div>
            <?php 
            $weekChange = 0;
            if (($lastWeekOrders['count'] ?? 0) > 0) {
                $weekChange = round((($thisWeekOrders['count'] ?? 0) - ($lastWeekOrders['count'] ?? 0)) / ($lastWeekOrders['count'] ?? 1) * 100);
            }
            ?>
            <?php if ($weekChange != 0): ?>
            <div class="week-trend <?= $weekChange > 0 ? 'positive' : 'negative' ?>">
                <?= $weekChange > 0 ? '↑' : '↓' ?> <?= toPersianNum(abs($weekChange)) ?>%
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Customer Color Distribution -->
    <div class="card">
        <div class="card-header">
            <h3>🎨 توزیع رنگ مشتریان</h3>
            <a href="customers.php" class="btn btn-sm btn-ghost">مشاهده همه</a>
        </div>
        <div class="color-distribution">
            <?php 
            $totalCustomers = array_sum($colorStats);
            foreach (['green', 'yellow', 'red', 'gray', 'orange', 'purple'] as $color):
                $count = $colorStats[$color] ?? 0;
                if ($count == 0) continue;
                $percent = $totalCustomers > 0 ? round(($count / $totalCustomers) * 100) : 0;
                $info = $colorLabels[$color] ?? ['label' => $color, 'color' => '#888'];
            ?>
            <div class="color-bar-item">
                <div class="color-bar-header">
                    <span class="color-dot" style="background: <?= $info['color'] ?>"></span>
                    <span class="color-label"><?= $info['label'] ?></span>
                    <span class="color-count"><?= toPersianNum($count) ?></span>
                </div>
                <div class="color-bar-track">
                    <div class="color-bar-fill" style="width: <?= $percent ?>%; background: <?= $info['color'] ?>"></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Send Message Modal -->
<div class="modal" id="messageModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>ارسال پیام به <span id="messageRecipient"></span></h3>
            <button class="modal-close" onclick="closeModal('messageModal')">&times;</button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="messageUserId">
            <div class="form-group">
                <label>عنوان پیام</label>
                <input type="text" id="messageTitle" class="form-control" placeholder="عنوان پیام...">
            </div>
            <div class="form-group">
                <label>متن پیام</label>
                <textarea id="messageText" class="form-control" rows="4" placeholder="متن پیام خود را بنویسید..."></textarea>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('messageModal')">انصراف</button>
            <button class="btn btn-primary" onclick="sendMessage()">ارسال پیام</button>
        </div>
    </div>
</div>

<style>
.summary-cards {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: var(--sp-4);
    margin-bottom: var(--sp-5);
}

.summary-card {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg);
    padding: var(--sp-4);
    display: flex;
    align-items: center;
    gap: var(--sp-4);
}

.summary-icon {
    width: 48px;
    height: 48px;
    border-radius: var(--radius);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.summary-content {
    flex: 1;
}

.summary-value {
    font-size: 1.5rem;
    font-weight: 700;
    line-height: 1.2;
}

.summary-label {
    font-size: 0.85rem;
    color: var(--text-muted);
}

.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: var(--sp-4);
    border-bottom: 1px solid var(--border-color);
}

.card-header h3 {
    margin: 0;
    font-size: 1rem;
}

.visitors-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: var(--sp-4);
    padding: var(--sp-4);
}

.visitor-perf-card {
    background: var(--bg-tertiary);
    border-radius: var(--radius);
    padding: var(--sp-4);
}

.visitor-header {
    display: flex;
    align-items: center;
    gap: var(--sp-3);
    margin-bottom: var(--sp-3);
}

.visitor-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: 700;
}

.visitor-info {
    flex: 1;
}

.visitor-name {
    font-weight: 600;
}

.visitor-code {
    font-size: 0.8rem;
    color: var(--text-muted);
}

.trend-badge {
    padding: 0.25rem 0.5rem;
    border-radius: var(--radius);
    font-size: 0.75rem;
    font-weight: 600;
}

.trend-badge.positive {
    background: rgba(34, 197, 94, 0.1);
    color: #22c55e;
}

.trend-badge.negative {
    background: rgba(239, 68, 68, 0.1);
    color: #ef4444;
}

.visitor-stats {
    display: flex;
    justify-content: space-around;
    padding: var(--sp-3) 0;
    border-top: 1px solid var(--border-color);
    border-bottom: 1px solid var(--border-color);
    margin-bottom: var(--sp-3);
}

.visitor-stats .stat-item {
    text-align: center;
}

.visitor-stats .stat-value {
    display: block;
    font-size: 1.25rem;
    font-weight: 700;
    color: var(--primary);
}

.visitor-stats .stat-label {
    font-size: 0.75rem;
    color: var(--text-muted);
}

.visitor-actions {
    display: flex;
    gap: var(--sp-2);
}

.visitor-actions .btn {
    flex: 1;
    font-size: 0.8rem;
    padding: 0.4rem;
}

.two-column-layout {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: var(--sp-4);
    margin-bottom: var(--sp-5);
}

.activity-list, .priority-list {
    max-height: 400px;
    overflow-y: auto;
}

.activity-item, .priority-item {
    display: flex;
    align-items: center;
    gap: var(--sp-3);
    padding: var(--sp-3) var(--sp-4);
    border-bottom: 1px solid var(--border-color);
}

.activity-item:last-child, .priority-item:last-child {
    border-bottom: none;
}

.activity-icon {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: 600;
    font-size: 0.9rem;
    flex-shrink: 0;
}

.activity-content, .priority-content {
    flex: 1;
    min-width: 0;
}

.activity-title {
    font-size: 0.9rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.activity-meta {
    display: flex;
    gap: var(--sp-2);
    font-size: 0.8rem;
    color: var(--text-muted);
}

.priority-color {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    flex-shrink: 0;
}

.priority-name {
    font-weight: 500;
}

.priority-meta {
    font-size: 0.8rem;
    color: var(--text-muted);
}

.priority-tag {
    background: rgba(239, 68, 68, 0.1);
    color: #ef4444;
    padding: 0.15rem 0.5rem;
    border-radius: var(--radius);
    font-size: 0.75rem;
}

.empty-activity {
    padding: var(--sp-6);
    text-align: center;
    color: var(--text-muted);
}

.quick-actions-section h3 {
    margin-bottom: var(--sp-4);
}

.quick-actions-grid {
    display: grid;
    grid-template-columns: repeat(6, 1fr);
    gap: var(--sp-3);
}

.quick-action-btn {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: var(--sp-2);
    padding: var(--sp-4);
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg);
    text-decoration: none;
    color: var(--text-primary);
    transition: var(--transition);
}

.quick-action-btn:hover {
    border-color: var(--primary);
    box-shadow: var(--shadow-md);
    transform: translateY(-2px);
}

.qa-icon {
    width: 48px;
    height: 48px;
    border-radius: var(--radius);
    display: flex;
    align-items: center;
    justify-content: center;
}

.quick-action-btn span {
    font-size: 0.85rem;
    text-align: center;
}

@media (max-width: 1024px) {
    .summary-cards {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .two-column-layout {
        grid-template-columns: 1fr;
    }
    
    .quick-actions-grid {
        grid-template-columns: repeat(3, 1fr);
    }
}

@media (max-width: 640px) {
    .summary-cards {
        grid-template-columns: 1fr;
    }
    
    .visitors-grid {
        grid-template-columns: 1fr;
    }
    
    .quick-actions-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

/* Quick action highlight */
.quick-action-btn.highlight {
    border-color: var(--warning);
    background: rgba(245, 158, 11, 0.05);
}

.qa-badge {
    background: var(--warning);
    color: white;
    padding: 0.15rem 0.5rem;
    border-radius: 10px;
    font-size: 0.75rem;
    font-weight: 700;
}

/* Stats Row */
.stats-row {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: var(--sp-4);
    margin-bottom: var(--sp-5);
}

/* 10-Day Stats */
.ten-day-stats {
    display: flex;
    justify-content: space-around;
    padding: var(--sp-4);
    border-bottom: 1px solid var(--border-color);
}

.tds-item {
    text-align: center;
}

.tds-value {
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--primary);
}

.tds-label {
    font-size: 0.85rem;
    color: var(--text-muted);
}

.week-comparison {
    display: flex;
    align-items: center;
    gap: var(--sp-4);
    padding: var(--sp-3) var(--sp-4);
    font-size: 0.9rem;
}

.week-item {
    display: flex;
    gap: var(--sp-2);
}

.week-label {
    color: var(--text-muted);
}

.week-value {
    font-weight: 600;
}

.week-trend {
    padding: 0.25rem 0.75rem;
    border-radius: var(--radius);
    font-size: 0.85rem;
    font-weight: 600;
    margin-right: auto;
}

.week-trend.positive {
    background: rgba(34, 197, 94, 0.1);
    color: #22c55e;
}

.week-trend.negative {
    background: rgba(239, 68, 68, 0.1);
    color: #ef4444;
}

/* Color Distribution */
.color-distribution {
    padding: var(--sp-4);
    display: flex;
    flex-direction: column;
    gap: var(--sp-3);
}

.color-bar-item {
    display: flex;
    flex-direction: column;
    gap: var(--sp-1);
}

.color-bar-header {
    display: flex;
    align-items: center;
    gap: var(--sp-2);
    font-size: 0.9rem;
}

.color-dot {
    width: 12px;
    height: 12px;
    border-radius: 50%;
}

.color-label {
    flex: 1;
}

.color-count {
    font-weight: 600;
}

.color-bar-track {
    height: 8px;
    background: var(--bg-tertiary);
    border-radius: 4px;
    overflow: hidden;
}

.color-bar-fill {
    height: 100%;
    border-radius: 4px;
    transition: width 0.5s ease;
}

@media (max-width: 768px) {
    .stats-row {
        grid-template-columns: 1fr;
    }
    
    .week-comparison {
        flex-wrap: wrap;
    }
}
</style>

<script>
function sendMessageToVisitor(userId, name) {
    document.getElementById('messageUserId').value = userId;
    document.getElementById('messageRecipient').textContent = name;
    document.getElementById('messageTitle').value = '';
    document.getElementById('messageText').value = '';
    document.getElementById('messageModal').classList.add('active');
}

async function sendMessage() {
    const userId = document.getElementById('messageUserId').value;
    const title = document.getElementById('messageTitle').value.trim();
    const message = document.getElementById('messageText').value.trim();
    
    if (!title || !message) {
        alert('لطفاً عنوان و متن پیام را وارد کنید');
        return;
    }
    
    try {
        const fd = new FormData();
        fd.append('user_id', userId);
        fd.append('title', title);
        fd.append('message', message);
        fd.append('type', 'message');
        
        const res = await fetch('api/notifications.php', {
            method: 'POST',
            body: fd
        });
        
        const data = await res.json();
        
        if (data.success) {
            alert('پیام با موفقیت ارسال شد');
            closeModal('messageModal');
        } else {
            alert(data.message || 'خطا در ارسال پیام');
        }
    } catch (e) {
        alert('خطا در ارسال پیام');
    }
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

<?php require_once 'includes/footer.php'; ?>
