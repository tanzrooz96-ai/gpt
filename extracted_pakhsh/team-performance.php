<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/jalali.php';

$auth = new Auth($pdo);
$auth->requireAuth();
$auth->requireRole(['admin', 'supervisor']);

$user = $auth->getUser();
$pageTitle = 'عملکرد تیم';
$currentPage = 'performance';

// Get team members (visitors) with today stats
$visitors = $pdo->query("SELECT u.*, 
    (SELECT COUNT(*) FROM invoices WHERE user_id = u.id AND DATE(created_at) = CURDATE()) as today_invoices,
    (SELECT COALESCE(SUM(total_amount), 0) FROM invoices WHERE user_id = u.id AND DATE(created_at) = CURDATE()) as today_sales,
    (SELECT COALESCE(SUM(ii.quantity), 0) FROM invoice_items ii JOIN invoices i ON ii.invoice_id = i.id WHERE i.user_id = u.id AND DATE(i.created_at) = CURDATE()) as today_packages,
    (SELECT COUNT(*) FROM visits WHERE user_id = u.id AND visit_date_only = CURDATE()) as today_visits,
    (SELECT MAX(created_at) FROM invoices WHERE user_id = u.id) as last_invoice_time,
    (SELECT MAX(visit_date) FROM visits WHERE user_id = u.id) as last_visit_time
    FROM users u 
    WHERE u.role = 'visitor' AND u.is_active = 1
    ORDER BY today_sales DESC")->fetchAll();

// This week stats
$weekStart = date('Y-m-d', strtotime('saturday this week'));
$weekStats = $pdo->query("SELECT 
    COUNT(DISTINCT user_id) as active_visitors,
    COUNT(*) as total_invoices,
    COALESCE(SUM(total_amount), 0) as total_sales,
    (SELECT COALESCE(SUM(ii.quantity), 0) FROM invoice_items ii JOIN invoices i ON ii.invoice_id = i.id WHERE i.created_at >= '$weekStart') as total_packages
    FROM invoices 
    WHERE created_at >= '$weekStart'")->fetch();

// Today stats
$todayStats = $pdo->query("SELECT 
    COUNT(DISTINCT user_id) as active_visitors,
    COUNT(*) as total_invoices,
    COALESCE(SUM(total_amount), 0) as total_sales,
    (SELECT COUNT(*) FROM visits WHERE visit_date_only = CURDATE()) as total_visits,
    (SELECT COUNT(*) FROM invoices WHERE DATE(created_at) = CURDATE() AND status = 'pending') as pending_orders
    FROM invoices 
    WHERE DATE(created_at) = CURDATE()")->fetch();

// Recent activity (last 15 activities)
$recentActivity = $pdo->query("
    (SELECT 'invoice' as type, i.id, i.invoice_number as title, u.full_name as user_name, u.color_code, 
            c.name as customer_name, i.total_amount as amount, i.created_at
     FROM invoices i 
     JOIN users u ON i.user_id = u.id 
     JOIN customers c ON i.customer_id = c.id
     WHERE DATE(i.created_at) = CURDATE()
     ORDER BY i.created_at DESC LIMIT 15)
    UNION ALL
    (SELECT 'visit' as type, v.id, v.result as title, u.full_name as user_name, u.color_code,
            c.name as customer_name, 0 as amount, v.visit_date as created_at
     FROM visits v
     JOIN users u ON v.user_id = u.id
     JOIN customers c ON v.customer_id = c.id
     WHERE v.visit_date_only = CURDATE()
     ORDER BY v.visit_date DESC LIMIT 15)
    ORDER BY created_at DESC LIMIT 15
")->fetchAll();

// Pending orders count
$pendingOrders = $pdo->query("SELECT COUNT(*) as count FROM invoices WHERE status = 'pending' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetch()['count'];

// Helper function for time ago
function timeAgo($datetime) {
    $time = strtotime($datetime);
    $diff = time() - $time;
    
    if ($diff < 60) return 'همین الان';
    if ($diff < 3600) return toPersianNum(floor($diff / 60)) . ' دقیقه پیش';
    if ($diff < 86400) return toPersianNum(floor($diff / 3600)) . ' ساعت پیش';
    return toPersianNum(floor($diff / 86400)) . ' روز پیش';
}

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>📊 عملکرد تیم</h1>
    <div class="header-actions">
        <a href="pending-orders.php" class="btn btn-warning">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
            </svg>
            سفارشات در انتظار
            <?php if ($pendingOrders > 0): ?>
            <span class="badge badge-solid-danger"><?= toPersianNum($pendingOrders) ?></span>
            <?php endif; ?>
        </a>
    </div>
</div>

<!-- Today Stats -->
<div class="stats-grid">
    <div class="stat-card clickable" onclick="location.href='invoices.php'">
        <div class="stat-icon success">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                <polyline points="14 2 14 8 20 8"/>
            </svg>
        </div>
        <div class="stat-info">
            <h3><?= toPersianNum($todayStats['total_invoices']) ?></h3>
            <p>فاکتور امروز</p>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon primary">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="10" r="3"/>
                <path d="M12 21.7C17.3 17 20 13 20 10a8 8 0 1 0-16 0c0 3 2.7 7 8 11.7z"/>
            </svg>
        </div>
        <div class="stat-info">
            <h3><?= toPersianNum($todayStats['total_visits']) ?></h3>
            <p>ویزیت امروز</p>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon warning">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="12" y1="1" x2="12" y2="23"/>
                <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
            </svg>
        </div>
        <div class="stat-info">
            <h3><?= formatPrice($todayStats['total_sales'], '') ?></h3>
            <p>فروش امروز</p>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon info">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                <circle cx="9" cy="7" r="4"/>
                <path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>
            </svg>
        </div>
        <div class="stat-info">
            <h3><?= toPersianNum($todayStats['active_visitors']) ?></h3>
            <p>ویزیتور فعال</p>
        </div>
    </div>
</div>

<div class="dashboard-grid">
    <!-- Team Ranking -->
    <div class="card team-ranking">
        <div class="card-header">
            <h3 class="card-title">🏆 رتبه‌بندی امروز</h3>
            <span class="badge badge-primary"><?= todayJalali('j F') ?></span>
        </div>
        <div class="card-body" style="padding: 0;">
            <?php if (empty($visitors)): ?>
            <div class="empty-state">
                <p>ویزیتوری یافت نشد</p>
            </div>
            <?php else: ?>
            <div class="visitor-list">
                <?php 
                $rank = 1;
                foreach ($visitors as $v): 
                    $medal = '';
                    if ($rank === 1) $medal = '🥇';
                    elseif ($rank === 2) $medal = '🥈';
                    elseif ($rank === 3) $medal = '🥉';
                    
                    // Calculate activity status
                    $lastActivity = max(strtotime($v['last_invoice_time'] ?? '2000-01-01'), strtotime($v['last_visit_time'] ?? '2000-01-01'));
                    $minutesAgo = (time() - $lastActivity) / 60;
                    $isActive = $minutesAgo < 60; // Active in last hour
                ?>
                <div class="visitor-row">
                    <div class="visitor-rank"><?= $medal ?: toPersianNum($rank) ?></div>
                    <div class="visitor-avatar" style="background: <?= htmlspecialchars($v['color_code'] ?? '#3b82f6') ?>">
                        <?= mb_substr($v['full_name'], 0, 1) ?>
                        <?php if ($isActive): ?>
                        <span class="status-dot online"></span>
                        <?php endif; ?>
                    </div>
                    <div class="visitor-info">
                        <div class="visitor-name"><?= htmlspecialchars($v['full_name']) ?></div>
                        <div class="visitor-code"><?= htmlspecialchars($v['visitor_code'] ?? '-') ?></div>
                    </div>
                    <div class="visitor-stats">
                        <div class="stat-mini">
                            <span class="stat-num"><?= toPersianNum($v['today_visits']) ?></span>
                            <span class="stat-txt">ویزیت</span>
                        </div>
                        <div class="stat-mini">
                            <span class="stat-num"><?= toPersianNum($v['today_invoices']) ?></span>
                            <span class="stat-txt">فاکتور</span>
                        </div>
                        <div class="stat-mini">
                            <span class="stat-num"><?= toPersianNum($v['today_packages']) ?></span>
                            <span class="stat-txt">بسته</span>
                        </div>
                    </div>
                    <div class="visitor-sales">
                        <?= formatPrice($v['today_sales'], '') ?>
                    </div>
                </div>
                <?php 
                    $rank++;
                endforeach; 
                ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Recent Activity -->
    <div class="card recent-activity">
        <div class="card-header">
            <h3 class="card-title">⚡ فعالیت‌های امروز</h3>
        </div>
        <div class="card-body" style="padding: 0;">
            <?php if (empty($recentActivity)): ?>
            <div class="empty-state" style="padding: var(--sp-4);">
                <p>فعالیتی ثبت نشده</p>
            </div>
            <?php else: ?>
            <div class="activity-list">
                <?php foreach ($recentActivity as $act): ?>
                <div class="activity-item">
                    <div class="activity-avatar" style="background: <?= htmlspecialchars($act['color_code'] ?? '#3b82f6') ?>">
                        <?php if ($act['type'] === 'invoice'): ?>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        </svg>
                        <?php else: ?>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="10" r="3"/><path d="M12 21.7C17.3 17 20 13 20 10a8 8 0 1 0-16 0c0 3 2.7 7 8 11.7z"/>
                        </svg>
                        <?php endif; ?>
                    </div>
                    <div class="activity-content">
                        <div class="activity-title">
                            <strong><?= htmlspecialchars($act['user_name']) ?></strong>
                            <?php if ($act['type'] === 'invoice'): ?>
                            فاکتور ثبت کرد:
                            <?php else: ?>
                            <?= $act['title'] === 'ordered' ? 'سفارش گرفت از' : 'ویزیت کرد' ?>
                            <?php endif; ?>
                            <span class="customer-name"><?= htmlspecialchars($act['customer_name']) ?></span>
                        </div>
                        <div class="activity-meta">
                            <span class="activity-time"><?= timeAgo($act['created_at']) ?></span>
                            <?php if ($act['amount'] > 0): ?>
                            <span class="activity-amount"><?= formatPrice($act['amount'], '') ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Week Summary -->
<div class="card week-summary">
    <div class="card-header">
        <h3 class="card-title">📈 خلاصه هفته</h3>
    </div>
    <div class="card-body">
        <div class="week-stats">
            <div class="week-stat">
                <div class="week-stat-value"><?= toPersianNum($weekStats['total_invoices']) ?></div>
                <div class="week-stat-label">فاکتور</div>
            </div>
            <div class="week-stat">
                <div class="week-stat-value"><?= toPersianNum($weekStats['total_packages']) ?></div>
                <div class="week-stat-label">بسته</div>
            </div>
            <div class="week-stat">
                <div class="week-stat-value"><?= formatPrice($weekStats['total_sales'], '') ?></div>
                <div class="week-stat-label">فروش کل</div>
            </div>
            <div class="week-stat">
                <div class="week-stat-value"><?= toPersianNum($weekStats['active_visitors']) ?></div>
                <div class="week-stat-label">ویزیتور فعال</div>
            </div>
        </div>
    </div>
</div>

<style>
.dashboard-grid {
    display: grid;
    grid-template-columns: 1.5fr 1fr;
    gap: var(--sp-4);
    margin-bottom: var(--sp-4);
}

.stat-card.clickable {
    cursor: pointer;
    transition: var(--transition);
}

.stat-card.clickable:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-lg);
}

/* Team Ranking */
.visitor-list {
    max-height: 500px;
    overflow-y: auto;
}

.visitor-row {
    display: flex;
    align-items: center;
    gap: var(--sp-3);
    padding: var(--sp-3) var(--sp-4);
    border-bottom: 1px solid var(--border-color);
    transition: var(--transition);
}

.visitor-row:hover {
    background: var(--bg-tertiary);
}

.visitor-rank {
    width: 30px;
    text-align: center;
    font-weight: 700;
    font-size: 1.1rem;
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
    position: relative;
    flex-shrink: 0;
}

.status-dot {
    position: absolute;
    bottom: 0;
    right: 0;
    width: 12px;
    height: 12px;
    border-radius: 50%;
    border: 2px solid var(--bg-card);
}

.status-dot.online {
    background: #22c55e;
}

.visitor-info {
    flex: 1;
    min-width: 0;
}

.visitor-name {
    font-weight: 600;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.visitor-code {
    font-size: 0.75rem;
    color: var(--text-muted);
}

.visitor-stats {
    display: flex;
    gap: var(--sp-3);
}

.stat-mini {
    text-align: center;
    min-width: 45px;
}

.stat-num {
    display: block;
    font-weight: 700;
    color: var(--primary);
}

.stat-txt {
    font-size: 0.7rem;
    color: var(--text-muted);
}

.visitor-sales {
    font-weight: 700;
    color: var(--success);
    min-width: 80px;
    text-align: left;
}

/* Activity List */
.activity-list {
    max-height: 500px;
    overflow-y: auto;
}

.activity-item {
    display: flex;
    gap: var(--sp-3);
    padding: var(--sp-3) var(--sp-4);
    border-bottom: 1px solid var(--border-color);
}

.activity-avatar {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    flex-shrink: 0;
}

.activity-content {
    flex: 1;
    min-width: 0;
}

.activity-title {
    font-size: 0.9rem;
    line-height: 1.4;
}

.activity-title .customer-name {
    color: var(--primary);
}

.activity-meta {
    display: flex;
    gap: var(--sp-3);
    margin-top: var(--sp-1);
    font-size: 0.8rem;
}

.activity-time {
    color: var(--text-muted);
}

.activity-amount {
    color: var(--success);
    font-weight: 600;
}

/* Week Summary */
.week-stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: var(--sp-4);
}

.week-stat {
    text-align: center;
    padding: var(--sp-4);
    background: var(--bg-tertiary);
    border-radius: var(--radius);
}

.week-stat-value {
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--primary);
}

.week-stat-label {
    font-size: 0.85rem;
    color: var(--text-muted);
    margin-top: var(--sp-1);
}

@media (max-width: 1024px) {
    .dashboard-grid {
        grid-template-columns: 1fr;
    }
    
    .week-stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 640px) {
    .visitor-stats {
        display: none;
    }
    
    .visitor-row {
        flex-wrap: wrap;
    }
    
    .visitor-sales {
        width: 100%;
        text-align: right;
        margin-top: var(--sp-2);
        padding-top: var(--sp-2);
        border-top: 1px dashed var(--border-color);
    }
}
</style>

<?php require_once 'includes/footer.php'; ?>
