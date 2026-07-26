<?php
require __DIR__ . '/config.php';

if (current_user()) {
    redirect('index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $st = db()->prepare('SELECT * FROM users WHERE username = ?');
    $st->execute([$username]);
    $user = $st->fetch();

    if ($user && password_verify($password, $user['password'])) {
        if (!(int)$user['active']) {
            $error = 'حساب کاربری شما غیرفعال شده است. با مدیر تماس بگیرید.';
        } else {
            $_SESSION['user'] = [
                'id' => (int)$user['id'],
                'username' => $user['username'],
                'name' => $user['name'],
                'role' => $user['role'],
            ];
            db()->prepare('UPDATE users SET last_login = ? WHERE id = ?')->execute([now(), $user['id']]);
            log_activity('login', 'ورود به سیستم');
            redirect('index.php');
        }
    } else {
        $error = 'نام کاربری یا رمز عبور اشتباه است.';
    }
}

page_head('ورود');
?>
<div class="login-wrap">
    <div class="card login-card">
        <div class="login-logo">🚚</div>
        <h1 class="login-title"><?= APP_NAME ?></h1>
        <p class="muted center">برای ادامه وارد حساب کاربری خود شوید</p>
        <?php if ($error): ?>
            <div class="flash flash-error"><?= esc($error) ?></div>
        <?php endif; ?>
        <form method="post" autocomplete="off">
            <?= csrf_field() ?>
            <label>نام کاربری</label>
            <input type="text" name="username" required autofocus value="<?= esc($_POST['username'] ?? '') ?>">
            <label>رمز عبور</label>
            <input type="password" name="password" required>
            <button type="submit" class="btn btn-primary btn-block">ورود</button>
        </form>
    </div>
</div>
<?php page_foot(); ?>
