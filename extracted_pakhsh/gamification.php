<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

$auth = new Auth($pdo);
$auth->requireAuth();
$auth->requireRole(['admin', 'supervisor']);

$user = $auth->getUser();
$pageTitle = 'گیمیفیکیشن';
$currentPage = 'gamification';
$isAdmin = $user['role'] === 'admin';

$message = '';
$error = '';

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add_rule') {
        $name = trim($_POST['name'] ?? '');
        $type = $_POST['type'] ?? 'invoice';
        $points = (int)$_POST['points'];
        $condition = (int)($_POST['condition_value'] ?? 0);
        $desc = trim($_POST['description'] ?? '');
        
        if ($name && $points > 0) {
            $stmt = $pdo->prepare("INSERT INTO point_rules (name, type, points, condition_value, description) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$name, $type, $points, $condition ?: null, $desc]);
            $message = 'قانون جدید اضافه شد';
        } else {
            $error = 'لطفاً نام و امتیاز را وارد کنید';
        }
    } elseif ($action === 'edit_rule') {
        $id = (int)$_POST['rule_id'];
        $name = trim($_POST['name'] ?? '');
        $points = (int)$_POST['points'];
        $condition = (int)($_POST['condition_value'] ?? 0);
        $desc = trim($_POST['description'] ?? '');
        
        $stmt = $pdo->prepare("UPDATE point_rules SET name = ?, points = ?, condition_value = ?, description = ? WHERE id = ?");
        $stmt->execute([$name, $points, $condition ?: null, $desc, $id]);
        $message = 'قانون بروزرسانی شد';
    } elseif ($action === 'toggle_rule') {
        $id = (int)$_POST['rule_id'];
        $pdo->prepare("UPDATE point_rules SET is_active = NOT is_active WHERE id = ?")->execute([$id]);
        $message = 'وضعیت تغییر کرد';
    } elseif ($action === 'delete_rule' && $isAdmin) {
        $id = (int)$_POST['rule_id'];
        $pdo->prepare("DELETE FROM point_rules WHERE id = ?")->execute([$id]);
        $message = 'قانون حذف شد';
    } elseif ($action === 'add_reward') {
        $title = trim($_POST['title'] ?? '');
        $points_required = (int)$_POST['points_required'];
        $description = trim($_POST['description'] ?? '');
        $stock = !empty($_POST['stock']) ? (int)$_POST['stock'] : null;
        
        $image = null;
        if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
            $ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
            $filename = uniqid('reward_') . '.' . $ext;
            move_uploaded_file($_FILES['image']['tmp_name'], 'assets/uploads/rewards/' . $filename);
            $image = $filename;
        }
        
        $stmt = $pdo->prepare("INSERT INTO reward_shop (title, description, image, points_required, stock) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$title, $description, $image, $points_required, $stock]);
        $message = 'جایزه جدید اضافه شد';
    } elseif ($action === 'delete_reward' && $isAdmin) {
        $id = (int)$_POST['reward_id'];
        $pdo->prepare("DELETE FROM reward_shop WHERE id = ?")->execute([$id]);
        $message = 'جایزه حذف شد';
    }
}

// Get data
$rules = $pdo->query("SELECT * FROM point_rules ORDER BY type, name")->fetchAll();
$rewards = $pdo->query("SELECT * FROM reward_shop ORDER BY points_required")->fetchAll();

// Stats
$totalPoints = $pdo->query("SELECT SUM(total_points) as total FROM users WHERE role = 'visitor'")->fetch()['total'] ?? 0;
$totalEarned = $pdo->query("SELECT SUM(points) as total FROM point_history WHERE type = 'earned'")->fetch()['total'] ?? 0;
$totalSpent = $pdo->query("SELECT SUM(points) as total FROM point_history WHERE type = 'spent'")->fetch()['total'] ?? 0;
$purchaseCount = $pdo->query("SELECT COUNT(*) as count FROM reward_purchases")->fetch()['count'] ?? 0;

$typeLabels = [
    'invoice' => 'هر فاکتور',
    'product' => 'کالای خاص',
    'daily_goal' => 'هدف روزانه',
    'weekly_goal' => 'هدف هفتگی',
    'bonus' => 'جایزه ویژه'
];

require_once 'includes/header.php';
?>

<?php if ($message): ?>
<div class="alert alert-success"><?= $message ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-danger"><?= $error ?></div>
<?php endif; ?>

