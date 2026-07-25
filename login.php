<?php
require_once __DIR__ . '/includes/auth.php';
session_boot();

if (current_user()) {
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $error = 'نشست منقضی شده؛ دوباره تلاش کنید.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if (attempt_login($username, $password)) {
            header('Location: ' . BASE_URL . '/dashboard.php');
            exit;
        }
        $error = 'نام کاربری یا رمز عبور اشتباه است.';
        usleep(400000); // کند کردن حملات brute-force
    }
}
$company = h(setting('company_name', 'سیستم پخش'));
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0B1220">
<title>ورود | <?= $company ?></title>
<link rel="manifest" href="<?= BASE_URL ?>/manifest.json">
<link rel="icon" href="<?= BASE_URL ?>/assets/icons/icon.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/app.css?v=1">
</head>
<body>
<div class="login-wrap">
  <div class="card glass login-card">
    <img class="login-logo" src="<?= BASE_URL ?>/assets/icons/icon.svg" alt="">
    <div class="login-title"><?= $company ?></div>
    <div class="login-sub">سیستم مدیریت عملیات پخش</div>
    <?php if ($error): ?>
      <div class="badge badge-red" style="display:block;text-align:center;padding:9px;margin-bottom:14px;font-size:.82rem"><?= h($error) ?></div>
    <?php endif; ?>
    <form method="post" autocomplete="on">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <div class="field">
        <label for="username">نام کاربری</label>
        <input class="input" type="text" id="username" name="username" required autofocus
               autocapitalize="none" autocomplete="username" dir="ltr">
      </div>
      <div class="field">
        <label for="password">رمز عبور</label>
        <input class="input" type="password" id="password" name="password" required
               autocomplete="current-password" dir="ltr">
      </div>
      <button class="btn btn-primary btn-block" type="submit">ورود</button>
    </form>
  </div>
</div>
</body>
</html>
