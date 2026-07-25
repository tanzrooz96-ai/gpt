<?php
require_once __DIR__ . '/includes/auth.php';
header('Location: ' . BASE_URL . (current_user() ? '/dashboard.php' : '/login.php'));
exit;
