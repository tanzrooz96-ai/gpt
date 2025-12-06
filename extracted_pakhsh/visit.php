<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/jalali.php';

$auth = new Auth($pdo);
$auth->requireAuth();

$user = $auth->getUser();

// فقط ویزیتورها می‌توانند ویزیت ثبت کنند
if ($user['role'] !== 'visitor') {
    header('Location: dashboard.php');
    exit;
}

$pageTitle = 'ویزیت مشتریان';
$currentPage = 'tasks';

$message = '';
$error = '';

// Get today's schedule for this visitor
$todayPersianDay = getPersianDayNumber();
$todayJalali = todayJalali('Y/m/d');
$todayDayName = persianDayOfWeek(); // استفاده بدون پارامتر برای امروز

$stmt = $pdo->prepare("SELECT ws.*, r.name as route_name, r.id as route_id
    FROM weekly_schedules ws
    JOIN routes r ON ws.route_id = r.id
    WHERE ws.user_id = ? AND ws.day_of_week = ?");
$stmt->execute([$user['id'], $todayPersianDay]);
$schedule = $stmt->fetch();

// Get customers for today's route
$customers = [];
$visitedToday = [];

if ($schedule) {
    // Get route customers
    $stmt = $pdo->prepare("SELECT c.*, cr.sort_order
        FROM customers c
        JOIN customer_routes cr ON c.id = cr.customer_id
        WHERE cr.route_id = ? AND c.is_active = 1
        ORDER BY cr.sort_order");
    $stmt->execute([$schedule['route_id']]);
    $customers = $stmt->fetchAll();
    
    // Get today's visits
    $stmt = $pdo->prepare("SELECT customer_id FROM visits WHERE user_id = ? AND visit_date_only = CURDATE()");
    $stmt->execute([$user['id']]);
    $visitedToday = $stmt->fetchAll(PDO::FETCH_COLUMN);
}

// Handle visit submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'record_visit') {
        $customer_id = (int)$_POST['customer_id'];
        $visit_type = $_POST['visit_type'] ?? 'in_person';
        $result = $_POST['result'] ?? 'no_order';
        $no_order_reason = $_POST['no_order_reason'] ?? null;
        $notes = trim($_POST['notes'] ?? '');
        
        // GPS disabled - set to null
        $latitude = null;
        $longitude = null;
        
        try {
            $pdo->beginTransaction();
            
            // بررسی ویزیت تکراری با قفل (جلوگیری از ثبت همزمان)
            $stmt = $pdo->prepare("SELECT id FROM visits WHERE user_id = ? AND customer_id = ? AND visit_date_only = CURDATE() FOR UPDATE");
            $stmt->execute([$user['id'], $customer_id]);
            
            if ($stmt->fetch()) {
                $pdo->rollBack();
                $error = 'این مشتری قبلاً امروز ویزیت شده است';
            } else {
                $stmt = $pdo->prepare("INSERT INTO visits (user_id, customer_id, visit_type, result, no_order_reason, notes, latitude, longitude, visit_date_only) VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURDATE())");
                
                if ($stmt->execute([$user['id'], $customer_id, $visit_type, $result, $no_order_reason, $notes, $latitude, $longitude])) {
                    $visitId = $pdo->lastInsertId();
                    
                    // Update customer last visit and color
                    $color = $result === 'ordered' ? 'green' : 'orange';
                    $stmt = $pdo->prepare("UPDATE customers SET last_visit = NOW(), color_status = ? WHERE id = ?");
                    $stmt->execute([$color, $customer_id]);
                    
                    // Update visitor stats
                    $stmt = $pdo->prepare("UPDATE users SET visit_count = visit_count + 1 WHERE id = ?");
                    $stmt->execute([$user['id']]);
                    
                    $pdo->commit();
                    
                    logActivity($pdo, $user['id'], 'visit_recorded', "ویزیت مشتری #$customer_id ثبت شد");
                    
                    if ($result === 'ordered') {
                        // Redirect to invoice page
                        header("Location: new-invoice.php?customer_id=$customer_id&visit_id=$visitId");
                        exit;
                    } else {
                        $message = 'ویزیت با موفقیت ثبت شد';
                        $visitedToday[] = $customer_id;
                    }
                } else {
                    $pdo->rollBack();
                    $error = 'خطا در ثبت ویزیت';
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = 'خطا در ثبت ویزیت. لطفاً دوباره تلاش کنید.';
            error_log("Visit Error: " . $e->getMessage());
        }
        
    } elseif ($action === 'reset_visit') {
        $customer_id = (int)$_POST['customer_id'];
        
        // Delete today's visit for this customer
        $stmt = $pdo->prepare("DELETE FROM visits WHERE user_id = ? AND customer_id = ? AND visit_date_only = CURDATE()");
        if ($stmt->execute([$user['id'], $customer_id])) {
            $message = 'ویزیت ریست شد';
            $visitedToday = array_diff($visitedToday, [$customer_id]);
        }
    }
}

// Get visit stats
$stmt = $pdo->prepare("SELECT 
    COUNT(*) as total_visits,
    SUM(CASE WHEN result = 'ordered' THEN 1 ELSE 0 END) as orders
    FROM visits WHERE user_id = ? AND visit_date_only = CURDATE()");
$stmt->execute([$user['id']]);
$todayStats = $stmt->fetch();

// Color map for customers
$colorMap = [
    'white' => '#94a3b8',
    'green' => '#22c55e', 
    'yellow' => '#eab308',
    'orange' => '#f97316',
    'red' => '#ef4444',
    'purple' => '#a855f7'
];

require_once 'includes/header.php';
?>

<div class="mobile-only-message">
    <h3>📱 این صفحه برای موبایل طراحی شده</h3>
</div>

<div class="visit-page">
    <!-- Page Header -->
    <div class="page-header-visit">
        <div class="today-info">
            <div class="today-date">
                <span class="day-name"><?= $todayDayName ?></span>
                <span class="date"><?= toPersianNum($todayJalali) ?></span>
            </div>
            <?php if ($schedule): ?>
            <div class="route-badge"><?= htmlspecialchars($schedule['route_name']) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($message): ?>
    <div class="alert alert-success"><?= $message ?></div>
    <?php endif; ?>
    
    <?php if ($error): ?>
    <div class="alert alert-danger"><?= $error ?></div>
    <?php endif; ?>

    <?php if (!$schedule): ?>
    <!-- No Schedule -->
    <div class="empty-state">
        <div class="empty-icon">📅</div>
        <h3>برنامه‌ای برای امروز ندارید</h3>
        <p>با سوپروایزر خود هماهنگ کنید</p>
    </div>
    <?php else: ?>
    
    <!-- Progress Card -->
    <div class="progress-card">
        <div class="progress-header">
            <span>پیشرفت امروز</span>
            <span class="progress-count">
                <?= toPersianNum(count($visitedToday)) ?> از <?= toPersianNum(count($customers)) ?>
            </span>
        </div>
        <div class="progress-bar-bg">
            <?php $percent = count($customers) > 0 ? (count($visitedToday) / count($customers)) * 100 : 0; ?>
            <div class="progress-bar-fill" style="width: <?= $percent ?>%"></div>
        </div>
        <div class="progress-stats">
            <div class="stat">
                <span class="stat-value"><?= toPersianNum($todayStats['total_visits'] ?? 0) ?></span>
                <span class="stat-label">ویزیت</span>
            </div>
            <div class="stat">
                <span class="stat-value success"><?= toPersianNum($todayStats['orders'] ?? 0) ?></span>
                <span class="stat-label">سفارش</span>
            </div>
            <div class="stat">
                <span class="stat-value"><?= toPersianNum(count($customers) - count($visitedToday)) ?></span>
                <span class="stat-label">باقیمانده</span>
            </div>
        </div>
    </div>

    <!-- Customers List -->
    <div class="customers-list">
        <?php foreach ($customers as $i => $c): 
            $isVisited = in_array($c['id'], $visitedToday);
            $colorStatus = $c['color_status'] ?: 'white';
            $colorCode = $colorMap[$colorStatus] ?? $colorMap['white'];
        ?>
        <div class="customer-card <?= $isVisited ? 'visited' : '' ?>">
            <div class="customer-color" style="background-color: <?= $colorCode ?>;"></div>
            
            <div class="customer-body">
                <div class="customer-top">
                    <div class="customer-num"><?= toPersianNum($i + 1) ?></div>
                    <div class="customer-info">
                        <h4><?= htmlspecialchars($c['name']) ?></h4>
                        <?php if ($c['phone']): ?>
                        <a href="tel:<?= $c['phone'] ?>" class="customer-phone"><?= $c['phone'] ?></a>
                        <?php else: ?>
                        <span class="customer-phone muted">بدون تلفن</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($isVisited): ?>
                    <div class="visited-mark">✓</div>
                    <?php endif; ?>
                </div>
                
                <?php if ($c['address']): ?>
                <p class="customer-addr"><?= htmlspecialchars(mb_strlen($c['address']) > 60 ? mb_substr($c['address'], 0, 60) . '...' : $c['address']) ?></p>
                <?php endif; ?>
                
                <div class="customer-meta">
                    <span class="color-label" style="background-color: <?= $colorCode ?>;">
                        <?php
                        $colorLabels = [
                            'white' => 'جدید',
                            'green' => 'فعال',
                            'yellow' => 'کم‌خرید',
                            'orange' => 'سرد',
                            'red' => 'خطر',
                            'purple' => 'VIP'
                        ];
                        echo $colorLabels[$colorStatus] ?? 'جدید';
                        ?>
                    </span>
                    <?php if ($c['last_order']): ?>
                    <span class="last-order">آخرین خرید: <?= toPersianNum(jdate('m/d', strtotime($c['last_order']))) ?></span>
                    <?php endif; ?>
                </div>
                
                <div class="customer-actions">
                    <?php if ($isVisited): ?>
                    <form method="POST" style="flex:1;">
                        <input type="hidden" name="action" value="reset_visit">
                        <input type="hidden" name="customer_id" value="<?= $c['id'] ?>">
                        <button type="submit" class="btn btn-outline btn-block" onclick="return confirm('ریست کردن ویزیت؟')">
                            ↻ ریست
                        </button>
                    </form>
                    <?php else: ?>
                    <button class="btn btn-primary btn-block" onclick="openVisitModal(<?= $c['id'] ?>, '<?= htmlspecialchars(addslashes($c['name'])) ?>')">
                        ثبت ویزیت
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<!-- Visit Modal -->
<div class="modal-overlay" id="visitModal" onclick="closeVisitModal()">
    <div class="modal-sheet" onclick="event.stopPropagation()">
        <div class="modal-handle"></div>
        
        <div class="modal-header">
            <h3 id="modal_customer_name"></h3>
            <button class="modal-close-btn" onclick="closeVisitModal()">×</button>
        </div>
        
        <form method="POST" id="visitForm">
            <input type="hidden" name="action" value="record_visit">
            <input type="hidden" name="customer_id" id="modal_customer_id">
            
            <div class="modal-body">
                <!-- Visit Type -->
                <div class="form-section">
                    <label class="form-label">نوع ویزیت</label>
                    <div class="btn-group-toggle">
                        <label class="toggle-btn active">
                            <input type="radio" name="visit_type" value="in_person" checked>
                            <span>👤 حضوری</span>
                        </label>
                        <label class="toggle-btn">
                            <input type="radio" name="visit_type" value="phone">
                            <span>📞 تلفنی</span>
                        </label>
                    </div>
                </div>
                
                <!-- Result -->
                <div class="form-section">
                    <label class="form-label">نتیجه ویزیت</label>
                    <div class="result-options">
                        <label class="result-option success">
                            <input type="radio" name="result" value="ordered" onchange="toggleReason()">
                            <div class="result-content">
                                <span class="result-icon">✓</span>
                                <span>سفارش داد</span>
                            </div>
                        </label>
                        <label class="result-option danger">
                            <input type="radio" name="result" value="no_order" checked onchange="toggleReason()">
                            <div class="result-content">
                                <span class="result-icon">✕</span>
                                <span>سفارش نداد</span>
                            </div>
                        </label>
                    </div>
                </div>
                
                <!-- Reason -->
                <div class="form-section" id="reasonSection">
                    <label class="form-label">دلیل عدم سفارش</label>
                    <select name="no_order_reason" class="form-select">
                        <option value="has_stock">موجودی دارد</option>
                        <option value="closed">بسته بود</option>
                        <option value="no_answer">جواب نداد</option>
                        <option value="later">بعداً میخرد</option>
                        <option value="not_now">فعلاً نمیخواد</option>
                        <option value="other">سایر</option>
                    </select>
                </div>
                
                <!-- Notes -->
                <div class="form-section">
                    <label class="form-label">یادداشت (اختیاری)</label>
                    <textarea name="notes" class="form-textarea" rows="2" placeholder="توضیحات..."></textarea>
                </div>
            </div>
            
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeVisitModal()">انصراف</button>
                <button type="submit" class="btn btn-primary">ثبت ویزیت</button>
            </div>
        </form>
    </div>
</div>

<script>
let isSubmitting = false;

function openVisitModal(customerId, customerName) {
    document.getElementById('modal_customer_id').value = customerId;
    document.getElementById('modal_customer_name').textContent = customerName;
    document.getElementById('visitForm').reset();
    document.querySelector('input[name="result"][value="no_order"]').checked = true;
    toggleReason();
    document.getElementById('visitModal').classList.add('active');
    document.body.style.overflow = 'hidden';
    isSubmitting = false;
}

function closeVisitModal() {
    document.getElementById('visitModal').classList.remove('active');
    document.body.style.overflow = '';
}

function toggleReason() {
    const result = document.querySelector('input[name="result"]:checked').value;
    document.getElementById('reasonSection').style.display = result === 'no_order' ? 'block' : 'none';
}

// Prevent double submission
document.getElementById('visitForm').addEventListener('submit', function(e) {
    if (isSubmitting) {
        e.preventDefault();
        return false;
    }
    isSubmitting = true;
    const btn = this.querySelector('button[type="submit"]');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner"></span> در حال ثبت...';
});

// Toggle buttons
document.querySelectorAll('.btn-group-toggle .toggle-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        this.closest('.btn-group-toggle').querySelectorAll('.toggle-btn').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
    });
});
</script>

