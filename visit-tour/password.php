<?php
require __DIR__ . '/config.php';
require_login();

$me = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $old = $_POST['old_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $new2 = $_POST['new_password2'] ?? '';

    $st = db()->prepare('SELECT password FROM users WHERE id = ?');
    $st->execute([$me['id']]);
    $hash = $st->fetchColumn();

    if (!password_verify($old, $hash)) {
        flash_set('error', 'رمز فعلی اشتباه است.');
    } elseif (strlen($new) < 4) {
        flash_set('error', 'رمز جدید باید حداقل ۴ حرف باشد.');
    } elseif ($new !== $new2) {
        flash_set('error', 'تکرار رمز جدید مطابقت ندارد.');
    } else {
        db()->prepare('UPDATE users SET password = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), $me['id']]);
        log_activity('password_change', 'تغییر رمز عبور');
        flash_set('ok', 'رمز عبور با موفقیت تغییر کرد.');
        redirect('index.php');
    }
    redirect('password.php');
}

page_head('تغییر رمز عبور');
?>

<div class="page-title"><h1>🔑 تغییر رمز عبور</h1></div>

<div class="card" style="max-width:480px">
    <form method="post" autocomplete="off">
        <?= csrf_field() ?>
        <label>رمز فعلی</label>
        <input type="password" name="old_password" required>
        <label>رمز جدید</label>
        <input type="password" name="new_password" required minlength="4">
        <label>تکرار رمز جدید</label>
        <input type="password" name="new_password2" required minlength="4">
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">ذخیره رمز جدید</button>
            <a href="index.php" class="btn btn-light">انصراف</a>
        </div>
    </form>
</div>

<?php page_foot('account'); ?>
