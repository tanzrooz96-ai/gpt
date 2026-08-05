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
    $result = Auth::attempt(
        (string)input('username', ''),
        (string)($_POST['password'] ?? ''),
        !empty($_POST['remember'])
    );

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
<html lang="fa" dir="rtl" data-theme="<?= e(currentTheme()) ?>">
<head>
<meta charset="utf-8">
<title>ورود — <?= e(App::get('company_name', 'سامانه پخش')) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="<?= e(themeColor()) ?>" id="metaThemeColor">
<meta name="color-scheme" content="light dark">
<link rel="manifest" href="<?= e(url('manifest.php')) ?>">
<link rel="icon" href="<?= e(asset('icons/icon.svg')) ?>" type="image/svg+xml">
<?= themeBootScript() ?>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<div class="login-page">
  <form class="login-card" method="post" autocomplete="on" style="position:relative">
    <?= Csrf::field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">

    <button type="button" class="icon-btn theme-toggle" id="themeToggle"
            aria-label="تغییر تم روز و شب" title="تغییر تم روز و شب"
            style="position:absolute;top:16px;inset-inline-end:16px">
      <span class="sun"><?= icon('sun') ?></span>
      <span class="moon"><?= icon('moon') ?></span>
    </button>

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

    <label class="check mb-4" id="rememberBox">
      <input type="checkbox" name="remember" value="1" checked>
      <span>مرا به خاطر بسپار</span>
    </label>

    <button class="btn btn-primary btn-block btn-lg" type="submit">ورود</button>

    <p class="sub mt-4" style="margin-bottom:0">
      اگر رمز عبور خود را فراموش کرده‌اید با مدیر سیستم تماس بگیرید.
    </p>
    <p class="sub xsmall" style="margin-bottom:0">
      «مرا به خاطر بسپار» تا ۳۰ روز شما را وارد نگه می‌دارد. روی گوشی
      مشترک آن را بردارید.
    </p>
  </form>
</div>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
