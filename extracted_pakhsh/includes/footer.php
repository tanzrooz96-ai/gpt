<?php 
$isAdmin = $currentUser['role'] === 'admin';
$isSupervisor = $currentUser['role'] === 'supervisor';
$isVisitor = $currentUser['role'] === 'visitor';
$isMobileOnly = !$isAdmin;
?>

<?php if ($isMobileOnly): ?>
    </main><!-- end mobile-content -->
    
    <!-- Mobile Bottom Navigation -->
    <nav class="mobile-nav">
        <?php if ($isVisitor): ?>
        <a href="dashboard.php" class="mobile-nav-item <?= ($currentPage ?? '') === 'dashboard' ? 'active' : '' ?>">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                <polyline points="9 22 9 12 15 12 15 22"/>
            </svg>
            <span>خانه</span>
        </a>
        <a href="visit.php" class="mobile-nav-item <?= ($currentPage ?? '') === 'tasks' ? 'active' : '' ?>">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                <polyline points="22 4 12 14.01 9 11.01"/>
            </svg>
            <span>ویزیت</span>
        </a>
        <a href="new-invoice.php" class="mobile-nav-item <?= ($currentPage ?? '') === 'new-invoice' ? 'active' : '' ?>" style="position: relative;">
            <div style="width: 50px; height: 50px; background: linear-gradient(135deg, var(--primary), var(--purple)); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-top: -20px; box-shadow: 0 4px 15px rgba(59, 130, 246, 0.4);">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2.5">
                    <line x1="12" y1="5" x2="12" y2="19"/>
                    <line x1="5" y1="12" x2="19" y2="12"/>
                </svg>
            </div>
            <span style="margin-top: 5px;">سفارش</span>
        </a>
        <a href="my-points.php" class="mobile-nav-item <?= ($currentPage ?? '') === 'points' ? 'active' : '' ?>">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
            </svg>
            <span>امتیاز</span>
        </a>
        <a href="profile.php" class="mobile-nav-item <?= ($currentPage ?? '') === 'profile' ? 'active' : '' ?>">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                <circle cx="12" cy="7" r="4"/>
            </svg>
            <span>پروفایل</span>
        </a>
        <?php elseif ($isSupervisor): ?>
        <a href="dashboard.php" class="mobile-nav-item <?= ($currentPage ?? '') === 'dashboard' ? 'active' : '' ?>">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                <polyline points="9 22 9 12 15 12 15 22"/>
            </svg>
            <span>داشبورد</span>
        </a>
        <a href="routes.php" class="mobile-nav-item <?= ($currentPage ?? '') === 'routes' ? 'active' : '' ?>">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="10" r="3"/>
                <path d="M12 21.7C17.3 17 20 13 20 10a8 8 0 1 0-16 0c0 3 2.7 7 8 11.7z"/>
            </svg>
            <span>مسیرها</span>
        </a>
        <a href="team-performance.php" class="mobile-nav-item <?= ($currentPage ?? '') === 'performance' ? 'active' : '' ?>">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                <circle cx="9" cy="7" r="4"/>
                <path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>
            </svg>
            <span>تیم</span>
        </a>
        <a href="reports.php" class="mobile-nav-item <?= ($currentPage ?? '') === 'reports' ? 'active' : '' ?>">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="18" y1="20" x2="18" y2="10"/>
                <line x1="12" y1="20" x2="12" y2="4"/>
                <line x1="6" y1="20" x2="6" y2="14"/>
            </svg>
            <span>گزارش</span>
        </a>
        <a href="profile.php" class="mobile-nav-item <?= ($currentPage ?? '') === 'profile' ? 'active' : '' ?>">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                <circle cx="12" cy="7" r="4"/>
            </svg>
            <span>پروفایل</span>
        </a>
        <?php endif; ?>
    </nav>
</div><!-- end mobile-app -->

<?php else: ?>
        </div><!-- end page-content -->
    </div><!-- end main-content -->
</div><!-- end app-container -->
<?php endif; ?>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

<script src="assets/js/app.js"></script>
<script>
// Theme Toggle
function toggleTheme() {
    const html = document.documentElement;
    const current = html.getAttribute('data-theme');
    const next = current === 'dark' ? 'light' : 'dark';
    html.setAttribute('data-theme', next);
    localStorage.setItem('theme', next);
    document.cookie = `theme=${next};path=/;max-age=31536000`;
}

// Sidebar Toggle (Desktop)
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    sidebar?.classList.toggle('open');
    overlay?.classList.toggle('show');
}

function closeSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    sidebar?.classList.remove('open');
    overlay?.classList.remove('show');
}

// Toast Notification
function showToast(message, type = 'info') {
    const container = document.getElementById('toastContainer');
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.textContent = message;
    container.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}

// Initialize theme
document.addEventListener('DOMContentLoaded', () => {
    const saved = localStorage.getItem('theme');
    if (saved) {
        document.documentElement.setAttribute('data-theme', saved);
    }
});

// Persian numbers
function toPersian(num) {
    const p = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
    return String(num).replace(/\d/g, d => p[d]);
}
</script>
</body>
</html>
