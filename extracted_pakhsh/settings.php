<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

$auth = new Auth($pdo);
$auth->requireAuth();
$auth->requireRole(['admin', 'supervisor']);

$user = $auth->getUser();
$pageTitle = 'تنظیمات';
$currentPage = 'settings';
$isAdmin = $user['role'] === 'admin';

$message = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add_city') {
        $name = trim($_POST['name'] ?? '');
        if ($name) {
            $stmt = $pdo->prepare("INSERT INTO cities (name) VALUES (?)");
            $stmt->execute([$name]);
            $message = 'شهر اضافه شد';
        }
    } elseif ($action === 'delete_city' && $isAdmin) {
        $id = (int)$_POST['city_id'];
        $pdo->prepare("DELETE FROM regions WHERE city_id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM cities WHERE id = ?")->execute([$id]);
        $message = 'شهر حذف شد';
    } elseif ($action === 'add_region') {
        $name = trim($_POST['name'] ?? '');
        $city_id = (int)$_POST['city_id'];
        if ($name && $city_id) {
            $stmt = $pdo->prepare("INSERT INTO regions (name, city_id) VALUES (?, ?)");
            $stmt->execute([$name, $city_id]);
            $message = 'منطقه اضافه شد';
        }
    } elseif ($action === 'delete_region' && $isAdmin) {
        $id = (int)$_POST['region_id'];
        $pdo->prepare("DELETE FROM regions WHERE id = ?")->execute([$id]);
        $message = 'منطقه حذف شد';
    } elseif ($action === 'add_rule') {
        $name = trim($_POST['name'] ?? '');
        $type = $_POST['type'] ?? 'invoice';
        $points = (int)$_POST['points'];
        $condition_value = (int)($_POST['condition_value'] ?? 0);
        $description = trim($_POST['description'] ?? '');
        
        $stmt = $pdo->prepare("INSERT INTO point_rules (name, type, points, condition_value, description) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$name, $type, $points, $condition_value, $description]);
        $message = 'قانون امتیازدهی اضافه شد';
    } elseif ($action === 'delete_rule' && $isAdmin) {
        $id = (int)$_POST['rule_id'];
        $pdo->prepare("DELETE FROM point_rules WHERE id = ?")->execute([$id]);
        $message = 'قانون حذف شد';
    } elseif ($action === 'toggle_rule') {
        $id = (int)$_POST['rule_id'];
        $pdo->prepare("UPDATE point_rules SET is_active = NOT is_active WHERE id = ?")->execute([$id]);
        $message = 'وضعیت قانون تغییر کرد';
    } elseif ($action === 'save_settings' && $isAdmin) {
        foreach ($_POST['settings'] as $key => $value) {
            $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$key, $value, $value]);
        }
        $message = 'تنظیمات ذخیره شد';
    }
}

// Get data
$cities = $pdo->query("SELECT c.*, (SELECT COUNT(*) FROM regions WHERE city_id = c.id) as region_count FROM cities c ORDER BY name")->fetchAll();
$regions = $pdo->query("SELECT r.*, c.name as city_name FROM regions r JOIN cities c ON r.city_id = c.id ORDER BY c.name, r.name")->fetchAll();
$pointRules = $pdo->query("SELECT * FROM point_rules ORDER BY type, name")->fetchAll();

$settings = [];
$stmt = $pdo->query("SELECT * FROM settings");
while ($row = $stmt->fetch()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

require_once 'includes/header.php';
?>

<style>
.settings-page { max-width: 1200px; margin: 0 auto; }
.page-title { font-size: var(--font-xl); font-weight: 700; margin-bottom: var(--sp-4); }

.settings-tabs {
    display: flex; gap: var(--sp-2); margin-bottom: var(--sp-4);
    background: var(--bg-secondary); padding: var(--sp-2);
    border-radius: var(--radius-lg); border: 1px solid var(--border-color);
    overflow-x: auto;
}

.settings-tab {
    padding: var(--sp-3) var(--sp-4); background: transparent; border: none;
    cursor: pointer; font-size: var(--font-base); font-weight: 500;
    color: var(--text-secondary); border-radius: var(--radius);
    transition: var(--transition); white-space: nowrap;
    display: flex; align-items: center; gap: var(--sp-2);
}

.settings-tab:hover { background: var(--bg-tertiary); color: var(--text-primary); }
.settings-tab.active { background: var(--primary); color: white; }
.settings-tab svg { width: 18px; height: 18px; }

.settings-content { display: none; animation: fadeIn 0.3s ease; }
.settings-content.active { display: block; }

@keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }

.settings-card {
    background: var(--bg-card); border-radius: var(--radius-lg);
    border: 1px solid var(--border-color); margin-bottom: var(--sp-4); overflow: hidden;
}

