<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/jalali.php';

$auth = new Auth($pdo);
$auth->requireAuth();

$user = $auth->getUser();

// فقط ویزیتورها به امتیازات دسترسی دارند
if ($user['role'] !== 'visitor') {
    header('Location: dashboard.php');
    exit;
}

$pageTitle = 'امتیازات من';
$currentPage = 'points';

// Get point history
$stmt = $pdo->prepare("SELECT * FROM point_history WHERE user_id = ? ORDER BY created_at DESC LIMIT 50");
$stmt->execute([$user['id']]);
$history = $stmt->fetchAll();

// Get stats
$stmt = $pdo->prepare("SELECT 
    SUM(CASE WHEN type = 'earned' THEN points ELSE 0 END) as total_earned,
    SUM(CASE WHEN type = 'spent' THEN points ELSE 0 END) as total_spent,
    COUNT(CASE WHEN type = 'earned' THEN 1 END) as earn_count,
    COUNT(CASE WHEN type = 'spent' THEN 1 END) as spend_count
    FROM point_history WHERE user_id = ?");
$stmt->execute([$user['id']]);
$stats = $stmt->fetch();

// Get rank (using backticks because 'rank' is reserved in MySQL 8+)
$stmt = $pdo->prepare("SELECT COUNT(*) + 1 as `user_rank` FROM users WHERE role = 'visitor' AND total_points > ?");
$stmt->execute([$user['total_points']]);
$rank = $stmt->fetch()['user_rank'];

// Get leaderboard
$leaderboard = $pdo->query("SELECT id, full_name, color_code, total_points, profile_image 
    FROM users WHERE role = 'visitor' AND is_active = 1 
    ORDER BY total_points DESC LIMIT 10")->fetchAll();

require_once 'includes/header.php';
?>

<div class="points-overview">
    <div class="points-card main-points">
        <div class="points-icon">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
            </svg>
        </div>
        <div class="points-info">
            <div class="points-label">امتیاز فعلی شما</div>
            <div class="points-value"><?= toPersianNum(number_format($user['total_points'])) ?></div>
        </div>
        <div class="points-rank">
            رتبه <?= toPersianNum($rank) ?>
        </div>
    </div>
    
    <div class="points-stats">
        <div class="stat-card earned">
            <div class="stat-icon">📈</div>
            <div class="stat-value"><?= toPersianNum(number_format($stats['total_earned'] ?? 0)) ?></div>
            <div class="stat-label">کل امتیازات کسب شده</div>
        </div>
        <div class="stat-card spent">
            <div class="stat-icon">🛒</div>
            <div class="stat-value"><?= toPersianNum(number_format($stats['total_spent'] ?? 0)) ?></div>
            <div class="stat-label">امتیازات خرج شده</div>
        </div>
        <div class="stat-card count">
            <div class="stat-icon">🎯</div>
            <div class="stat-value"><?= toPersianNum($stats['earn_count'] ?? 0) ?></div>
            <div class="stat-label">تعداد کسب امتیاز</div>
        </div>
    </div>
</div>

<div class="grid-2">
    <!-- Leaderboard -->
    <div class="card">
        <div class="card-header">
            <h3>🏆 جدول رتبه‌بندی</h3>
        </div>
        <div class="leaderboard">
            <?php foreach ($leaderboard as $i => $leader): ?>
            <div class="leaderboard-item <?= $leader['id'] == $user['id'] ? 'current-user' : '' ?>">
                <div class="rank-badge rank-<?= $i + 1 ?>"><?= toPersianNum($i + 1) ?></div>
                <?php if ($leader['profile_image']): ?>
                <img src="assets/uploads/profiles/<?= htmlspecialchars($leader['profile_image']) ?>" class="leader-avatar" style="border-color: <?= htmlspecialchars($leader['color_code'] ?? '#3b82f6') ?>">
                <?php else: ?>
                <div class="leader-avatar" style="background: <?= htmlspecialchars($leader['color_code'] ?? '#3b82f6') ?>">
                    <?= mb_substr($leader['full_name'], 0, 1) ?>
                </div>
                <?php endif; ?>
                <div class="leader-info">
                    <div class="leader-name"><?= htmlspecialchars($leader['full_name']) ?></div>
                    <div class="leader-points"><?= toPersianNum(number_format($leader['total_points'])) ?> امتیاز</div>
                </div>
                <?php if ($i < 3): ?>
                <div class="trophy"><?= ['🥇', '🥈', '🥉'][$i] ?></div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    
    <!-- History -->
    <div class="card">
        <div class="card-header">
            <h3>📋 تاریخچه امتیازات</h3>
        </div>
        <div class="history-list">
            <?php if (empty($history)): ?>
            <div class="empty-state">
                <p>هنوز امتیازی ثبت نشده است</p>
            </div>
            <?php else: ?>
            <?php foreach ($history as $h): ?>
            <div class="history-item <?= $h['type'] ?>">
                <div class="history-icon">
                    <?php if ($h['type'] === 'earned'): ?>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--success)" stroke-width="2"><line x1="12" y1="19" x2="12" y2="5"/><polyline points="5 12 12 5 19 12"/></svg>
                    <?php else: ?>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--danger)" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><polyline points="19 12 12 19 5 12"/></svg>
                    <?php endif; ?>
                </div>
                <div class="history-info">
                    <div class="history-desc"><?= htmlspecialchars($h['description'] ?: ($h['type'] === 'earned' ? 'کسب امتیاز' : 'خرج امتیاز')) ?></div>
                    <div class="history-date"><?= jdate('Y/m/d H:i', strtotime($h['created_at'])) ?></div>
                </div>
                <div class="history-points <?= $h['type'] ?>">
                    <?= $h['type'] === 'earned' ? '+' : '-' ?><?= toPersianNum($h['points']) ?>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
