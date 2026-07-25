<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/icons.php';

// کاربری که از قبل وارد شده مستقیم به خانه‌اش می‌رود
if (Auth::check()) {
    redirect(Auth::isEmployee() ? 'home.php' : 'dashboard.php');
}

$error = '';
$next  = (string)input('next', '');

if (isPost()) {
    Csrf::verify();
    $result = Auth::attempt((string)input('username', ''), (string)($_POST['password'] ?? ''));

    if ($result['ok']) {
        // مقصد بعدی فقط اگر مسیر داخلی باشد پذیرفته می‌شود (جلوگیری از open redirect)
        $target = Auth::isEmployee() ? 'home.php' : 'dashboard.php';
        if ($next !== '' && str_starts_with($next, '/') && !str_starts_with($next, '//')) {
            $target = $next;
        }
        redirect($target);
    }
    $error = $result['error'];
}
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<title>ورود — <?= e(App::get('company_name', 'سامانه پخش')) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0B1220">
<meta name="color-scheme" content="dark">
<link rel="manifest" href="<?= e(url('manifest.php')) ?>">
<link rel="icon" href="<?= e(asset('icons/icon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<div class="login-page">
  <form class="login-card" method="post" autocomplete="on">
    <?= Csrf::field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">

    <div class="login-logo"><?= icon('truck') ?></div>
    <h1><?= e(App::get('company_name', 'سامانه پخش')) ?></h1>
    <p class="sub">سامانه مدیریت عملیات پخش</p>

    <?php if ($error !== ''): ?>
      <div class="alert error"><?= icon('alert') ?><div><?= e($error) ?></div></div>
    <?php endif; ?>

    <div class="field">
      <label for="u">نام کاربری</label>
      <input id="u" name="username" dir="ltr" style="text-align:left" required autofocus
             autocomplete="username" value="<?= e((string)input('username', '')) ?>">
    </div>

    <div class="field">
      <label for="p">رمز عبور</label>
      <input id="p" name="password" type="password" required autocomplete="current-password">
    </div>

    <button class="btn btn-primary btn-block btn-lg" type="submit">ورود</button>

    <p class="sub mt-4" style="margin-bottom:0">
      اگر رمز عبور خود را فراموش کرده‌اید با مدیر سیستم تماس بگیرید.
    </p>
  </form>
</div>
</body>
</html>
