<?php
require __DIR__ . '/config.php';
if (current_user()) {
    log_activity('logout', 'خروج از سیستم');
}
session_destroy();
redirect('login.php');