.points-overview {
    margin-bottom: 2rem;
}

.main-points {
    background: linear-gradient(135deg, var(--primary) 0%, #6366f1 100%);
    color: white;
    padding: 2rem;
    border-radius: var(--radius-lg);
    display: flex;
    align-items: center;
    gap: 1.5rem;
    margin-bottom: 1.5rem;
    position: relative;
    overflow: hidden;
}

.main-points::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 100%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
}

.points-icon {
    width: 80px;
    height: 80px;
    background: rgba(255,255,255,0.2);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
}

.points-icon svg {
    stroke: white;
}

.points-label {
    font-size: 1rem;
    opacity: 0.9;
}

.points-value {
    font-size: 3rem;
    font-weight: 700;
    line-height: 1;
}

.points-rank {
    margin-right: auto;
    background: rgba(255,255,255,0.2);
    padding: 0.5rem 1rem;
    border-radius: var(--radius);
    font-weight: 600;
}

.points-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 1rem;
}

.stat-card {
    background: var(--bg-secondary);
    padding: 1.5rem;
    border-radius: var(--radius-lg);
    text-align: center;
    border: 1px solid var(--border-color);
}

.stat-icon {
    font-size: 2rem;
    margin-bottom: 0.5rem;
}

.stat-value {
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--text-primary);
}

.stat-label {
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.grid-2 {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1.5rem;
}

.leaderboard {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.leaderboard-item {
    display: flex;
    align-items: center;
    gap: 1rem;
    padding: 0.75rem;
    border-radius: var(--radius);
    transition: var(--transition);
}

.leaderboard-item:hover {
    background: var(--bg-tertiary);
}

.leaderboard-item.current-user {
    background: rgba(59, 130, 246, 0.1);
    border: 1px solid var(--primary);
}

.rank-badge {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: var(--bg-tertiary);
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 600;
    font-size: 0.875rem;
}

.rank-1 { background: #ffd700; color: #000; }
.rank-2 { background: #c0c0c0; color: #000; }
.rank-3 { background: #cd7f32; color: #fff; }

.leader-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    border: 2px solid;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: 600;
    object-fit: cover;
}

.leader-info {
    flex: 1;
}

.leader-name {
    font-weight: 500;
}

.leader-points {
    font-size: 0.875rem;
    color: var(--text-secondary);
}

.trophy {
    font-size: 1.5rem;
}

.history-list {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    max-height: 400px;
    overflow-y: auto;
}

.history-item {
    display: flex;
    align-items: center;
    gap: 1rem;
    padding: 0.75rem;
    border-radius: var(--radius);
    background: var(--bg-tertiary);
}

.history-icon {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: var(--bg-secondary);
    display: flex;
    align-items: center;
    justify-content: center;
}

.history-info {
    flex: 1;
}

.history-desc {
    font-weight: 500;
}

.history-date {
    font-size: 0.75rem;
    color: var(--text-secondary);
}

.history-points {
    font-weight: 700;
    font-size: 1.1rem;
}

.history-points.earned {
    color: var(--success);
}

.history-points.spent {
    color: var(--danger);
}

.empty-state {
    text-align: center;
    padding: 2rem;
    color: var(--text-secondary);
}

@media (max-width: 768px) {
    .main-points {
        flex-direction: column;
        text-align: center;
    }
    
    .points-rank {
        margin-right: 0;
    }
    
    .points-stats {
        grid-template-columns: 1fr;
    }
    
    .grid-2 {
        grid-template-columns: 1fr;
    }
}
</style>

<?php require_once 'includes/footer.php'; ?>
