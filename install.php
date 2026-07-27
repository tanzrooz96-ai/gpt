<?php
/**
 * نصب اولیه: ساخت جدول‌ها از database.sql + ساخت کاربر ادمین.
 * بعد از نصب موفق، این فایل خودش را قفل می‌کند (installed.lock).
 * روی cPanel: کافیست دیتابیس را در config/config.php تنظیم و این صفحه را باز کنید.
 */
require_once __DIR__ . '/config/config.php';

$lock = __DIR__ . '/config/installed.lock';
$msg = '';
$done = false;

if (is_file($lock)) {
    $msg = 'سیستم قبلاً نصب شده است. برای نصب مجدد فایل config/installed.lock را حذف کنید.';
    $done = true;
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $adminUser = trim((string) ($_POST['admin_user'] ?? ''));
    $adminPass = (string) ($_POST['admin_pass'] ?? '');
    $adminName = trim((string) ($_POST['admin_name'] ?? ''));

    if ($adminUser === '' || mb_strlen($adminPass) < 6 || $adminName === '') {
        $msg = 'همه‌ی فیلدها الزامی است و رمز باید حداقل ۶ کاراکتر باشد.';
    } else {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
            $sql = file_get_contents(__DIR__ . '/database.sql');
            $pdo->exec($sql);

            $st = $pdo->prepare('INSERT INTO users (username, password_hash, full_name, role) VALUES (?,?,?,?)
                                 ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), full_name = VALUES(full_name), role = VALUES(role), is_active = 1');
            $st->execute([$adminUser, password_hash($adminPass, PASSWORD_DEFAULT), $adminName, 'admin']);

            file_put_contents($lock, date('c'));
            $msg = 'نصب با موفقیت انجام شد! اکنون می‌توانید وارد شوید.';
            $done = true;
        } catch (PDOException $e) {
            $msg = 'خطا در نصب: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>نصب سیستم پخش</title>
<script>
(function(){try{if(localStorage.getItem('pakhsh_theme')==='light'){document.documentElement.setAttribute('data-theme','light');}}catch(e){}})();
</script>
<link rel="stylesheet" href="<?= htmlspecialchars(BASE_URL) ?>/assets/css/app.css?v=2">
</head>
<body>
<div class="login-wrap">
  <div class="card glass login-card">
    <div class="login-title">نصب اولیه سیستم</div>
    <div class="login-sub">ساخت جدول‌ها و کاربر ادمین</div>
    <?php if ($msg): ?>
      <div class="badge <?= $done ? 'badge-green' : 'badge-red' ?>" style="display:block;text-align:center;padding:9px;margin-bottom:14px;font-size:.82rem"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>
    <?php if ($done): ?>
      <a class="btn btn-primary btn-block" href="<?= htmlspecialchars(BASE_URL) ?>/login.php">رفتن به صفحه ورود</a>
    <?php else: ?>
    <form method="post">
      <div class="field">
        <label>نام کاربری ادمین</label>
        <input class="input" type="text" name="admin_user" required dir="ltr" autocapitalize="none">
      </div>
      <div class="field">
        <label>رمز عبور (حداقل ۶ کاراکتر)</label>
        <input class="input" type="password" name="admin_pass" required dir="ltr">
      </div>
      <div class="field">
        <label>نام و نام خانوادگی</label>
        <input class="input" type="text" name="admin_name" required>
      </div>
      <button class="btn btn-primary btn-block" type="submit">نصب</button>
    </form>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