.settings-card-header {
    padding: var(--sp-4); background: var(--bg-tertiary);
    border-bottom: 1px solid var(--border-color);
}

.settings-card-header h3 {
    font-size: var(--font-md); font-weight: 700; margin: 0;
    display: flex; align-items: center; gap: var(--sp-2);
}

.settings-card-body { padding: var(--sp-4); }

.settings-grid {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: var(--sp-4);
}

.form-row {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: var(--sp-3);
}

.form-group { display: flex; flex-direction: column; gap: var(--sp-1); margin-bottom: var(--sp-3); }
.form-group.full-width { grid-column: 1 / -1; }
.form-group label { font-size: var(--font-sm); font-weight: 600; color: var(--text-secondary); }

.form-control {
    padding: var(--sp-3); border: 2px solid var(--border-color);
    border-radius: var(--radius); font-size: var(--font-base);
    background: var(--bg-secondary); color: var(--text-primary); transition: var(--transition);
}

.form-control:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(79, 125, 243, 0.1); }

.inline-form { display: flex; gap: var(--sp-2); }
.inline-form .form-control { flex: 1; }

.items-list { display: flex; flex-direction: column; gap: var(--sp-2); max-height: 350px; overflow-y: auto; }

.list-item {
    display: flex; align-items: center; gap: var(--sp-3);
    padding: var(--sp-3); background: var(--bg-tertiary);
    border-radius: var(--radius); transition: var(--transition);
}

.list-item:hover { background: var(--bg-secondary); box-shadow: var(--shadow); }
.list-item-content { flex: 1; display: flex; align-items: center; gap: var(--sp-2); }
.list-item-name { font-weight: 500; }
.list-item-actions { display: flex; gap: var(--sp-1); }

.rules-table { width: 100%; border-collapse: collapse; }
.rules-table th, .rules-table td { padding: var(--sp-3); text-align: right; border-bottom: 1px solid var(--border-color); }
.rules-table th { background: var(--bg-tertiary); font-weight: 600; font-size: var(--font-sm); color: var(--text-secondary); }
.rules-table tr:hover td { background: var(--bg-tertiary); }
.rules-table .rule-name { font-weight: 600; }
.rules-table .rule-desc { font-size: var(--font-sm); color: var(--text-muted); margin-top: var(--sp-1); }

.status-toggle {
    padding: var(--sp-1) var(--sp-3); border-radius: var(--radius-full);
    border: none; font-size: var(--font-sm); font-weight: 600;
    cursor: pointer; transition: var(--transition);
}
.status-toggle.active { background: rgba(34, 201, 151, 0.15); color: var(--success); }
.status-toggle.inactive { background: var(--bg-tertiary); color: var(--text-muted); }

.danger-zone { border-color: var(--danger); }
.danger-zone .settings-card-header { background: rgba(232, 84, 84, 0.1); border-color: var(--danger); }
.danger-zone .settings-card-header h3 { color: var(--danger); }

.btn-icon-only { width: 32px; height: 32px; padding: 0; display: flex; align-items: center; justify-content: center; border-radius: var(--radius-sm); }

.settings-alert {
    padding: var(--sp-3) var(--sp-4); border-radius: var(--radius);
    margin-bottom: var(--sp-4); display: flex; align-items: center; gap: var(--sp-2);
}
.settings-alert.success { background: rgba(34, 201, 151, 0.1); color: var(--success); border: 1px solid var(--success); }
.settings-alert.error { background: rgba(232, 84, 84, 0.1); color: var(--danger); border: 1px solid var(--danger); }

.empty-state { text-align: center; padding: var(--sp-5); color: var(--text-muted); }
.empty-state svg { width: 48px; height: 48px; margin-bottom: var(--sp-3); opacity: 0.5; }

@media (max-width: 768px) {
    .settings-tabs { padding: var(--sp-1); }
    .settings-tab { padding: var(--sp-2) var(--sp-3); font-size: var(--font-sm); }
    .settings-tab span { display: none; }
    .settings-grid, .form-row { grid-template-columns: 1fr; }
    .rules-table th:nth-child(4), .rules-table td:nth-child(4) { display: none; }
}
</style>

