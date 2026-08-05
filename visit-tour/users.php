<?php
require __DIR__ . '/config.php';
require_admin();

$me = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = ($_POST['role'] ?? 'visitor') === 'admin' ? 'admin' : 'visitor';

        if ($name === '' || $username === '' || strlen($password) < 4) {
            flash_set('error', 'نام، نام کاربری و رمز (حداقل ۴ حرف) الزامی است.');
        } else {
            try {
                db()->prepare('INSERT INTO users (username, password, name, role, created_at) VALUES (?,?,?,?,?)')
                    ->execute([$username, password_hash($password, PASSWORD_DEFAULT), $name, $role, now()]);
                log_activity('user_add', 'ساخت کاربر: ' . $name . ' (' . $username . ')');
                flash_set('ok', 'کاربر «' . $name . '» ساخته شد.');
            } catch (PDOException $e) {
                flash_set('error', 'این نام کاربری قبلاً ثبت شده است.');
            }
        }
        redirect('users.php');
    }

    if ($action === 'toggle') {
        $id = (int)$_POST['id'];
        if ($id !== (int)$me['id']) {
            db()->prepare('UPDATE users SET active = 1 - active WHERE id = ?')->execute([$id]);
            log_activity('user_edit', 'تغییر وضعیت کاربر #' . $id);
            flash_set('ok', 'وضعیت کاربر تغییر کرد.');
        } else {
            flash_set('error', 'نمی‌توانید حساب خودتان را غیرفعال کنید.');
        }
        redirect('users.php');
    }

    if ($action === 'reset_pass') {
        $id = (int)$_POST['id'];
        $password = $_POST['password'] ?? '';
        if (strlen($password) < 4) {
            flash_set('error', 'رمز جدید باید حداقل ۴ حرف باشد.');
        } else {
            db()->prepare('UPDATE users SET password = ? WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
            log_activity('user_edit', 'تغییر رمز کاربر #' . $id);
            flash_set('ok', 'رمز عبور کاربر تغییر کرد.');
        }
        redirect('users.php');
    }

    if ($action === 'delete') {
        $id = (int)$_POST['id'];
        if ($id === (int)$me['id']) {
            flash_set('error', 'نمی‌توانید حساب خودتان را حذف کنید.');
        } else {
            $hasData = (int)db()->query("SELECT COUNT(*) FROM tour_sessions WHERE user_id = $id")->fetchColumn();
            if ($hasData > 0) {
                flash_set('error', 'این کاربر سابقه تور دارد؛ به‌جای حذف، غیرفعالش کنید تا گزارش‌ها حفظ شود.');
            } else {
                db()->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
                log_activity('user_edit', 'حذف کاربر #' . $id);
                flash_set('ok', 'کاربر حذف شد.');
            }
        }
        redirect('users.php');
    }
}

$users = db()->query('SELECT * FROM users ORDER BY role, name')->fetchAll();

page_head('کاربران', 'users');
?>

<div class="page-title"><h1>👥 کاربران <span class="badge"><?= count($users) ?></span></h1></div>

<div class="card">
    <h2>➕ ساخت کاربر جدید (ویزیتور / راننده / مدیر)</h2>
    <form method="post" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <div class="grid-2">
            <div>
                <label>نام و نام خانوادگی <span class="req">*</span></label>
                <input type="text" name="name" required placeholder="مثلاً: علی رضایی">
            </div>
            <div>
                <label>نام کاربری <span class="req">*</span></label>
                <input type="text" name="username" required placeholder="مثلاً: ali" autocomplete="off">
            </div>
        </div>
        <div class="grid-2">
            <div>
                <label>رمز عبور <span class="req">*</span></label>
                <input type="text" name="password" required minlength="4" autocomplete="new-password">
            </div>
            <div>
                <label>نقش</label>
                <select name="role">
                    <option value="visitor">ویزیتور / راننده</option>
                    <option value="admin">مدیر</option>
                </select>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">ساخت کاربر</button>
    </form>
</div>

<div class="card">
    <h2>لیست کاربران</h2>
    <div class="list">
    <?php foreach ($users as $u): ?>
        <div class="list-item">
            <div class="list-main">
                <strong><?= esc($u['name']) ?></strong>
                <span class="chip"><?= $u['role'] === 'admin' ? '🛡 مدیر' : '🚶 ویزیتور' ?></span>
                <?php if (!(int)$u['active']): ?><span class="chip chip-bad">غیرفعال</span><?php endif; ?>
                <div class="meta">
                    <span class="chip">👤 <?= esc($u['username']) ?></span>
                    <span class="chip">آخرین ورود: <?= jdate($u['last_login']) ?></span>
                </div>
            </div>
            <div class="list-actions">
                <?php if ((int)$u['id'] !== (int)$me['id']): ?>
                <form method="post" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle">
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-light"><?= (int)$u['active'] ? 'غیرفعال کن' : 'فعال کن' ?></button>
                </form>
                <form method="post" class="inline" onsubmit="var p=prompt('رمز جدید برای <?= esc($u['name']) ?>:'); if(!p) return false; this.password.value=p; return true;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reset_pass">
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <input type="hidden" name="password" value="">
                    <button type="submit" class="btn btn-sm btn-teal">تغییر رمز</button>
                </form>
                <form method="post" class="inline" onsubmit="return confirm('کاربر «<?= esc($u['name']) ?>» حذف شود؟')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-danger">حذف</button>
                </form>
                <?php else: ?>
                    <span class="chip">حساب شما</span>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
    </div>
</div>

<?php page_foot('users'); ?>
