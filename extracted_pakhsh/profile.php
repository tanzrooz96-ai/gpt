<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/jalali.php';

$auth = new Auth($pdo);
$auth->requireAuth();

$user = $auth->getUser();
$pageTitle = 'پروفایل';
$currentPage = 'profile';

$message = '';
$error = '';

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_profile') {
        $full_name = trim($_POST['full_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        
        // Handle profile image
        $profileImage = $user['profile_image'];
        if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === 0) {
            $allowed = ['image/jpeg', 'image/png', 'image/webp'];
            if (in_array($_FILES['profile_image']['type'], $allowed)) {
                $ext = pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION);
                $filename = 'profile_' . $user['id'] . '_' . uniqid() . '.' . $ext;
                $uploadPath = 'assets/uploads/profiles/' . $filename;
                @mkdir('assets/uploads/profiles', 0755, true);
                if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $uploadPath)) {
                    $profileImage = $uploadPath;
                }
            }
        }
        
        $stmt = $pdo->prepare("UPDATE users SET full_name = ?, phone = ?, profile_image = ? WHERE id = ?");
        if ($stmt->execute([$full_name, $phone, $profileImage, $user['id']])) {
            $message = 'پروفایل بروزرسانی شد';
            $user['full_name'] = $full_name;
            $user['phone'] = $phone;
            $user['profile_image'] = $profileImage;
        }
    } elseif ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        
        if (!password_verify($current, $user['password'])) {
            $error = 'رمز عبور فعلی صحیح نیست';
        } elseif (strlen($new) < 6) {
            $error = 'رمز عبور جدید باید حداقل ۶ کاراکتر باشد';
        } elseif ($new !== $confirm) {
            $error = 'تکرار رمز عبور مطابقت ندارد';
        } else {
            $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            if ($stmt->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']])) {
                $message = 'رمز عبور تغییر کرد';
            }
        }
    }
}

