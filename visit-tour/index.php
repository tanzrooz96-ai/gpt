<?php
require __DIR__ . '/config.php';
require_login();
redirect(is_admin() ? 'dashboard.php' : 'tours.php');
