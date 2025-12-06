<?php
require_once __DIR__ . '/jalali.php';

$currentUser = $auth->getCurrentUser();
$notifications = $auth->getUnreadNotifications();
$notifCount = count($notifications);
$isAdmin = $currentUser['role'] === 'admin';
$isSupervisor = $currentUser['role'] === 'supervisor';
$isVisitor = $currentUser['role'] === 'visitor';
$isMobileOnly = !$isAdmin; // ویزیتور و سوپروایزر فقط موبایل
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl" data-theme="<?= $_COOKIE['theme'] ?? 'light' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="theme-color" content="#3b82f6">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <title><?= $pageTitle ?? 'داشبورد' ?> | پخش برادران ۳</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="manifest" href="manifest.json">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📦</text></svg>">
    <?php if ($isMobileOnly): ?>
    <style>
        /* اجبار موبایل برای ویزیتور و سوپروایزر */
        @media (min-width: 769px) {
            body::before {
                content: '';
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: var(--bg-primary);
                z-index: 9999;
            }
            body::after {
                content: '📱 این پنل فقط در موبایل قابل استفاده است. لطفاً با گوشی وارد شوید یا اندازه مرورگر را کوچک کنید.';
                position: fixed;
                top: 50%;
                left: 50%;
                transform: translate(-50%, -50%);
                background: var(--bg-secondary);
                padding: var(--sp-5);
                border-radius: var(--radius-lg);
                box-shadow: var(--shadow-xl);
                text-align: center;
                font-size: var(--font-lg);
                max-width: 400px;
                z-index: 10000;
                line-height: 1.8;
            }
        }
    </style>
    <?php endif; ?>
</head>
<body>
<?php if ($isMobileOnly): ?>
<!-- ============ MOBILE LAYOUT - Visitor/Supervisor ============ -->
<div class="mobile-app">
    <!-- Mobile Header -->
    <header class="mobile-header">
        <div class="mobile-header-title">
            <span style="font-size: 1.2rem;">📦</span>
            <?= $pageTitle ?? 'پخش برادران ۳' ?>
        </div>
        <div class="header-actions">
            <a href="notifications.php" class="header-btn notification-btn">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                    <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                </svg>
                <?php if ($notifCount > 0): ?>
                <span class="badge badge-solid-danger"><?= toPersianNum($notifCount) ?></span>
                <?php endif; ?>
            </a>
            <label class="theme-switch" title="تغییر تم">
                <input type="checkbox" onchange="toggleTheme()" id="themeToggleMobile">
                <span class="theme-slider">
                    <span class="theme-icon sun">☀️</span>
                    <span class="theme-icon moon">🌙</span>
                </span>
            </label>
        </div>
    </header>
    
    <!-- Mobile Content -->
    <main class="mobile-content">
