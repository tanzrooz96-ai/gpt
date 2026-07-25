<?php
/** نقطه ورود — کاربر را به صفحه مناسب نقشش می‌فرستد. */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

if (!Auth::check()) {
    redirect('login.php');
}

redirect(Auth::isEmployee() ? 'home.php' : 'dashboard.php');
