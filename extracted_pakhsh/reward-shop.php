<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/jalali.php';

$auth = new Auth($pdo);
$auth->requireAuth();

$user = $auth->getUser();
$pageTitle = 'فروشگاه امتیازی';
$currentPage = 'rewards';
$isAdmin = in_array($user['role'], ['admin', 'supervisor']);

$message = '';
$error = '';

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'purchase' && $user['role'] === 'visitor') {
        $reward_id = (int)$_POST['reward_id'];
        
        // Get reward
        $stmt = $pdo->prepare("SELECT * FROM reward_shop WHERE id = ? AND is_active = 1");
        $stmt->execute([$reward_id]);
        $reward = $stmt->fetch();
        
        if (!$reward) {
            $error = 'جایزه یافت نشد';
        } elseif ($reward['stock'] !== null && $reward['stock'] <= 0) {
            $error = 'موجودی تمام شده';
        } elseif ($user['total_points'] < $reward['points_required']) {
            $error = 'امتیاز کافی ندارید';
        } else {
            try {
                $pdo->beginTransaction();
                
                // Deduct points
                $stmt = $pdo->prepare("UPDATE users SET total_points = total_points - ? WHERE id = ?");
                $stmt->execute([$reward['points_required'], $user['id']]);
                
                // Log points
                $stmt = $pdo->prepare("INSERT INTO point_history (user_id, points, type, description, reference_id) VALUES (?, ?, 'spent', ?, ?)");
                $stmt->execute([$user['id'], $reward['points_required'], "خرید: " . $reward['title'], $reward_id]);
                
                // Create purchase
                $stmt = $pdo->prepare("INSERT INTO reward_purchases (user_id, reward_id, points_spent) VALUES (?, ?, ?)");
                $stmt->execute([$user['id'], $reward_id, $reward['points_required']]);
                
                // Update stock if limited
                if ($reward['stock'] !== null) {
                    $stmt = $pdo->prepare("UPDATE reward_shop SET stock = stock - 1 WHERE id = ?");
                    $stmt->execute([$reward_id]);
                }
                
                $pdo->commit();
                
                // Refresh user data
                $stmt = $pdo->prepare("SELECT total_points FROM users WHERE id = ?");
                $stmt->execute([$user['id']]);
                $user['total_points'] = $stmt->fetchColumn();
                
                $message = 'تبریک! جایزه با موفقیت خریداری شد';
                logActivity($pdo, $user['id'], 'reward_purchased', "جایزه: " . $reward['title']);
                
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = 'خطا در خرید';
            }
        }
    } elseif ($action === 'add_reward' && $isAdmin) {
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $points_required = (int)$_POST['points_required'];
        $stock = $_POST['stock'] !== '' ? (int)$_POST['stock'] : null;
        
        // Handle image
        $image = null;
        if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
            $allowed = ['image/jpeg', 'image/png', 'image/webp'];
            if (in_array($_FILES['image']['type'], $allowed)) {
                $ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
                $filename = 'reward_' . uniqid() . '.' . $ext;
                $uploadPath = 'assets/uploads/rewards/' . $filename;
                @mkdir('assets/uploads/rewards', 0755, true);
                if (move_uploaded_file($_FILES['image']['tmp_name'], $uploadPath)) {
                    $image = $uploadPath;
                }
            }
        }
        
        $stmt = $pdo->prepare("INSERT INTO reward_shop (title, description, points_required, stock, image) VALUES (?, ?, ?, ?, ?)");
        if ($stmt->execute([$title, $description, $points_required, $stock, $image])) {
            $message = 'جایزه اضافه شد';
        }
    } elseif ($action === 'delete_reward' && $isAdmin) {
        $id = (int)$_POST['reward_id'];
        $stmt = $pdo->prepare("DELETE FROM reward_shop WHERE id = ?");
        $stmt->execute([$id]);
        $message = 'جایزه حذف شد';
    } elseif ($action === 'deliver' && $isAdmin) {
        $purchase_id = (int)$_POST['purchase_id'];
        $stmt = $pdo->prepare("UPDATE reward_purchases SET status = 'delivered', delivered_at = NOW() WHERE id = ?");
        if ($stmt->execute([$purchase_id])) {
            $message = 'تحویل داده شد';
        }
    }
}

// Get rewards
$rewards = $pdo->query("SELECT * FROM reward_shop WHERE is_active = 1 ORDER BY points_required")->fetchAll();

