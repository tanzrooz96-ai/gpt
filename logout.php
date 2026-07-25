<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

// خروج فقط با POST + توکن، تا لینک بیرونی نتواند کاربر را بیرون بیندازد
if (isPost()) {
    Csrf::verify();
    Auth::logout();
}

redirect('login.php');