<?php else: ?>
<!-- ============ DESKTOP LAYOUT - Admin ============ -->
<div class="app-container">
    <!-- Sidebar Overlay -->
    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>
    
    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <div class="sidebar-logo">۳</div>
            <div class="sidebar-brand">
                <h1>پخش برادران ۳</h1>
                <span>سیستم مدیریت توزیع</span>
            </div>
        </div>
        
        <nav class="sidebar-nav">
            <!-- منوی مشترک -->
            <div class="nav-section">
                <div class="nav-section-title">مدیریت</div>
                <a href="dashboard.php" class="nav-item <?= ($currentPage ?? '') === 'dashboard' ? 'active' : '' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/>
                        <rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/>
                    </svg>
                    داشبورد
                </a>
                <?php if ($isSupervisor): ?>
                <a href="supervisor.php" class="nav-item <?= ($currentPage ?? '') === 'supervisor' ? 'active' : '' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21.21 15.89A10 10 0 1 1 8 2.83"/>
                        <path d="M22 12A10 10 0 0 0 12 2v10z"/>
                    </svg>
                    پنل نظارت
                </a>
                <?php endif; ?>
                <?php if ($isAdmin): ?>
                <a href="users.php" class="nav-item <?= ($currentPage ?? '') === 'users' ? 'active' : '' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                        <circle cx="9" cy="7" r="4"/>
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>
                    </svg>
                    کارمندان
                </a>
                <?php endif; ?>
                <?php if ($isSupervisor): ?>
                <a href="team-performance.php" class="nav-item <?= ($currentPage ?? '') === 'performance' ? 'active' : '' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                        <circle cx="9" cy="7" r="4"/>
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>
                    </svg>
                    عملکرد تیم
                </a>
                <?php endif; ?>
                <?php if ($isAdmin || $isSupervisor): ?>
                <a href="customers.php" class="nav-item <?= ($currentPage ?? '') === 'customers' ? 'active' : '' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                        <circle cx="12" cy="7" r="4"/>
                    </svg>
                    مشتریان
                </a>
                <?php endif; ?>
                <?php if ($isVisitor): ?>
                <a href="all-customers.php" class="nav-item <?= ($currentPage ?? '') === 'all-customers' ? 'active' : '' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                        <circle cx="9" cy="7" r="4"/>
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                        <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                    </svg>
                    همه مشتریان
                </a>
                <a href="my-customers.php" class="nav-item <?= ($currentPage ?? '') === 'my-customers' ? 'active' : '' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                        <circle cx="12" cy="7" r="4"/>
                        <path d="M12 5v14M5 12h14"/>
                    </svg>
                    ثبت سفارش
                </a>
                <?php endif; ?>
                <?php if ($isAdmin || $isSupervisor): ?>
                <a href="products.php" class="nav-item <?= ($currentPage ?? '') === 'products' ? 'active' : '' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                        <polyline points="3.27 6.96 12 12.01 20.73 6.96"/>
                        <line x1="12" y1="22.08" x2="12" y2="12"/>
                    </svg>
                    کالاها
                </a>
                <?php endif; ?>
            </div>
            
            <?php if ($isAdmin || $isSupervisor): ?>
            <div class="nav-section">
                <div class="nav-section-title">مسیرها و برنامه</div>
                <a href="routes.php" class="nav-item <?= ($currentPage ?? '') === 'routes' ? 'active' : '' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="10" r="3"/>
                        <path d="M12 21.7C17.3 17 20 13 20 10a8 8 0 1 0-16 0c0 3 2.7 7 8 11.7z"/>
                    </svg>
                    مسیرها
                </a>
                <a href="schedule.php" class="nav-item <?= ($currentPage ?? '') === 'schedule' ? 'active' : '' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                        <line x1="16" y1="2" x2="16" y2="6"/>
                        <line x1="8" y1="2" x2="8" y2="6"/>
                        <line x1="3" y1="10" x2="21" y2="10"/>
                    </svg>
                    برنامه هفتگی
                </a>
            </div>
            <?php endif; ?>
            
            <div class="nav-section">
                <div class="nav-section-title">فروش و گزارشات</div>
                <?php if ($isVisitor): ?>
                <a href="new-invoice.php" class="nav-item <?= ($currentPage ?? '') === 'new-invoice' ? 'active' : '' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M12 5v14M5 12h14"/>
                    </svg>
                    ثبت سفارش
                </a>
                <?php endif; ?>
                <a href="invoices.php" class="nav-item <?= ($currentPage ?? '') === 'invoices' ? 'active' : '' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                        <line x1="16" y1="13" x2="8" y2="13"/>
                        <line x1="16" y1="17" x2="8" y2="17"/>
                    </svg>
                    فاکتورها
                </a>
                <?php if ($isAdmin || $isSupervisor): ?>
                <a href="pending-orders.php" class="nav-item <?= ($currentPage ?? '') === 'pending-orders' ? 'active' : '' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                        <polyline points="3.27 6.96 12 12.01 20.73 6.96"/>
                        <line x1="12" y1="22.08" x2="12" y2="12"/>
                    </svg>
                    سفارشات آماده ارسال
                </a>
                <a href="reports.php" class="nav-item <?= ($currentPage ?? '') === 'reports' ? 'active' : '' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="18" y1="20" x2="18" y2="10"/>
                        <line x1="12" y1="20" x2="12" y2="4"/>
                        <line x1="6" y1="20" x2="6" y2="14"/>
                    </svg>
                    گزارشات
                </a>
                <a href="activity-log.php" class="nav-item <?= ($currentPage ?? '') === 'activity' ? 'active' : '' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
                    </svg>
                    فعالیت‌ها
                </a>
                <?php endif; ?>
            </div>
            
            <div class="nav-section">
                <div class="nav-section-title">گیمیفیکیشن</div>
                <a href="reward-shop.php" class="nav-item <?= ($currentPage ?? '') === 'rewards' ? 'active' : '' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/>
                        <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
                    </svg>
                    فروشگاه امتیازی
                </a>
                <a href="gamification.php" class="nav-item <?= ($currentPage ?? '') === 'gamification' ? 'active' : '' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                    </svg>
                    گیمیفیکیشن
                </a>
            </div>
            
            <div class="nav-section">
                <div class="nav-section-title">تنظیمات</div>
                <a href="settings.php" class="nav-item <?= ($currentPage ?? '') === 'settings' ? 'active' : '' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="3"/>
                        <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>
                    </svg>
                    تنظیمات
                </a>
            </div>
        </nav>
        
        <div class="sidebar-footer">
            <div class="user-card" onclick="location.href='profile.php'">
                <?php if ($currentUser['profile_image']): ?>
                <img src="assets/uploads/profiles/<?= htmlspecialchars($currentUser['profile_image']) ?>" 
                     alt="" class="user-avatar" style="border-color: <?= $currentUser['color_code'] ?>">
                <?php else: ?>
                <div class="user-avatar" style="background: <?= $currentUser['color_code'] ?>">
                    <?= mb_substr($currentUser['full_name'], 0, 1) ?>
                </div>
                <?php endif; ?>
                <div class="user-info">
                    <div class="user-name"><?= htmlspecialchars($currentUser['full_name']) ?></div>
                    <div class="user-role">مدیر سیستم</div>
                </div>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M9 18l6-6-6-6"/>
                </svg>
            </div>
            <a href="logout.php" class="logout-link" onclick="return confirm('آیا می‌خواهید خارج شوید؟')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                    <polyline points="16 17 21 12 16 7"/>
                    <line x1="21" y1="12" x2="9" y2="12"/>
                </svg>
                خروج
            </a>
        </div>
    </aside>
    
    <!-- Main Content -->
    <div class="main-content">
        <header class="main-header">
            <div class="header-title">
                <button class="sidebar-toggle" onclick="toggleSidebar()">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="3" y1="12" x2="21" y2="12"/>
                        <line x1="3" y1="6" x2="21" y2="6"/>
                        <line x1="3" y1="18" x2="21" y2="18"/>
                    </svg>
                </button>
                <h2><?= $pageTitle ?? 'داشبورد' ?></h2>
                <span class="text-muted" style="font-size: var(--font-sm); margin-right: var(--sp-3);">
                    <?= todayJalali('l j F Y') ?>
                </span>
            </div>
            
            <div class="header-actions">
                <a href="notifications.php" class="btn btn-ghost btn-icon notification-btn">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                        <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                    </svg>
                    <?php if ($notifCount > 0): ?>
                    <span class="badge badge-solid-danger"><?= toPersianNum($notifCount) ?></span>
                    <?php endif; ?>
                </a>
                <label class="theme-switch" title="تغییر تم">
                    <input type="checkbox" onchange="toggleTheme()" id="themeToggleDesktop">
                    <span class="theme-slider">
                        <span class="theme-icon sun">☀️</span>
                        <span class="theme-icon moon">🌙</span>
                    </span>
                </label>
                <a href="logout.php" class="btn btn-ghost btn-icon" title="خروج">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                        <polyline points="16 17 21 12 16 7"/>
                        <line x1="21" y1="12" x2="9" y2="12"/>
                    </svg>
                </a>
            </div>
        </header>
        
        <div class="page-content">
<?php endif; ?>
