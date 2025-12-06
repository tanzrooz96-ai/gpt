<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

$auth = new Auth($pdo);
$auth->requireAuth();
$auth->requireRole(['admin', 'supervisor']);

$user = $auth->getUser();
$pageTitle = 'برنامه‌ریزی هفتگی';
$currentPage = 'schedule';

$message = '';
$error = '';

// Get visitors and routes
$visitors = $pdo->query("SELECT * FROM users WHERE role = 'visitor' AND is_active = 1 ORDER BY full_name")->fetchAll();
$routes = $pdo->query("SELECT r.*, (SELECT COUNT(*) FROM customer_routes WHERE route_id = r.id) as customer_count FROM routes r WHERE is_active = 1 ORDER BY name")->fetchAll();

// Day names in Persian
$dayNames = [
    1 => 'شنبه',
    2 => 'یکشنبه', 
    3 => 'دوشنبه',
    4 => 'سه‌شنبه',
    5 => 'چهارشنبه',
    6 => 'پنجشنبه',
    7 => 'جمعه'
];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'save_schedule') {
        $user_id = (int)$_POST['user_id'];
        $schedules = $_POST['schedule'] ?? [];
        
        // Delete existing schedules for this user
        $stmt = $pdo->prepare("DELETE FROM weekly_schedules WHERE user_id = ?");
        $stmt->execute([$user_id]);
        
        // Insert new schedules
        foreach ($schedules as $day => $route_id) {
            if ($route_id) {
                $stmt = $pdo->prepare("INSERT INTO weekly_schedules (user_id, route_id, day_of_week) VALUES (?, ?, ?)");
                $stmt->execute([$user_id, $route_id, $day]);
            }
        }
        
        $message = 'برنامه با موفقیت ذخیره شد';
        logActivity($pdo, $user['id'], 'schedule_updated', "برنامه ویزیتور #$user_id بروزرسانی شد");
    } elseif ($action === 'copy_schedule') {
        $from_user = (int)$_POST['from_user'];
        $to_user = (int)$_POST['to_user'];
        
        if ($from_user && $to_user && $from_user !== $to_user) {
            // Get source schedule
            $stmt = $pdo->prepare("SELECT * FROM weekly_schedules WHERE user_id = ?");
            $stmt->execute([$from_user]);
            $sourceSchedule = $stmt->fetchAll();
            
            // Delete target schedule
            $stmt = $pdo->prepare("DELETE FROM weekly_schedules WHERE user_id = ?");
            $stmt->execute([$to_user]);
            
            // Copy schedule
            foreach ($sourceSchedule as $s) {
                $stmt = $pdo->prepare("INSERT INTO weekly_schedules (user_id, route_id, day_of_week) VALUES (?, ?, ?)");
                $stmt->execute([$to_user, $s['route_id'], $s['day_of_week']]);
            }
            
            $message = 'برنامه کپی شد';
        }
    }
}