// Get user's purchases
$stmt = $pdo->prepare("SELECT rp.*, rs.title, rs.image 
    FROM reward_purchases rp 
    JOIN reward_shop rs ON rp.reward_id = rs.id 
    WHERE rp.user_id = ? 
    ORDER BY rp.created_at DESC");
$stmt->execute([$user['id']]);
$myPurchases = $stmt->fetchAll();

// For admin: all pending purchases
$pendingPurchases = [];
if ($isAdmin) {
    $pendingPurchases = $pdo->query("SELECT rp.*, rs.title, u.full_name, u.color_code
        FROM reward_purchases rp 
        JOIN reward_shop rs ON rp.reward_id = rs.id 
        JOIN users u ON rp.user_id = u.id
        WHERE rp.status = 'pending'
        ORDER BY rp.created_at DESC")->fetchAll();
}

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>فروشگاه امتیازی</h1>
    <?php if ($isAdmin): ?>
    <button class="btn btn-primary" onclick="openModal('addRewardModal')">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M12 5v14M5 12h14"/>
        </svg>
        افزودن جایزه
    </button>
    <?php endif; ?>
</div>

<?php if ($message): ?>
<div class="alert alert-success"><?= $message ?></div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert alert-danger"><?= $error ?></div>
<?php endif; ?>

<!-- Points Balance -->
<div class="points-balance-card">
    <div class="balance-icon">
        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
        </svg>
    </div>
    <div class="balance-info">
        <div class="balance-label">امتیاز شما</div>
        <div class="balance-value"><?= toPersianNum(formatNumber($user['total_points'])) ?></div>
    </div>
</div>

<?php if ($isAdmin && !empty($pendingPurchases)): ?>
<!-- Pending Deliveries -->
<div class="card pending-section">
    <h3>در انتظار تحویل</h3>
    <div class="pending-list">
        <?php foreach ($pendingPurchases as $p): ?>
        <div class="pending-item">
            <div class="user-info">
                <div class="user-dot" style="background-color: <?= htmlspecialchars($p['color_code'] ?? '#3b82f6') ?>;"></div>
                <span><?= htmlspecialchars($p['full_name']) ?></span>
            </div>
            <div class="reward-title"><?= htmlspecialchars($p['title']) ?></div>
            <div class="purchase-date"><?= toPersianNum(jdate('Y/m/d', strtotime($p['created_at']))) ?></div>
            <form method="POST" style="margin: 0;">
                <input type="hidden" name="action" value="deliver">
                <input type="hidden" name="purchase_id" value="<?= $p['id'] ?>">
                <button type="submit" class="btn btn-sm btn-success">تحویل شد</button>
            </form>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Rewards Grid -->
<div class="rewards-grid">
    <?php foreach ($rewards as $r): 
        $canAfford = $user['total_points'] >= $r['points_required'];
        $inStock = $r['stock'] === null || $r['stock'] > 0;
    ?>
    <div class="reward-card <?= !$canAfford ? 'cannot-afford' : '' ?> <?= !$inStock ? 'out-of-stock' : '' ?>">
        <?php if ($r['image']): ?>
        <div class="reward-image">
            <img src="<?= $r['image'] ?>" alt="">
        </div>
        <?php else: ?>
        <div class="reward-image placeholder">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                <path d="M20 12v10H4V12M22 7H2v5h20zM12 22V7M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7zM12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/>
            </svg>
        </div>
        <?php endif; ?>
        
        <div class="reward-content">
            <h3><?= htmlspecialchars($r['title']) ?></h3>
            <?php if ($r['description']): ?>
            <p><?= htmlspecialchars($r['description']) ?></p>
            <?php endif; ?>
            
            <div class="reward-footer">
                <div class="reward-points">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                    </svg>
                    <?= toPersianNum(formatNumber($r['points_required'])) ?>
                </div>
                
                <?php if ($r['stock'] !== null): ?>
                <div class="reward-stock">
                    موجودی: <?= toPersianNum($r['stock']) ?>
                </div>
                <?php endif; ?>
            </div>
            
            <?php if ($user['role'] === 'visitor'): ?>
            <form method="POST">
                <input type="hidden" name="action" value="purchase">
                <input type="hidden" name="reward_id" value="<?= $r['id'] ?>">
                <button type="submit" class="btn btn-primary btn-block" 
                    <?= (!$canAfford || !$inStock) ? 'disabled' : '' ?>
                    onclick="return confirm('آیا از خرید این جایزه اطمینان دارید؟')">
                    <?php if (!$inStock): ?>
                    ناموجود
                    <?php elseif (!$canAfford): ?>
                    امتیاز کافی نیست
                    <?php else: ?>
                    خرید
                    <?php endif; ?>
                </button>
            </form>
            <?php elseif ($isAdmin): ?>
            <form method="POST">
                <input type="hidden" name="action" value="delete_reward">
                <input type="hidden" name="reward_id" value="<?= $r['id'] ?>">
                <button type="submit" class="btn btn-danger btn-block" onclick="return confirm('حذف شود؟')">حذف</button>
            </form>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- My Purchases -->
<?php if (!empty($myPurchases)): ?>
<div class="card my-purchases">
    <h3>خریدهای من</h3>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>جایزه</th>
                    <th>امتیاز</th>
                    <th>تاریخ</th>
                    <th>وضعیت</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($myPurchases as $p): ?>
                <tr>
                    <td><?= htmlspecialchars($p['title']) ?></td>
                    <td><?= toPersianNum($p['points_spent']) ?></td>
                    <td><?= toPersianNum(jdate('Y/m/d', strtotime($p['created_at']))) ?></td>
                    <td>
                        <span class="badge badge-<?= $p['status'] === 'delivered' ? 'success' : 'warning' ?>">
                            <?= $p['status'] === 'delivered' ? 'تحویل شده' : 'در انتظار' ?>
                        </span>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Add Reward Modal -->
<?php if ($isAdmin): ?>
<div class="modal" id="addRewardModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>افزودن جایزه</h3>
            <button class="modal-close" onclick="closeModal('addRewardModal')">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="add_reward">
            <div class="modal-body">
                <div class="form-group">
                    <label>عنوان *</label>
                    <input type="text" name="title" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>توضیحات</label>
                    <textarea name="description" class="form-control" rows="2"></textarea>
                </div>
                <div class="form-group">
                    <label>امتیاز مورد نیاز *</label>
                    <input type="number" name="points_required" class="form-control" min="1" required>
                </div>
                <div class="form-group">
                    <label>موجودی (خالی = نامحدود)</label>
                    <input type="number" name="stock" class="form-control" min="0">
                </div>
                <div class="form-group">
                    <label>تصویر</label>
                    <input type="file" name="image" class="form-control" accept="image/*">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('addRewardModal')">انصراف</button>
                <button type="submit" class="btn btn-primary">ذخیره</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<style>
.points-balance-card {
    display: flex;
    align-items: center;
    gap: 1rem;
    padding: 1.5rem;
    background: linear-gradient(135deg, var(--primary), #1d4ed8);
    border-radius: 16px;
    color: white;
    margin-bottom: 1.5rem;
}

.balance-icon {
    width: 60px;
    height: 60px;
    background: rgba(255,255,255,0.2);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
}

.balance-label {
    font-size: 0.875rem;
    opacity: 0.9;
}

.balance-value {
    font-size: 2rem;
    font-weight: 700;
}

.pending-section {
    margin-bottom: 1.5rem;
}

.pending-list {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.pending-item {
    display: flex;
    align-items: center;
    gap: 1rem;
    padding: 0.75rem;
    background: var(--bg-secondary);
    border-radius: 8px;
}

.pending-item .user-info {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    min-width: 150px;
}

.user-dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
}

.pending-item .reward-title {
    flex: 1;
    font-weight: 500;
}

.pending-item .purchase-date {
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.rewards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 1.5rem;
    margin-bottom: 2rem;
}

.reward-card {
    background: var(--card-bg);
    border-radius: 16px;
    overflow: hidden;
    transition: transform 0.2s, box-shadow 0.2s;
}

.reward-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 24px rgba(0,0,0,0.15);
}

.reward-card.cannot-afford {
    opacity: 0.7;
}

.reward-card.out-of-stock {
    opacity: 0.5;
}

.reward-image {
    height: 160px;
    background: var(--bg-secondary);
    display: flex;
    align-items: center;
    justify-content: center;
}

.reward-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.reward-image.placeholder {
    color: var(--text-secondary);
}

.reward-content {
    padding: 1rem;
}

.reward-content h3 {
    margin: 0 0 0.5rem;
    font-size: 1.125rem;
}

.reward-content p {
    margin: 0 0 1rem;
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.reward-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1rem;
}

.reward-points {
    display: flex;
    align-items: center;
    gap: 0.25rem;
    font-weight: 700;
    color: var(--primary);
}

.reward-stock {
    font-size: 0.75rem;
    color: var(--text-secondary);
}

.btn-block {
    width: 100%;
}

.my-purchases {
    margin-top: 2rem;
}
</style>

<?php require_once 'includes/footer.php'; ?>