<!-- Stats -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon" style="background: var(--primary);">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= toPersianNum(number_format($totalPoints)) ?></div>
            <div class="stat-label">مجموع امتیازات فعلی</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background: var(--success);">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2"><line x1="12" y1="19" x2="12" y2="5"/><polyline points="5 12 12 5 19 12"/></svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= toPersianNum(number_format($totalEarned)) ?></div>
            <div class="stat-label">کل امتیازات توزیع شده</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background: var(--warning);">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= toPersianNum(number_format($totalSpent)) ?></div>
            <div class="stat-label">امتیازات خرج شده</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background: var(--danger);">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= toPersianNum($purchaseCount) ?></div>
            <div class="stat-label">تعداد خریدهای جایزه</div>
        </div>
    </div>
</div>

<!-- Tabs -->
<div class="tabs">
    <button class="tab active" onclick="showTab('rules')">قوانین امتیازدهی</button>
    <button class="tab" onclick="showTab('rewards')">جوایز فروشگاه</button>
</div>

<!-- Rules Tab -->
<div id="rules-tab" class="tab-content active">
    <div class="card">
        <div class="card-header">
            <h3>افزودن قانون جدید</h3>
        </div>
        <form method="POST" class="form-grid">
            <input type="hidden" name="action" value="add_rule">
            <div class="form-group">
                <label>نام قانون *</label>
                <input type="text" name="name" class="form-control" required placeholder="مثال: امتیاز هر فاکتور">
            </div>
            <div class="form-group">
                <label>نوع</label>
                <select name="type" class="form-control">
                    <?php foreach ($typeLabels as $k => $v): ?>
                    <option value="<?= $k ?>"><?= $v ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>امتیاز *</label>
                <input type="number" name="points" class="form-control" required min="1" placeholder="مثال: 10">
            </div>
            <div class="form-group">
                <label>شرط (اختیاری)</label>
                <input type="number" name="condition_value" class="form-control" placeholder="مثال: ۵ فاکتور در روز">
            </div>
            <div class="form-group full-width">
                <label>توضیحات</label>
                <input type="text" name="description" class="form-control" placeholder="توضیح کوتاه درباره این قانون">
            </div>
            <div class="form-group full-width">
                <button type="submit" class="btn btn-primary">افزودن قانون</button>
            </div>
        </form>
    </div>
    
    <div class="card">
        <div class="card-header">
            <h3>قوانین موجود</h3>
        </div>
        <?php if (empty($rules)): ?>
        <div class="empty-state">
            <p>هنوز قانونی تعریف نشده است</p>
        </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>نام قانون</th>
                        <th>نوع</th>
                        <th>امتیاز</th>
                        <th>شرط</th>
                        <th>وضعیت</th>
                        <th>عملیات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rules as $r): ?>
                    <tr class="<?= $r['is_active'] ? '' : 'opacity-50' ?>">
                        <td>
                            <strong><?= htmlspecialchars($r['name']) ?></strong>
                            <?php if ($r['description']): ?>
                            <br><small class="text-muted"><?= htmlspecialchars($r['description']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge-secondary"><?= $typeLabels[$r['type']] ?? $r['type'] ?></span>
                        </td>
                        <td><strong><?= toPersianNum($r['points']) ?></strong></td>
                        <td><?= $r['condition_value'] ? toPersianNum($r['condition_value']) : '-' ?></td>
                        <td>
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="action" value="toggle_rule">
                                <input type="hidden" name="rule_id" value="<?= $r['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-<?= $r['is_active'] ? 'success' : 'secondary' ?>">
                                    <?= $r['is_active'] ? 'فعال' : 'غیرفعال' ?>
                                </button>
                            </form>
                        </td>
                        <td>
                            <?php if ($isAdmin): ?>
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="action" value="delete_rule">
                                <input type="hidden" name="rule_id" value="<?= $r['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('حذف شود؟')">حذف</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Rewards Tab -->
<div id="rewards-tab" class="tab-content">
    <div class="card">
        <div class="card-header">
            <h3>افزودن جایزه جدید</h3>
        </div>
        <form method="POST" enctype="multipart/form-data" class="form-grid">
            <input type="hidden" name="action" value="add_reward">
            <div class="form-group">
                <label>عنوان جایزه *</label>
                <input type="text" name="title" class="form-control" required>
            </div>
            <div class="form-group">
                <label>امتیاز مورد نیاز *</label>
                <input type="number" name="points_required" class="form-control" required min="1">
            </div>
            <div class="form-group">
                <label>موجودی (خالی = نامحدود)</label>
                <input type="number" name="stock" class="form-control" min="0">
            </div>
            <div class="form-group">
                <label>تصویر</label>
                <input type="file" name="image" class="form-control" accept="image/*">
            </div>
            <div class="form-group full-width">
                <label>توضیحات</label>
                <textarea name="description" class="form-control" rows="2"></textarea>
            </div>
            <div class="form-group full-width">
                <button type="submit" class="btn btn-primary">افزودن جایزه</button>
            </div>
        </form>
    </div>
    
    <div class="card">
        <div class="card-header">
            <h3>جوایز موجود</h3>
        </div>
        <?php if (empty($rewards)): ?>
        <div class="empty-state">
            <p>هنوز جایزه‌ای تعریف نشده است</p>
        </div>
        <?php else: ?>
        <div class="rewards-grid">
            <?php foreach ($rewards as $reward): ?>
            <div class="reward-card">
                <?php if ($reward['image']): ?>
                <img src="assets/uploads/rewards/<?= $reward['image'] ?>" alt="" class="reward-image">
                <?php else: ?>
                <div class="reward-image placeholder">🎁</div>
                <?php endif; ?>
                <div class="reward-info">
                    <h4><?= htmlspecialchars($reward['title']) ?></h4>
                    <p><?= htmlspecialchars($reward['description'] ?: 'بدون توضیحات') ?></p>
                    <div class="reward-meta">
                        <span class="points-badge"><?= toPersianNum($reward['points_required']) ?> امتیاز</span>
                        <span class="stock-badge">
                            <?= $reward['stock'] === null ? 'نامحدود' : toPersianNum($reward['stock']) . ' عدد' ?>
                        </span>
                    </div>
                </div>
                <?php if ($isAdmin): ?>
                <form method="POST" class="reward-actions">
                    <input type="hidden" name="action" value="delete_reward">
                    <input type="hidden" name="reward_id" value="<?= $reward['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('حذف شود؟')">حذف</button>
                </form>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
function showTab(tab) {
    document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
    
    event.target.classList.add('active');
    document.getElementById(tab + '-tab').classList.add('active');
}
</script>

<style>
.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 1rem;
    margin-bottom: 1.5rem;
}