<div class="settings-page">
    <h1 class="page-title">⚙️ تنظیمات</h1>
    
    <?php if ($message): ?>
    <div class="settings-alert success">✓ <?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    
    <?php if ($error): ?>
    <div class="settings-alert error">✗ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    
    <div class="settings-tabs">
        <button class="settings-tab active" onclick="showSettingsTab('locations', this)">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>
            </svg>
            <span>شهرها و مناطق</span>
        </button>
        <button class="settings-tab" onclick="showSettingsTab('gamification', this)">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
            </svg>
            <span>گیمیفیکیشن</span>
        </button>
        <?php if ($isAdmin): ?>
        <button class="settings-tab" onclick="showSettingsTab('system', this)">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="12" r="3"/>
                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>
            </svg>
            <span>تنظیمات سیستم</span>
        </button>
        <?php endif; ?>
    </div>
    
    <!-- Locations Tab -->
    <div class="settings-content active" id="locations">
        <div class="settings-grid">
            <div class="settings-card">
                <div class="settings-card-header"><h3>🏙️ شهرها</h3></div>
                <div class="settings-card-body">
                    <form method="POST" class="inline-form" style="margin-bottom: var(--sp-3);">
                        <input type="hidden" name="action" value="add_city">
                        <input type="text" name="name" class="form-control" placeholder="نام شهر جدید..." required>
                        <button type="submit" class="btn btn-primary">افزودن</button>
                    </form>
                    <?php if (empty($cities)): ?>
                    <div class="empty-state"><p>هنوز شهری ثبت نشده</p></div>
                    <?php else: ?>
                    <div class="items-list">
                        <?php foreach ($cities as $c): ?>
                        <div class="list-item">
                            <div class="list-item-content">
                                <span class="list-item-name"><?= htmlspecialchars($c['name']) ?></span>
                                <span class="badge badge-secondary"><?= toPersianNum($c['region_count']) ?> منطقه</span>
                            </div>
                            <?php if ($isAdmin): ?>
                            <form method="POST" style="margin: 0;">
                                <input type="hidden" name="action" value="delete_city">
                                <input type="hidden" name="city_id" value="<?= $c['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-icon-only" onclick="return confirm('شهر و مناطق آن حذف شوند؟')">×</button>
                            </form>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="settings-card">
                <div class="settings-card-header"><h3>📍 مناطق</h3></div>
                <div class="settings-card-body">
                    <form method="POST" class="inline-form" style="margin-bottom: var(--sp-3);">
                        <input type="hidden" name="action" value="add_region">
                        <select name="city_id" class="form-control" required style="max-width: 140px;">
                            <option value="">شهر...</option>
                            <?php foreach ($cities as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" name="name" class="form-control" placeholder="نام منطقه..." required>
                        <button type="submit" class="btn btn-primary">افزودن</button>
                    </form>
                    <?php if (empty($regions)): ?>
                    <div class="empty-state"><p>ابتدا شهر اضافه کنید</p></div>
                    <?php else: ?>
                    <div class="items-list">
                        <?php foreach ($regions as $r): ?>
                        <div class="list-item">
                            <div class="list-item-content">
                                <span class="badge badge-secondary" style="font-size: 0.7rem;"><?= htmlspecialchars($r['city_name']) ?></span>
                                <span class="list-item-name"><?= htmlspecialchars($r['name']) ?></span>
                            </div>
                            <?php if ($isAdmin): ?>
                            <form method="POST" style="margin: 0;">
                                <input type="hidden" name="action" value="delete_region">
                                <input type="hidden" name="region_id" value="<?= $r['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-icon-only" onclick="return confirm('حذف شود؟')">×</button>
                            </form>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Gamification Tab -->
    <div class="settings-content" id="gamification">
        <div class="settings-card">
            <div class="settings-card-header"><h3>➕ افزودن قانون جدید</h3></div>
            <div class="settings-card-body">
                <form method="POST">
                    <input type="hidden" name="action" value="add_rule">
                    <div class="form-row">
                        <div class="form-group">
                            <label>نام قانون</label>
                            <input type="text" name="name" class="form-control" placeholder="مثال: امتیاز ثبت فاکتور" required>
                        </div>
                        <div class="form-group">
                            <label>نوع</label>
                            <select name="type" class="form-control">
                                <option value="invoice">هر فاکتور</option>
                                <option value="visit">هر ویزیت</option>
                                <option value="product">کالای خاص</option>
                                <option value="daily_goal">هدف روزانه</option>
                                <option value="weekly_goal">هدف هفتگی</option>
                                <option value="bonus">جایزه ویژه</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>امتیاز</label>
                            <input type="number" name="points" class="form-control" placeholder="10" required>
                        </div>
                        <div class="form-group">
                            <label>شرط (اختیاری)</label>
                            <input type="number" name="condition_value" class="form-control" value="0">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>توضیحات</label>
                        <input type="text" name="description" class="form-control" placeholder="توضیح کوتاه...">
                    </div>
                    <button type="submit" class="btn btn-primary">افزودن قانون</button>
                </form>
            </div>
        </div>
        
        <div class="settings-card">
            <div class="settings-card-header"><h3>⭐ قوانین فعلی</h3></div>
            <div class="settings-card-body" style="padding: 0;">
                <?php if (empty($pointRules)): ?>
                <div class="empty-state"><p>هنوز قانونی تعریف نشده</p></div>
                <?php else: ?>
                <div style="overflow-x: auto;">
                    <table class="rules-table">
                        <thead>
                            <tr><th>نام</th><th>نوع</th><th>امتیاز</th><th>شرط</th><th>وضعیت</th><th>عملیات</th></tr>
                        </thead>
                        <tbody>
                            <?php 
                            $types = ['invoice'=>'فاکتور','visit'=>'ویزیت','product'=>'کالا','daily_goal'=>'روزانه','weekly_goal'=>'هفتگی','bonus'=>'جایزه'];
                            foreach ($pointRules as $r): ?>
                            <tr>
                                <td>
                                    <div class="rule-name"><?= htmlspecialchars($r['name']) ?></div>
                                    <?php if ($r['description']): ?><div class="rule-desc"><?= htmlspecialchars($r['description']) ?></div><?php endif; ?>
                                </td>
                                <td><?= $types[$r['type']] ?? $r['type'] ?></td>
                                <td><strong><?= toPersianNum($r['points']) ?></strong></td>
                                <td><?= $r['condition_value'] ? toPersianNum($r['condition_value']) : '-' ?></td>
                                <td>
                                    <form method="POST" style="margin:0;">
                                        <input type="hidden" name="action" value="toggle_rule">
                                        <input type="hidden" name="rule_id" value="<?= $r['id'] ?>">
                                        <button type="submit" class="status-toggle <?= $r['is_active'] ? 'active' : 'inactive' ?>">
                                            <?= $r['is_active'] ? '✓ فعال' : 'غیرفعال' ?>
                                        </button>
                                    </form>
                                </td>
                                <td>
                                    <?php if ($isAdmin): ?>
                                    <form method="POST" style="margin:0;">
                                        <input type="hidden" name="action" value="delete_rule">
                                        <input type="hidden" name="rule_id" value="<?= $r['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-icon-only" onclick="return confirm('حذف شود؟')">×</button>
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
    </div>
    
    <!-- System Tab -->
    <?php if ($isAdmin): ?>
    <div class="settings-content" id="system">
        <div class="settings-card">
            <div class="settings-card-header"><h3>🏢 اطلاعات شرکت</h3></div>
            <div class="settings-card-body">
                <form method="POST">
                    <input type="hidden" name="action" value="save_settings">
                    <div class="form-row">
                        <div class="form-group">
                            <label>نام شرکت</label>
                            <input type="text" name="settings[company_name]" class="form-control" value="<?= htmlspecialchars($settings['company_name'] ?? 'پخش برادران ۳') ?>">
                        </div>
                        <div class="form-group">
                            <label>تلفن</label>
                            <input type="tel" name="settings[company_phone]" class="form-control" value="<?= htmlspecialchars($settings['company_phone'] ?? '') ?>" placeholder="021-12345678">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>آدرس</label>
                        <input type="text" name="settings[company_address]" class="form-control" value="<?= htmlspecialchars($settings['company_address'] ?? '') ?>">
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>GPS پیش‌فرض ویزیتورها</label>
                            <select name="settings[default_gps]" class="form-control">
                                <option value="1" <?= ($settings['default_gps'] ?? '1') == '1' ? 'selected' : '' ?>>فعال (اجباری)</option>
                                <option value="0" <?= ($settings['default_gps'] ?? '1') == '0' ? 'selected' : '' ?>>غیرفعال (اختیاری)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>بروزرسانی رنگ مشتری (ساعت)</label>
                            <input type="number" name="settings[color_update_interval]" class="form-control" value="<?= htmlspecialchars($settings['color_update_interval'] ?? '24') ?>">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary">💾 ذخیره تنظیمات</button>
                </form>
            </div>
        </div>
        
        <div class="settings-card danger-zone">
            <div class="settings-card-header"><h3>⚠️ منطقه خطر</h3></div>
            <div class="settings-card-body">
                <p style="color: var(--text-secondary); margin-bottom: var(--sp-4);">این عملیات‌ها قابل بازگشت نیستند.</p>
                <button class="btn btn-danger" onclick="if(confirm('تمام داده‌های آزمایشی پاک شوند؟')) alert('این قابلیت فعلاً غیرفعال است')">
                    پاک کردن تمام داده‌های آزمایشی
                </button>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
function showSettingsTab(tabId, btn) {
    document.querySelectorAll('.settings-tab').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.settings-content').forEach(c => c.classList.remove('active'));
    btn.classList.add('active');
    document.getElementById(tabId).classList.add('active');
}
</script>

<?php require_once 'includes/footer.php'; ?>