<style>
/* Spinner */
.spinner {
    display: inline-block;
    width: 16px;
    height: 16px;
    border: 2px solid currentColor;
    border-top-color: transparent;
    border-radius: 50%;
    animation: spin 0.8s linear infinite;
    margin-left: 8px;
    vertical-align: middle;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

/* Visit Page Styles */
.visit-page {
    padding: var(--sp-3);
    padding-bottom: 100px;
}

.page-header-visit {
    margin-bottom: var(--sp-4);
}

.today-info {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.today-date {
    display: flex;
    flex-direction: column;
}

.today-date .day-name {
    font-size: var(--font-lg);
    font-weight: 700;
}

.today-date .date {
    font-size: var(--font-sm);
    color: var(--text-secondary);
}

.route-badge {
    background: var(--primary);
    color: white;
    padding: var(--sp-1) var(--sp-3);
    border-radius: var(--radius-full);
    font-size: var(--font-sm);
    font-weight: 600;
}

/* Progress Card */
.progress-card {
    background: var(--bg-secondary);
    border-radius: var(--radius-lg);
    padding: var(--sp-4);
    margin-bottom: var(--sp-4);
    box-shadow: var(--shadow);
}

.progress-header {
    display: flex;
    justify-content: space-between;
    margin-bottom: var(--sp-3);
    font-weight: 600;
}

.progress-count {
    color: var(--primary);
}

.progress-bar-bg {
    height: 8px;
    background: var(--bg-tertiary);
    border-radius: var(--radius-full);
    overflow: hidden;
    margin-bottom: var(--sp-3);
}

.progress-bar-fill {
    height: 100%;
    background: linear-gradient(90deg, var(--primary), var(--success));
    border-radius: var(--radius-full);
    transition: width 0.5s ease;
}

.progress-stats {
    display: flex;
    justify-content: space-around;
    text-align: center;
}

.progress-stats .stat-value {
    font-size: var(--font-xl);
    font-weight: 700;
    display: block;
}

.progress-stats .stat-value.success {
    color: var(--success);
}

.progress-stats .stat-label {
    font-size: var(--font-xs);
    color: var(--text-muted);
}

/* Customer Cards */
.customers-list {
    display: flex;
    flex-direction: column;
    gap: var(--sp-3);
}

.customer-card {
    background: var(--bg-secondary);
    border-radius: var(--radius);
    overflow: hidden;
    box-shadow: var(--shadow);
    display: flex;
    transition: var(--transition);
}

.customer-card.visited {
    opacity: 0.7;
}

.customer-color {
    width: 6px;
    flex-shrink: 0;
}

.customer-body {
    flex: 1;
    padding: var(--sp-3);
}

.customer-top {
    display: flex;
    align-items: center;
    gap: var(--sp-3);
    margin-bottom: var(--sp-2);
}

.customer-num {
    width: 28px;
    height: 28px;
    background: var(--bg-tertiary);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: var(--font-sm);
    flex-shrink: 0;
}

.customer-info {
    flex: 1;
    min-width: 0;
}

.customer-info h4 {
    margin: 0;
    font-size: var(--font-base);
    font-weight: 600;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.customer-phone {
    font-size: var(--font-sm);
    color: var(--primary);
    text-decoration: none;
}

.customer-phone.muted {
    color: var(--text-muted);
}

.visited-mark {
    width: 28px;
    height: 28px;
    background: var(--success);
    color: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
}

.customer-addr {
    font-size: var(--font-sm);
    color: var(--text-secondary);
    margin: 0 0 var(--sp-2);
}

.customer-meta {
    display: flex;
    align-items: center;
    gap: var(--sp-2);
    margin-bottom: var(--sp-3);
    flex-wrap: wrap;
}

.color-label {
    font-size: var(--font-xs);
    color: white;
    padding: 2px 8px;
    border-radius: var(--radius-full);
}

.last-order {
    font-size: var(--font-xs);
    color: var(--text-muted);
}

.customer-actions {
    display: flex;
    gap: var(--sp-2);
}

.btn-outline {
    background: transparent;
    border: 1px solid var(--border-color);
    color: var(--text-primary);
}

/* Modal Sheet */
.modal-overlay {
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.5);
    z-index: 1000;
    display: flex;
    align-items: flex-end;
    justify-content: center;
    opacity: 0;
    visibility: hidden;
    transition: var(--transition);
}

.modal-overlay.active {
    opacity: 1;
    visibility: visible;
}

.modal-sheet {
    background: var(--bg-secondary);
    width: 100%;
    max-width: 500px;
    max-height: 90vh;
    border-radius: var(--radius-xl) var(--radius-xl) 0 0;
    transform: translateY(100%);
    transition: transform 0.3s ease;
    display: flex;
    flex-direction: column;
}

.modal-overlay.active .modal-sheet {
    transform: translateY(0);
}

.modal-handle {
    width: 40px;
    height: 4px;
    background: var(--border-color);
    border-radius: 2px;
    margin: var(--sp-2) auto;
}

.modal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: var(--sp-3) var(--sp-4);
    border-bottom: 1px solid var(--border-color);
}

.modal-header h3 {
    margin: 0;
    font-size: var(--font-md);
}

.modal-close-btn {
    width: 32px;
    height: 32px;
    border: none;
    background: var(--bg-tertiary);
    border-radius: 50%;
    font-size: 20px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
}

.modal-body {
    padding: var(--sp-4);
    overflow-y: auto;
    flex: 1;
}

.modal-footer {
    padding: var(--sp-3) var(--sp-4);
    border-top: 1px solid var(--border-color);
    display: flex;
    gap: var(--sp-3);
}

.modal-footer .btn {
    flex: 1;
}

/* Form Sections */
.form-section {
    margin-bottom: var(--sp-4);
}

.form-label {
    display: block;
    font-weight: 600;
    margin-bottom: var(--sp-2);
    font-size: var(--font-sm);
}

.btn-group-toggle {
    display: flex;
    gap: var(--sp-2);
}

.toggle-btn {
    flex: 1;
    padding: var(--sp-3);
    background: var(--bg-tertiary);
    border: 2px solid transparent;
    border-radius: var(--radius);
    text-align: center;
    cursor: pointer;
    transition: var(--transition);
}

.toggle-btn input {
    display: none;
}

.toggle-btn.active {
    background: rgba(59, 130, 246, 0.1);
    border-color: var(--primary);
    color: var(--primary);
}

.result-options {
    display: flex;
    gap: var(--sp-3);
}

.result-option {
    flex: 1;
    cursor: pointer;
}

.result-option input {
    display: none;
}

.result-content {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: var(--sp-2);
    padding: var(--sp-4);
    background: var(--bg-tertiary);
    border: 2px solid transparent;
    border-radius: var(--radius);
    transition: var(--transition);
}

.result-icon {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    font-weight: 700;
}

.result-option.success .result-icon {
    background: rgba(34, 197, 94, 0.2);
    color: var(--success);
}

.result-option.danger .result-icon {
    background: rgba(239, 68, 68, 0.2);
    color: var(--danger);
}

.result-option.success input:checked + .result-content {
    background: rgba(34, 197, 94, 0.1);
    border-color: var(--success);
}

.result-option.danger input:checked + .result-content {
    background: rgba(239, 68, 68, 0.1);
    border-color: var(--danger);
}

.form-select,
.form-textarea {
    width: 100%;
    padding: var(--sp-3);
    border: 1px solid var(--border-color);
    border-radius: var(--radius);
    background: var(--bg-primary);
    font-family: inherit;
    font-size: var(--font-base);
    color: var(--text-primary);
}

.form-select:focus,
.form-textarea:focus {
    outline: none;
    border-color: var(--primary);
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: var(--sp-7) var(--sp-4);
}

.empty-icon {
    font-size: 64px;
    margin-bottom: var(--sp-4);
}

.empty-state h3 {
    margin: 0 0 var(--sp-2);
}

.empty-state p {
    color: var(--text-secondary);
    margin: 0;
}

/* Alerts */
.alert {
    padding: var(--sp-3);
    border-radius: var(--radius);
    margin-bottom: var(--sp-3);
}

.alert-success {
    background: rgba(34, 197, 94, 0.1);
    border: 1px solid var(--success);
    color: var(--success);
}

.alert-danger {
    background: rgba(239, 68, 68, 0.1);
    border: 1px solid var(--danger);
    color: var(--danger);
}

/* Button Block */
.btn-block {
    width: 100%;
}
</style>

<?php require_once 'includes/footer.php'; ?>