// Get current schedules
$schedules = [];
$stmt = $pdo->query("SELECT ws.*, u.full_name, u.color_code, r.name as route_name 
    FROM weekly_schedules ws
    JOIN users u ON ws.user_id = u.id
    JOIN routes r ON ws.route_id = r.id");
while ($row = $stmt->fetch()) {
    $schedules[$row['user_id']][$row['day_of_week']] = $row;
}

// Selected visitor for editing
$selectedVisitor = (int)($_GET['visitor'] ?? 0);
$visitorSchedule = [];
if ($selectedVisitor) {
    $stmt = $pdo->prepare("SELECT * FROM weekly_schedules WHERE user_id = ?");
    $stmt->execute([$selectedVisitor]);
    while ($row = $stmt->fetch()) {
        $visitorSchedule[$row['day_of_week']] = $row['route_id'];
    }
}

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>برنامه‌ریزی هفتگی</h1>
</div>

<?php if ($message): ?>
<div class="alert alert-success"><?= $message ?></div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert alert-danger"><?= $error ?></div>
<?php endif; ?>

<!-- Schedule Overview -->
<div class="card schedule-overview">
    <h3>نمای کلی برنامه هفتگی</h3>
    <div class="table-responsive">
        <table class="table schedule-table">
            <thead>
                <tr>
                    <th>ویزیتور</th>
                    <?php foreach ($dayNames as $day => $name): ?>
                    <th><?= $name ?></th>
                    <?php endforeach; ?>
                    <th>عملیات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($visitors as $v): ?>
                <tr>
                    <td>
                        <div class="visitor-cell">
                            <div class="visitor-dot" style="background-color: <?= htmlspecialchars($v['color_code'] ?? '#3b82f6') ?>;"></div>
                            <?= htmlspecialchars($v['full_name']) ?>
                        </div>
                    </td>
                    <?php foreach ($dayNames as $day => $name): ?>
                    <td>
                        <?php if (isset($schedules[$v['id']][$day])): ?>
                        <span class="route-chip"><?= htmlspecialchars($schedules[$v['id']][$day]['route_name']) ?></span>
                        <?php else: ?>
                        <span class="no-route">-</span>
                        <?php endif; ?>
                    </td>
                    <?php endforeach; ?>
                    <td>
                        <a href="?visitor=<?= $v['id'] ?>" class="btn btn-sm btn-primary">ویرایش</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($selectedVisitor): 
    $selectedVisitorData = null;
    foreach ($visitors as $v) {
        if ($v['id'] == $selectedVisitor) {
            $selectedVisitorData = $v;
            break;
        }
    }
?>
<!-- Edit Schedule -->
<div class="card edit-schedule">
    <h3>ویرایش برنامه: <?= htmlspecialchars($selectedVisitorData['full_name'] ?? '') ?></h3>
    <form method="POST">
        <input type="hidden" name="action" value="save_schedule">
        <input type="hidden" name="user_id" value="<?= $selectedVisitor ?>">
        
        <div class="schedule-grid">
            <?php foreach ($dayNames as $day => $name): ?>
            <div class="day-card">
                <div class="day-name"><?= $name ?></div>
                <select name="schedule[<?= $day ?>]" class="form-control">
                    <option value="">بدون مسیر</option>
                    <?php foreach ($routes as $r): ?>
                    <option value="<?= $r['id'] ?>" <?= ($visitorSchedule[$day] ?? 0) == $r['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($r['name']) ?> (<?= toPersianNum($r['customer_count']) ?> مشتری)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endforeach; ?>
        </div>
        
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">ذخیره برنامه</button>
            <a href="schedule.php" class="btn btn-secondary">انصراف</a>
        </div>
    </form>
</div>
<?php endif; ?>

<!-- Copy Schedule -->
<div class="card">
    <h3>کپی برنامه</h3>
    <form method="POST" class="copy-form">
        <input type="hidden" name="action" value="copy_schedule">
        <div class="form-row">
            <div class="form-group">
                <label>از ویزیتور</label>
                <select name="from_user" class="form-control" required>
                    <option value="">انتخاب کنید</option>
                    <?php foreach ($visitors as $v): ?>
                    <option value="<?= $v['id'] ?>"><?= htmlspecialchars($v['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>به ویزیتور</label>
                <select name="to_user" class="form-control" required>
                    <option value="">انتخاب کنید</option>
                    <?php foreach ($visitors as $v): ?>
                    <option value="<?= $v['id'] ?>"><?= htmlspecialchars($v['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="align-self: flex-end;">
                <button type="submit" class="btn btn-secondary">کپی</button>
            </div>
        </div>
    </form>
</div>

<style>
.schedule-overview {
    margin-bottom: 1.5rem;
}

.schedule-overview h3,
.edit-schedule h3,
.card > h3 {
    padding: var(--sp-4);
    margin: 0;
    border-bottom: 1px solid var(--border-color);
    font-size: 1.1rem;
    background: var(--bg-tertiary);
}

.schedule-table {
    margin: 0;
}

.schedule-table th, .schedule-table td {
    text-align: center;
    vertical-align: middle;
    padding: var(--sp-3);
    white-space: nowrap;
}

.schedule-table th:first-child, .schedule-table td:first-child {
    text-align: right;
}

.schedule-table th:last-child, .schedule-table td:last-child {
    text-align: center;
}

.visitor-cell {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.visitor-dot {
    width: 12px;
    height: 12px;
    border-radius: 50%;
    flex-shrink: 0;
}

.route-chip {
    display: inline-block;
    padding: 0.25rem 0.75rem;
    background: var(--primary-light);
    color: var(--primary);
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 500;
}

.no-route {
    color: var(--text-muted);
}

.edit-schedule {
    margin-bottom: 1.5rem;
}

.edit-schedule form {
    padding: var(--sp-4);
}

.schedule-grid {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: var(--sp-3);
    margin-bottom: var(--sp-4);
}

.day-card {
    text-align: center;
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: var(--radius);
    overflow: hidden;
}

.day-name {
    font-weight: 600;
    padding: var(--sp-3);
    background: var(--bg-tertiary);
    border-bottom: 1px solid var(--border-color);
    font-size: 0.9rem;
}

.day-card select.form-control {
    border: none;
    border-radius: 0;
    margin: 0;
    text-align: center;
}

.form-actions {
    display: flex;
    gap: var(--sp-3);
    padding-top: var(--sp-4);
    border-top: 1px solid var(--border-color);
}

.copy-form {
    padding: var(--sp-4);
}

.copy-form .form-row {
    display: flex;
    gap: var(--sp-4);
    align-items: flex-end;
}

.copy-form .form-group {
    flex: 1;
    margin: 0;
}

.copy-form .form-group label {
    display: block;
    margin-bottom: var(--sp-2);
    font-weight: 500;
}

@media (max-width: 1024px) {
    .schedule-grid {
        grid-template-columns: repeat(4, 1fr);
    }
    
    .schedule-table th, .schedule-table td {
        padding: var(--sp-2);
        font-size: 0.85rem;
    }
    
    .route-chip {
        font-size: 0.7rem;
        padding: 0.2rem 0.5rem;
    }
}

@media (max-width: 768px) {
    .schedule-grid {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .copy-form .form-row {
        flex-direction: column;
    }
    
    .table-responsive {
        overflow-x: auto;
    }
    
    .schedule-table {
        min-width: 800px;
    }
}
</style>

<?php require_once 'includes/footer.php'; ?>
