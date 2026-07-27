<?php
/** خطای غیرمنتظره — بدون افشای جزئیات به کاربر */
declare(strict_types=1);
?><!doctype html>
<html lang="fa" dir="rtl" data-theme="<?= htmlspecialchars(currentTheme(), ENT_QUOTES, 'UTF-8') ?>">
<head>
<meta charset="utf-8">
<title>خطای سیستم</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="<?= htmlspecialchars(url('assets/css/app.css'), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<div class="login-page">
  <div class="login-card center">
    <h2>خطای غیرمنتظره</h2>
    <p class="faint">مشکلی پیش آمد و برای مدیر سیستم ثبت شد. لطفاً دوباره تلاش کنید.</p>
    <a class="btn btn-primary btn-block mt-4" href="<?= htmlspecialchars(url(''), ENT_QUOTES, 'UTF-8') ?>">بازگشت به صفحه اصلی</a>
  </div>
</div>
</body>
</html>