// Get user stats
$stmt = $pdo->prepare("SELECT 
    (SELECT COUNT(*) FROM visits WHERE user_id = ?) as total_visits,
    (SELECT COUNT(*) FROM invoices WHERE user_id = ?) as total_invoices,
    (SELECT SUM(total_amount) FROM invoices WHERE user_id = ?) as total_sales");
$stmt->execute([$user['id'], $user['id'], $user['id']]);
$stats = $stmt->fetch();

// Get point history
$stmt = $pdo->prepare("SELECT * FROM point_history WHERE user_id = ? ORDER BY created_at DESC LIMIT 15");
$stmt->execute([$user['id']]);
$pointHistory = $stmt->fetchAll();

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>پروفایل من</h1>
</div>

<?php if ($message): ?>
<div class="alert alert-success"><?= $message ?></div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert alert-danger"><?= $error ?></div>
<?php endif; ?>

<div class="profile-layout">
    <!-- Sidebar -->
    <aside class="profile-sidebar">
        <!-- Profile Card -->
        <div class="profile-card">
            <div class="profile-avatar" style="background-color: <?= htmlspecialchars($user['color_code'] ?? '#4f7df3') ?>;">
                <?php if ($user['profile_image']): ?>
                <img src="<?= htmlspecialchars($user['profile_image']) ?>" alt="">
                <?php else: ?>
                <?= mb_substr($user['full_name'], 0, 1) ?>
                <?php endif; ?>
            </div>
            <h2 class="profile-name"><?= htmlspecialchars($user['full_name']) ?></h2>
            <span class="profile-role badge badge-<?= $user['role'] === 'admin' ? 'danger' : ($user['role'] === 'supervisor' ? 'warning' : 'primary') ?>">
                <?= $user['role'] === 'admin' ? 'مدیر' : ($user['role'] === 'supervisor' ? 'سوپروایزر' : 'ویزیتور') ?>
            </span>
            <?php if ($user['phone']): ?>
            <p class="profile-phone"><?= htmlspecialchars($user['phone']) ?></p>
            <?php endif; ?>
            <p class="profile-joined">عضویت: <?= toPersianNum(jdate('Y/m/d', strtotime($user['created_at']))) ?></p>
        </div>

        <!-- Points Card -->
        <div class="points-card">
            <div class="points-icon">⭐</div>
            <div class="points-value"><?= toPersianNum(formatNumber($user['total_points'])) ?></div>
            <div class="points-label">امتیاز کل</div>
            <a href="reward-shop.php" class="btn btn-light btn-block">فروشگاه امتیازی</a>
        </div>

        <!-- Stats Grid -->
        <div class="profile-stats-grid">
            <div class="stat-item">
                <div class="stat-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                        <circle cx="9" cy="7" r="4"/>
                    </svg>
                </div>
                <div class="stat-value"><?= toPersianNum($stats['total_visits'] ?? 0) ?></div>
                <div class="stat-label">ویزیت</div>
            </div>
            <div class="stat-item">
                <div class="stat-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                    </svg>
                </div>
                <div class="stat-value"><?= toPersianNum($stats['total_invoices'] ?? 0) ?></div>
                <div class="stat-label">فاکتور</div>
            </div>
            <div class="stat-item">
                <div class="stat-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="12" y1="1" x2="12" y2="23"/>
                        <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
                    </svg>
                </div>
                <div class="stat-value"><?= toPersianNum(formatNumber(round(($stats['total_sales'] ?? 0) / 1000000, 1))) ?>M</div>
                <div class="stat-label">فروش</div>
            </div>
        </div>

        <!-- Logout -->
        <a href="logout.php" class="btn btn-danger btn-block" onclick="return confirm('آیا می‌خواهید خارج شوید؟')">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                <polyline points="16 17 21 12 16 7"/>
                <line x1="21" y1="12" x2="9" y2="12"/>
            </svg>
            خروج از حساب
        </a>
    </aside>

    <!-- Main Content -->
    <main class="profile-main">
        <!-- Edit Profile -->
        <section class="page-section">
            <div class="section-header">
                <h3>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                    </svg>
                    ویرایش اطلاعات
                </h3>
            </div>
            <div class="section-body">
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="update_profile">
                    <div class="form-grid-2">
                        <div class="form-group">
                            <label>نام کامل</label>
                            <input type="text" name="full_name" class="form-control" value="<?= htmlspecialchars($user['full_name']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label>تلفن</label>
                            <input type="tel" name="phone" class="form-control" value="<?= htmlspecialchars($user['phone'] ?? '') ?>" dir="ltr" placeholder="09xxxxxxxxx">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>عکس پروفایل</label>
                        <input type="file" name="profile_image" class="form-control" accept="image/*">
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">ذخیره تغییرات</button>
                    </div>
                </form>
            </div>
        </section>

        <!-- Change Password -->
        <section class="page-section">
            <div class="section-header">
                <h3>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                    تغییر رمز عبور
                </h3>
            </div>
            <div class="section-body">
                <form method="POST">
                    <input type="hidden" name="action" value="change_password">
                    <div class="form-grid-3">
                        <div class="form-group">
                            <label>رمز فعلی</label>
                            <input type="password" name="current_password" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label>رمز جدید</label>
                            <input type="password" name="new_password" class="form-control" minlength="6" required>
                        </div>
                        <div class="form-group">
                            <label>تکرار رمز جدید</label>
                            <input type="password" name="confirm_password" class="form-control" minlength="6" required>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-warning">تغییر رمز</button>
                    </div>
                </form>
            </div>
        </section>

        <!-- Point History -->
        <?php if (!empty($pointHistory)): ?>
        <section class="page-section">
            <div class="section-header">
                <h3>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                    </svg>
                    تاریخچه امتیازات
                </h3>
                <a href="my-points.php" class="btn btn-sm btn-secondary">مشاهده همه</a>
            </div>
            <div class="section-body no-padding">
                <div class="point-history-list">
                    <?php foreach ($pointHistory as $ph): ?>
                    <div class="history-item <?= $ph['type'] === 'earned' || $ph['type'] === 'bonus' ? 'earned' : 'spent' ?>">
                        <div class="history-icon">
                            <?= $ph['type'] === 'earned' || $ph['type'] === 'bonus' ? '↑' : '↓' ?>
                        </div>
                        <div class="history-info">
                            <div class="history-desc"><?= htmlspecialchars($ph['description'] ?? 'امتیاز') ?></div>
                            <div class="history-date"><?= toPersianNum(jdate('Y/m/d H:i', strtotime($ph['created_at']))) ?></div>
                        </div>
                        <div class="history-points">
                            <?= $ph['type'] === 'earned' || $ph['type'] === 'bonus' ? '+' : '-' ?><?= toPersianNum(abs($ph['points'])) ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>
    </main>
</div>

<style>
/* Profile Layout - Fibonacci spacing */
.profile-layout {
    display: grid;
    grid-template-columns: 280px 1fr;
    gap: var(--sp-5);
}

/* Sidebar */
.profile-sidebar {
    display: flex;
    flex-direction: column;
    gap: var(--sp-4);
}

/* Profile Card */
.profile-card {
    background: var(--bg-card);
    border-radius: var(--radius-lg);
    padding: var(--sp-5);
    text-align: center;
    border: 1px solid var(--border-color);
}

.profile-avatar {
    width: 100px;
    height: 100px;
    border-radius: 50%;
    margin: 0 auto var(--sp-4);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 2.5rem;
    font-weight: 700;
    color: white;
    overflow: hidden;
    box-shadow: 0 8px 24px rgba(79, 125, 243, 0.3);
}

.profile-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.profile-name {
    font-size: var(--font-lg);
    font-weight: 700;
    margin: 0 0 var(--sp-2);
}

.profile-role {
    margin-bottom: var(--sp-3);
}

.profile-phone {
    color: var(--text-secondary);
    margin: var(--sp-2) 0;
    direction: ltr;
    font-size: var(--font-sm);
}

.profile-joined {
    font-size: var(--font-xs);
    color: var(--text-muted);
    margin: 0;
}

/* Points Card */
.points-card {
    background: linear-gradient(135deg, var(--primary), #3b5bdb);
    border-radius: var(--radius-lg);
    padding: var(--sp-5);
    text-align: center;
    color: white;
}

.points-icon {
    font-size: 2rem;
    margin-bottom: var(--sp-2);
}

.points-value {
    font-size: 2.5rem;
    font-weight: 800;
    line-height: 1;
}

.points-label {
    opacity: 0.9;
    margin-bottom: var(--sp-4);
    font-size: var(--font-sm);
}

.points-card .btn-light {
    background: rgba(255,255,255,0.95);
    color: var(--primary);
    font-weight: 600;
}

.points-card .btn-light:hover {
    background: white;
}

/* Stats Grid */
.profile-stats-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: var(--sp-3);
    background: var(--bg-card);
    border-radius: var(--radius-lg);
    padding: var(--sp-4);
    border: 1px solid var(--border-color);
}

.profile-stats-grid .stat-item {
    text-align: center;
}

.profile-stats-grid .stat-icon {
    color: var(--primary);
    margin-bottom: var(--sp-2);
}

.profile-stats-grid .stat-value {
    font-size: var(--font-lg);
    font-weight: 700;
    color: var(--text-primary);
}

.profile-stats-grid .stat-label {
    font-size: var(--font-xs);
    color: var(--text-muted);
}

/* Main Content */
.profile-main {
    display: flex;
    flex-direction: column;
    gap: var(--sp-4);
}

/* Point History List */
.point-history-list {
    max-height: 400px;
    overflow-y: auto;
}

.history-item {
    display: flex;
    align-items: center;
    gap: var(--sp-3);
    padding: var(--sp-3) var(--sp-4);
    border-bottom: 1px solid var(--border-color);
    transition: var(--transition);
}

.history-item:last-child {
    border-bottom: none;
}

.history-item:hover {
    background: var(--bg-tertiary);
}

.history-item.earned {
    background: rgba(34, 201, 151, 0.05);
}

.history-item.spent {
    background: rgba(232, 84, 84, 0.05);
}

.history-icon {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: var(--font-md);
}

.history-item.earned .history-icon {
    background: var(--success);
    color: white;
}

.history-item.spent .history-icon {
    background: var(--danger);
    color: white;
}

.history-info {
    flex: 1;
    min-width: 0;
}

.history-desc {
    font-size: var(--font-sm);
    font-weight: 500;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.history-date {
    font-size: var(--font-xs);
    color: var(--text-muted);
}

.history-points {
    font-weight: 700;
    font-size: var(--font-md);
}

.history-item.earned .history-points {
    color: var(--success);
}

.history-item.spent .history-points {
    color: var(--danger);
}

/* Responsive */
@media (max-width: 900px) {
    .profile-layout {
        grid-template-columns: 1fr;
    }
    
    .profile-sidebar {
        order: -1;
    }
    
    .profile-stats-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
    }
}

@media (max-width: 640px) {
    .form-grid-2,
    .form-grid-3 {
        grid-template-columns: 1fr;
    }
}
</style>

<?php require_once 'includes/footer.php'; ?>
