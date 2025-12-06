<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

$auth = new Auth($pdo);
$auth->logout();

// Redirect to login page
header('Location: login.php');
exit;