.stat-card {
    background: var(--bg-secondary);
    border-radius: var(--radius-lg);
    padding: 1.25rem;
    display: flex;
    align-items: center;
    gap: 1rem;
    border: 1px solid var(--border-color);
}

.stat-icon {
    width: 48px;
    height: 48px;
    border-radius: var(--radius);
    display: flex;
    align-items: center;
    justify-content: center;
}

.stat-value {
    font-size: 1.5rem;
    font-weight: 700;
}

.stat-label {
    font-size: 0.875rem;
    color: var(--text-secondary);
}

.tabs {
    display: flex;
    gap: 0.5rem;
    margin-bottom: 1.5rem;
    border-bottom: 2px solid var(--border-color);
    padding-bottom: 0.5rem;
}

.tab {
    padding: 0.75rem 1.5rem;
    border: none;
    background: none;
    cursor: pointer;
    font-size: 1rem;
    color: var(--text-secondary);
    border-radius: var(--radius) var(--radius) 0 0;
    transition: var(--transition);
}

.tab:hover {
    color: var(--text-primary);
    background: var(--bg-tertiary);
}

.tab.active {
    color: var(--primary);
    border-bottom: 2px solid var(--primary);
    margin-bottom: -2px;
}

.tab-content {
    display: none;
}

.tab-content.active {
    display: block;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 1rem;
    padding: 1rem;
}

.form-group.full-width {
    grid-column: span 2;
}

.rewards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
    gap: 1rem;
    padding: 1rem;
}

.reward-card {
    background: var(--bg-tertiary);
    border-radius: var(--radius-lg);
    overflow: hidden;
}

.reward-image {
    width: 100%;
    height: 150px;
    object-fit: cover;
}

.reward-image.placeholder {
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 4rem;
    background: var(--bg-secondary);
}

.reward-info {
    padding: 1rem;
}

.reward-info h4 {
    margin: 0 0 0.5rem;
}

.reward-info p {
    font-size: 0.875rem;
    color: var(--text-secondary);
    margin: 0 0 0.75rem;
}

.reward-meta {
    display: flex;
    gap: 0.5rem;
}

.points-badge {
    background: var(--primary);
    color: white;
    padding: 0.25rem 0.5rem;
    border-radius: var(--radius);
    font-size: 0.75rem;
}

.stock-badge {
    background: var(--bg-secondary);
    padding: 0.25rem 0.5rem;
    border-radius: var(--radius);
    font-size: 0.75rem;
}

.reward-actions {
    padding: 0.75rem 1rem;
    border-top: 1px solid var(--border-color);
}

.opacity-50 {
    opacity: 0.5;
}

.empty-state {
    text-align: center;
    padding: 3rem;
    color: var(--text-secondary);
}

@media (max-width: 768px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .form-grid {
        grid-template-columns: 1fr;
    }
    
    .form-group.full-width {
        grid-column: span 1;
    }
}
</style>

<?php require_once 'includes/footer.php'; ?>
