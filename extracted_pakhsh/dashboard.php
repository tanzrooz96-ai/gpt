<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/jalali.php';
$auth->requireAuth();

$pageTitle = 'داشبورد';
$currentPage = 'dashboard';

$db = getDB();
$user = $auth->getCurrentUser();

// آمار کلی
$stats = [];

if ($user['role'] === 'admin' || $user['role'] === 'supervisor') {
    // تعداد کارمندان
    $stmt = $db->query("SELECT COUNT(*) as count FROM users WHERE role IN ('supervisor', 'visitor') AND is_active = 1");
    $stats['users'] = $stmt->fetch()['count'];
    
    // تعداد مشتریان
    $stmt = $db->query("SELECT COUNT(*) as count FROM customers WHERE is_active = 1");
    $stats['customers'] = $stmt->fetch()['count'];
    
    // تعداد کالاها
    $stmt = $db->query("SELECT COUNT(*) as count FROM products WHERE is_active = 1");
    $stats['products'] = $stmt->fetch()['count'];
    
    // فروش امروز
    $stmt = $db->query("SELECT COALESCE(SUM(total_amount), 0) as total FROM invoices WHERE DATE(created_at) = CURDATE()");
    $stats['today_sales'] = $stmt->fetch()['total'];
    
    // فاکتورهای امروز
    $stmt = $db->query("SELECT COUNT(*) as count FROM invoices WHERE DATE(created_at) = CURDATE()");
    $stats['today_invoices'] = $stmt->fetch()['count'];
    
    // ویزیت‌های امروز
    $stmt = $db->query("SELECT COUNT(*) as count FROM visits WHERE visit_date_only = CURDATE()");
    $stats['today_visits'] = $stmt->fetch()['count'];
    
    // وضعیت مشتریان بر اساس رنگ
    $stmt = $db->query("SELECT color_status, COUNT(*) as count FROM customers WHERE is_active = 1 GROUP BY color_status");
    $colorStats = [];
    while ($row = $stmt->fetch()) {
        $colorStats[$row['color_status']] = $row['count'];
    }
    
    // ۱۰ فاکتور آخر
    $stmt = $db->query("
        SELECT i.*, c.name as customer_name, u.full_name as visitor_name, u.color_code as visitor_color
        FROM invoices i
        JOIN customers c ON i.customer_id = c.id
        JOIN users u ON i.user_id = u.id
        ORDER BY i.created_at DESC
        LIMIT 10
    ");
    $recentInvoices = $stmt->fetchAll();
    
    // فروش ۷ روز اخیر
    $stmt = $db->query("
        SELECT DATE(created_at) as date, SUM(total_amount) as total
        FROM invoices
        WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
        GROUP BY DATE(created_at)
        ORDER BY date
    ");
    $weekSales = $stmt->fetchAll();
    
} else {
    // آمار ویزیتور
    $stmt = $db->prepare("SELECT total_points, visitor_code FROM users WHERE id = ?");
    $stmt->execute([$user['id']]);
    $userData = $stmt->fetch();
    $stats['points'] = $userData['total_points'];
    $visitorCode = $userData['visitor_code'] ?? '';
    
    // وظایف امروز
    $todayPersianDay = getPersianDayNumber();
    $stmt = $db->prepare("
        SELECT ws.*, r.name as route_name, 
               (SELECT COUNT(*) FROM customer_routes WHERE route_id = r.id) as customer_count
        FROM weekly_schedules ws
        JOIN routes r ON ws.route_id = r.id
        WHERE ws.user_id = ? 
        AND ws.day_of_week = ?
    ");
    $stmt->execute([$user['id'], $todayPersianDay]);
    $todayTasks = $stmt->fetchAll();
    
    // ویزیت‌های امروز
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM visits WHERE user_id = ? AND visit_date_only = CURDATE()");
    $stmt->execute([$user['id']]);
    $stats['today_visits'] = $stmt->fetch()['count'];
    
    // فاکتورهای امروز با تعداد بسته
    $stmt = $db->prepare("SELECT 
        COUNT(DISTINCT i.id) as count, 
        COALESCE(SUM(i.total_amount), 0) as total,
        (SELECT COALESCE(SUM(ii.quantity), 0) FROM invoice_items ii JOIN invoices inv ON ii.invoice_id = inv.id WHERE inv.user_id = ? AND DATE(inv.created_at) = CURDATE()) as packages
        FROM invoices i WHERE i.user_id = ? AND DATE(i.created_at) = CURDATE()");
    $stmt->execute([$user['id'], $user['id']]);
    $todayInvoices = $stmt->fetch();
    $stats['today_invoices'] = $todayInvoices['count'];
    $stats['today_sales'] = $todayInvoices['total'];
    $stats['today_packages'] = $todayInvoices['packages'];
    
    // فاکتورهای دیروز با تعداد بسته
    $stmt = $db->prepare("SELECT 
        COUNT(DISTINCT i.id) as count, 
        COALESCE(SUM(i.total_amount), 0) as total,
        (SELECT COALESCE(SUM(ii.quantity), 0) FROM invoice_items ii JOIN invoices inv ON ii.invoice_id = inv.id WHERE inv.user_id = ? AND DATE(inv.created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)) as packages
        FROM invoices i WHERE i.user_id = ? AND DATE(i.created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)");
    $stmt->execute([$user['id'], $user['id']]);
    $yesterdayInvoices = $stmt->fetch();
    $stats['yesterday_invoices'] = $yesterdayInvoices['count'];
    $stats['yesterday_sales'] = $yesterdayInvoices['total'];
    $stats['yesterday_packages'] = $yesterdayInvoices['packages'];
    
    // لیست فاکتورهای امروز برای واتساپ
    $stmt = $db->prepare("SELECT i.invoice_number, i.total_amount, c.name as customer_name, c.phone, c.address,
        (SELECT SUM(ii.quantity) FROM invoice_items ii WHERE ii.invoice_id = i.id) as total_qty
        FROM invoices i 
        JOIN customers c ON i.customer_id = c.id 
        WHERE i.user_id = ? AND DATE(i.created_at) = CURDATE()
        ORDER BY i.created_at");
    $stmt->execute([$user['id']]);
    $todayInvoicesList = $stmt->fetchAll();
    
    // لیست فاکتورهای دیروز برای واتساپ
    $stmt = $db->prepare("SELECT i.invoice_number, i.total_amount, c.name as customer_name, c.phone, c.address,
        (SELECT SUM(ii.quantity) FROM invoice_items ii WHERE ii.invoice_id = i.id) as total_qty
        FROM invoices i 
        JOIN customers c ON i.customer_id = c.id 
        WHERE i.user_id = ? AND DATE(i.created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)
        ORDER BY i.created_at");
    $stmt->execute([$user['id']]);
    $yesterdayInvoicesList = $stmt->fetchAll();
}

require_once __DIR__ . '/includes/header.php';
?>

<?php if ($user['role'] === 'admin' || $user['role'] === 'supervisor'): ?>
<!-- داشبورد مدیر و سوپروایزر -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon primary">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        </div>
        <div class="stat-info">
            <h3><?= formatNumber($stats['users']) ?></h3>
            <p>کارمند فعال</p>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon success">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        </div>
        <div class="stat-info">
            <h3><?= formatNumber($stats['customers']) ?></h3>
            <p>مشتری</p>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon warning">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
        </div>
        <div class="stat-info">
            <h3><?= formatNumber($stats['products']) ?></h3>
            <p>کالای موجود</p>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon danger">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </div>
        <div class="stat-info">
            <h3><?= formatNumber($stats['today_sales']) ?></h3>
            <p>فروش امروز (تومان)</p>
        </div>
    </div>
</div>

<div class="grid grid-2" style="gap: 24px;">
    <!-- وضعیت مشتریان -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">وضعیت مشتریان</h3>
            <a href="customers.php" class="btn btn-sm btn-outline">مشاهده همه</a>
        </div>
        <div class="card-body">
            <div class="customer-status-grid" style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px;">
                <div class="status-item" style="text-align: center; padding: 16px; background: var(--bg-tertiary); border-radius: var(--radius); border-right: 4px solid var(--status-green);">
                    <h4 style="font-size: 1.5rem; color: var(--status-green);"><?= $colorStats['green'] ?? 0 ?></h4>
                    <p style="font-size: 0.85rem; color: var(--text-muted);">سبز (سفارش داده)</p>
                </div>
                <div class="status-item" style="text-align: center; padding: 16px; background: var(--bg-tertiary); border-radius: var(--radius); border-right: 4px solid var(--status-yellow);">
                    <h4 style="font-size: 1.5rem; color: var(--status-yellow);"><?= $colorStats['yellow'] ?? 0 ?></h4>
                    <p style="font-size: 0.85rem; color: var(--text-muted);">زرد (+۵ روز)</p>
                </div>
                <div class="status-item" style="text-align: center; padding: 16px; background: var(--bg-tertiary); border-radius: var(--radius); border-right: 4px solid var(--status-orange);">
                    <h4 style="font-size: 1.5rem; color: var(--status-orange);"><?= $colorStats['orange'] ?? 0 ?></h4>
                    <p style="font-size: 0.85rem; color: var(--text-muted);">نارنجی (سفارش نداد)</p>
                </div>
                <div class="status-item" style="text-align: center; padding: 16px; background: var(--bg-tertiary); border-radius: var(--radius); border-right: 4px solid var(--status-red);">
                    <h4 style="font-size: 1.5rem; color: var(--status-red);"><?= $colorStats['red'] ?? 0 ?></h4>
                    <p style="font-size: 0.85rem; color: var(--text-muted);">قرمز (+۵ روز بدون)</p>
                </div>
                <div class="status-item" style="text-align: center; padding: 16px; background: var(--bg-tertiary); border-radius: var(--radius); border-right: 4px solid var(--status-purple);">
                    <h4 style="font-size: 1.5rem; color: var(--status-purple);"><?= $colorStats['purple'] ?? 0 ?></h4>
                    <p style="font-size: 0.85rem; color: var(--text-muted);">بنفش (+۱۰ روز)</p>
                </div>
                <div class="status-item" style="text-align: center; padding: 16px; background: var(--bg-tertiary); border-radius: var(--radius); border-right: 4px solid #94a3b8;">
                    <h4 style="font-size: 1.5rem; color: var(--text-muted);"><?= $colorStats['white'] ?? 0 ?></h4>
                    <p style="font-size: 0.85rem; color: var(--text-muted);">سفید (جدید)</p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- آمار امروز -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">آمار امروز</h3>
            <span class="badge badge-primary"><?= jdate('l j F', time()) ?></span>
        </div>
        <div class="card-body">
            <div style="display: flex; flex-direction: column; gap: 20px;">
                <div style="display: flex; align-items: center; justify-content: space-between; padding-bottom: 16px; border-bottom: 1px solid var(--border-color);">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <div style="width: 44px; height: 44px; background: rgb(34 197 94 / 0.15); border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="var(--success)" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                        </div>
                        <span>ویزیت‌های انجام شده</span>
                    </div>
                    <strong style="font-size: 1.2rem;"><?= formatNumber($stats['today_visits']) ?></strong>
                </div>
                
                <div style="display: flex; align-items: center; justify-content: space-between; padding-bottom: 16px; border-bottom: 1px solid var(--border-color);">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <div style="width: 44px; height: 44px; background: rgb(14 165 233 / 0.15); border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                        </div>
                        <span>فاکتورهای صادر شده</span>
                    </div>
                    <strong style="font-size: 1.2rem;"><?= formatNumber($stats['today_invoices']) ?></strong>
                </div>
                
                <div style="display: flex; align-items: center; justify-content: space-between;">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <div style="width: 44px; height: 44px; background: rgb(239 68 68 / 0.15); border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="var(--danger)" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                        </div>
                        <span>مجموع فروش</span>
                    </div>
                    <strong style="font-size: 1.2rem;"><?= formatNumber($stats['today_sales']) ?> تومان</strong>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- آخرین فاکتورها -->
<div class="card mt-3">
    <div class="card-header">
        <h3 class="card-title">آخرین فاکتورها</h3>
        <a href="invoices.php" class="btn btn-sm btn-outline">مشاهده همه</a>
    </div>
    <div class="table-container">
        <table class="table">
            <thead>
                <tr>
                    <th>شماره فاکتور</th>
                    <th>مشتری</th>
                    <th>ویزیتور</th>
                    <th>مبلغ</th>
                    <th>امتیاز</th>
                    <th>تاریخ</th>
                    <th>وضعیت</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recentInvoices as $invoice): ?>
                <tr>
                    <td><code><?= $invoice['invoice_number'] ?></code></td>
                    <td><?= htmlspecialchars($invoice['customer_name']) ?></td>
                    <td>
                        <span style="display: inline-flex; align-items: center; gap: 6px;">
                            <span style="width: 10px; height: 10px; border-radius: 50%; background: <?= htmlspecialchars($invoice['visitor_color'] ?? '#3b82f6') ?>;"></span>
                            <?= htmlspecialchars($invoice['visitor_name']) ?>
                        </span>
                    </td>
                    <td><?= formatNumber($invoice['total_amount']) ?> تومان</td>
                    <td><span class="badge badge-warning"><?= $invoice['total_points'] ?> امتیاز</span></td>
                    <td><?= dateToJalali($invoice['created_at'], 'Y/m/d H:i') ?></td>
                    <td>
                        <?php
                        $statusBadges = [
                            'pending' => ['badge-warning', 'در انتظار'],
                            'confirmed' => ['badge-info', 'تایید شده'],
                            'delivered' => ['badge-success', 'تحویل شده'],
                            'cancelled' => ['badge-danger', 'لغو شده']
                        ];
                        $badge = $statusBadges[$invoice['status']] ?? ['badge-secondary', $invoice['status']];
                        ?>
                        <span class="badge <?= $badge[0] ?>"><?= $badge[1] ?></span>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($recentInvoices)): ?>
                <tr>
                    <td colspan="7" class="text-center text-muted" style="padding: 40px;">هنوز فاکتوری ثبت نشده است</td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php else: ?>
<!-- داشبورد ویزیتور -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon warning">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
        </div>
        <div class="stat-info">
            <h3><?= formatNumber($stats['points']) ?></h3>
            <p>امتیاز شما</p>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon success">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
        </div>
        <div class="stat-info">
            <h3><?= formatNumber($stats['today_visits']) ?></h3>
            <p>ویزیت امروز</p>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon primary">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
        </div>
        <div class="stat-info">
            <h3><?= formatNumber($stats['today_packages'] ?? 0) ?></h3>
            <p>بسته امروز</p>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon danger">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
        </div>
        <div class="stat-info">
            <h3><?= formatNumber($stats['today_invoices']) ?></h3>
            <p>فاکتور امروز</p>
        </div>
    </div>
</div>

<!-- گزارش امروز و دیروز -->
<div class="reports-row">
    <!-- گزارش امروز -->
    <div class="card report-card">
        <div class="card-header">
            <h3 class="card-title">📊 گزارش امروز</h3>
            <?php if (!empty($todayInvoicesList)): ?>
            <button class="btn btn-sm" style="background: #25D366; color: white;" onclick="sendDayReportToWhatsApp('today')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                واتساپ
            </button>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <div class="report-summary">
                <div class="report-item">
                    <span class="report-label">تعداد فاکتور</span>
                    <span class="report-value"><?= formatNumber($stats['today_invoices']) ?></span>
                </div>
                <div class="report-item">
                    <span class="report-label">تعداد بسته</span>
                    <span class="report-value"><?= formatNumber($stats['today_packages'] ?? 0) ?></span>
                </div>
            </div>
            <?php if (empty($todayInvoicesList)): ?>
            <p class="text-muted text-center" style="padding: 20px 0;">هنوز فاکتوری ثبت نشده</p>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- گزارش دیروز -->
    <div class="card report-card">
        <div class="card-header">
            <h3 class="card-title">📅 گزارش دیروز</h3>
            <?php if (!empty($yesterdayInvoicesList)): ?>
            <button class="btn btn-sm" style="background: #25D366; color: white;" onclick="sendDayReportToWhatsApp('yesterday')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                واتساپ
            </button>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <div class="report-summary">
                <div class="report-item">
                    <span class="report-label">تعداد فاکتور</span>
                    <span class="report-value"><?= formatNumber($stats['yesterday_invoices'] ?? 0) ?></span>
                </div>
                <div class="report-item">
                    <span class="report-label">تعداد بسته</span>
                    <span class="report-value"><?= formatNumber($stats['yesterday_packages'] ?? 0) ?></span>
                </div>
            </div>
            <?php if (empty($yesterdayInvoicesList)): ?>
            <p class="text-muted text-center" style="padding: 20px 0;">فاکتوری ثبت نشده</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- وظایف امروز -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">وظایف امروز - <?= jdate('l j F', time()) ?></h3>
    </div>
    <div class="card-body">
        <?php if (!empty($todayTasks)): ?>
        <div style="display: grid; gap: 16px;">
            <?php foreach ($todayTasks as $task): ?>
            <a href="visit.php?route=<?= $task['route_id'] ?>" class="card" style="padding: 20px; display: flex; align-items: center; justify-content: space-between; text-decoration: none; color: inherit;">
                <div>
                    <h4 style="margin-bottom: 8px;"><?= htmlspecialchars($task['route_name']) ?></h4>
                    <p style="color: var(--text-muted);"><?= $task['customer_count'] ?> مشتری</p>
                </div>
                <div class="btn btn-primary">
                    شروع ویزیت
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="text-center text-muted" style="padding: 60px 20px;">
            <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" style="margin-bottom: 16px; opacity: 0.5;"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
            <h4 style="margin-bottom: 8px;">وظیفه‌ای برای امروز تعریف نشده</h4>
            <p>با سوپروایزر خود هماهنگ کنید</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<style>
.reports-row {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 1.5rem;
    margin-bottom: 1.5rem;
}

.report-card .card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.report-summary {
    display: flex;
    justify-content: space-around;
    text-align: center;
}

.report-item {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.report-label {
    font-size: 0.85rem;
    color: var(--text-muted);
}

.report-value {
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--primary);
}

@media (max-width: 640px) {
    .reports-row {
        grid-template-columns: 1fr;
    }
}
</style>

<script>
// Data for WhatsApp reports
const todayInvoices = <?= json_encode($todayInvoicesList ?? []) ?>;
const yesterdayInvoices = <?= json_encode($yesterdayInvoicesList ?? []) ?>;
const visitorCode = '<?= $visitorCode ?? '' ?>';
const visitorName = '<?= $user['full_name'] ?>';

function sendDayReportToWhatsApp(day) {
    const invoices = day === 'today' ? todayInvoices : yesterdayInvoices;
    const dayLabel = day === 'today' ? 'امروز' : 'دیروز';
    
    if (!invoices || invoices.length === 0) {
        alert('فاکتوری برای ارسال وجود ندارد');
        return;
    }
    
    let totalQty = 0;
    let invoicesList = '';
    
    invoices.forEach((inv, idx) => {
        totalQty += parseInt(inv.total_qty) || 0;
        invoicesList += `\n${idx + 1}. ${inv.customer_name} - ${inv.total_qty} بسته`;
    });
    
    const visitorInfo = visitorCode ? `${visitorName} (${visitorCode})` : visitorName;
    
    const text = `*گزارش ${dayLabel}*
--------------------------------
ویزیتور: ${visitorInfo}
تعداد فاکتور: ${invoices.length}
کل بسته ها: ${totalQty}
--------------------------------
لیست سفارشات:${invoicesList}
--------------------------------
پخش برادران 3`;
    
    const encoded = encodeURIComponent(text);
    window.open(`https://wa.me/?text=${encoded}`, '_blank');
}
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
