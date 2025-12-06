<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

$auth = new Auth($pdo);

if ($auth->isLoggedIn()) {
    header('Location: dashboard.php');
} else {
    header('Location: login.php');
}
exit;
