<?php
/** مدیریت کاربران — ساخت، ویرایش، تعیین نقش، فعال/غیرفعال. */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/layout.php';

Auth::requireCan('admin.users');

$me = (int)Auth::id();

if (isPost()) {
    Csrf::verify();
    $action = (string)input('action', '');
    $now    = date('Y-m-d H:i:s');

    if ($action === 'save') {
        $id       = inputInt('id', 0);
        $username = trim((string)input('username', ''));
        $fullName = trim((string)input('full_name', ''));
        $role     = (string)input('role', Auth::EMPLOYEE);
        $phone    = trim((string)input('phone', ''));
        $password = (string)($_POST['password'] ?? '');

        if (!isset(Auth::ROLE_LABELS[$role])) {
            flash('error', 'نقش انتخاب‌شده نامعتبر است.');
        } elseif ($fullName === '') {
            flash('error', 'نام و نام خانوادگی الزامی است.');
        } elseif ($id === 0 && !preg_match('/^[A-Za-z0-9_.-]{3,64}$/', $username)) {
            flash('error', 'نام کاربری فقط حروف انگلیسی، عدد و - _ . و بین ۳ تا ۶۴ کاراکتر.');
        } elseif ($id === 0 && mb_strlen($password) < 8) {
            flash('error', 'رمز عبور باید حداقل ۸ کاراکتر باشد.');
        } elseif ($password !== '' && mb_strlen($password) < 8) {
            flash('error', 'رمز عبور جدید باید حداقل ۸ کاراکتر باشد.');
        } else {
            $data = [
                'full_name'  => mb_substr($fullName, 0, 120, 'UTF-8'),
                'role'       => $role,
                'phone'      => $phone === '' ? null : mb_substr(Jalali::enDigits($phone), 0, 20, 'UTF-8'),
                'updated_at' => $now,
            ];

            if ($id > 0) {
                // ادمین نمی‌تواند نقش خودش را پایین بیاورد و خود را از سیستم بیرون کند
                if ($id === $me && $role !== Auth::ADMIN) {
                    flash('error', 'نمی‌توانید نقش حساب خودتان را تغییر دهید.');
                    redirect('admin/users.php');
                }
                if ($password !== '') {
                    $data['password_hash']  = password_hash($password, PASSWORD_DEFAULT);
                    $data['must_change_pw'] = 1;
                    Auth::revokeAllRememberTokens($id);
                }
                DB::update('users', $data, 'id = ?', [$id]);
                Audit::log('user_update', 'user', $id, ['name' => $fullName, 'role' => $role]);
                flash('success', 'کاربر به‌روز شد.');
            } else {
                if (DB::scalar('SELECT id FROM users WHERE username = ?', [$username])) {
                    flash('error', 'این نام کاربری قبلاً استفاده شده است.');
                } else {
                    $data['username']       = $username;
                    $data['password_hash']  = password_hash($password, PASSWORD_DEFAULT);
                    $data['must_change_pw'] = 1;
                    $data['is_active']      = 1;
                    $data['created_at']     = $now;
                    $newId = DB::insert('users', $data);
                    Audit::log('user_create', 'user', $newId, ['username' => $username, 'role' => $role]);
                    flash('success', 'کاربر «' . $fullName . '» ساخته شد.');
                }
            }
        }
    }

    if ($action === 'toggle') {
        $id = inputInt('id', 0);
        if ($id === $me) {
            flash('error', 'نمی‌توانید حساب خودتان را غیرفعال کنید.');
        } else {
            $u = DB::one('SELECT id, is_active, full_name FROM users WHERE id = ? LIMIT 1', [$id]);
            if ($u) {
                $new = (int)$u['is_active'] === 1 ? 0 : 1;
                DB::update('users', ['is_active' => $new, 'updated_at' => $now], 'id = ?', [$id]);
                if ($new === 0) {
                    // کاربر غیرفعال نباید با کوکی ماندگار دوباره وارد شود
                    Auth::revokeAllRememberTokens($id);
                }
                Audit::log('user_toggle', 'user', $id, ['name' => $u['full_name'], 'active' => $new]);
                flash('success', 'کاربر «' . $u['full_name'] . '» ' . ($new ? 'فعال' : 'غیرفعال') . ' شد.');
            }
        }
    }

    redirect('admin/users.php');
}

$pg    = paginate(50);
$total = (int)DB::scalar('SELECT COUNT(*) FROM users');
$users = DB::all(
    "SELECT id, username, full_name, role, phone, is_active, last_login_at, created_at
     FROM users ORDER BY is_active DESC, role, full_name
     LIMIT {$pg['perPage']} OFFSET {$pg['offset']}"
);

$actions = '<button type="button" class="icon-btn" id="btnAdd" aria-label="کاربر جدید">' . icon('plus') . '</button>';
layout_header('مدیریت کاربران', ['back' => 'admin/', 'actions' => $actions, 'sub' => faNum($total) . ' کاربر']);
?>

<div class="card flush">
  <?php foreach ($users as $u): ?>
    <div class="list-row" style="<?= (int)$u['is_active'] === 0 ? 'opacity:.5' : '' ?>">
      <span class="avatar <?= $u['role'] === 'admin' ? 'gold' : ($u['role'] === 'supervisor' ? 'teal' : '') ?>">
        <?= e(mb_substr($u['full_name'], 0, 1, 'UTF-8')) ?>
      </span>
      <span class="main">
        <span class="title"><?= e($u['full_name']) ?>
          <?php if ((int)$u['id'] === $me): ?><span class="badge gold plain">شما</span><?php endif; ?>
        </span>
        <span class="meta">
          <span dir="ltr"><?= e($u['username']) ?></span>
          <span><?= e(Auth::ROLE_LABELS[$u['role']]) ?></span>
          <?php if ($u['last_login_at']): ?>
            <span>ورود: <?= e(Jalali::ago($u['last_login_at'])) ?></span>
          <?php else: ?>
            <span class="faint">هرگز وارد نشده</span>
          <?php endif; ?>
        </span>
      </span>
      <span class="trail" style="display:flex;gap:6px">
        <button type="button" class="icon-btn btn-edit"
                data-id="<?= (int)$u['id'] ?>" data-username="<?= e($u['username']) ?>"
                data-name="<?= e($u['full_name']) ?>" data-role="<?= e($u['role']) ?>"
                data-phone="<?= e($u['phone']) ?>" aria-label="ویرایش"><?= icon('edit') ?></button>
        <?php if ((int)$u['id'] !== $me): ?>
          <form method="post" style="display:inline">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="toggle">
            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <button type="submit" class="icon-btn"
                    title="<?= (int)$u['is_active'] === 1 ? 'غیرفعال کردن' : 'فعال کردن' ?>"
                    aria-label="<?= (int)$u['is_active'] === 1 ? 'غیرفعال کردن' : 'فعال کردن' ?>">
              <?= icon((int)$u['is_active'] === 1 ? 'lock' : 'check') ?>
            </button>
          </form>
        <?php endif; ?>
      </span>
    </div>
  <?php endforeach; ?>
</div>

<?= renderPagination($total, $pg['page'], $pg['perPage']) ?>

<div class="modal-backdrop" id="userModal" role="dialog" aria-modal="true" aria-labelledby="uTitle">
  <form class="modal" method="post" data-once>
    <?= Csrf::field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" id="uId" value="0">
    <div class="modal-grip"></div>
    <div class="modal-head">
      <h3 id="uTitle">کاربر جدید</h3>
      <button type="button" class="icon-btn" data-close aria-label="بستن"><?= icon('x') ?></button>
    </div>
    <div class="modal-body">
      <div class="field">
        <label for="uName">نام و نام خانوادگی <span class="req">*</span></label>
        <input id="uName" name="full_name" required maxlength="120">
      </div>
      <div class="field" id="usernameField">
        <label for="uUsername">نام کاربری <span class="req">*</span></label>
        <input id="uUsername" name="username" dir="ltr" style="text-align:left" maxlength="64">
        <div class="hint">بعد از ساخت قابل تغییر نیست.</div>
      </div>
      <div class="field">
        <label for="uRole">نقش <span class="req">*</span></label>
        <select id="uRole" name="role" required>
          <?php foreach (Auth::ROLE_LABELS as $k => $label): ?>
            <option value="<?= e($k) ?>"><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="hint">کارمند فقط داده خودش را می‌بیند. سرپرست گزارش‌ها را می‌بیند و وضعیت سفارش را تغییر می‌دهد.</div>
      </div>
      <div class="field">
        <label for="uPhone">تلفن</label>
        <input id="uPhone" name="phone" type="tel" maxlength="20" dir="ltr" style="text-align:left">
      </div>
      <div class="field">
        <label for="uPass">رمز عبور <span class="req" id="passReq">*</span></label>
        <input id="uPass" name="password" type="password" minlength="8" autocomplete="new-password">
        <div class="hint" id="passHint">حداقل ۸ کاراکتر.</div>
      </div>
    </div>
    <div class="modal-foot">
      <button type="button" class="btn btn-ghost" data-close>انصراف</button>
      <button type="submit" class="btn btn-primary">ذخیره</button>
    </div>
  </form>
</div>

<script<?= nonceAttr() ?>>
(() => {
  const modal = document.getElementById('userModal');

  function openFor(d) {
    document.getElementById('uTitle').textContent = d ? 'ویرایش کاربر' : 'کاربر جدید';
    document.getElementById('uId').value       = d ? d.id : 0;
    document.getElementById('uName').value     = d ? d.name : '';
    document.getElementById('uUsername').value = d ? d.username : '';
    document.getElementById('uRole').value     = d ? d.role : 'employee';
    document.getElementById('uPhone').value    = d ? (d.phone || '') : '';
    document.getElementById('uPass').value     = '';

    const uf = document.getElementById('usernameField');
    uf.style.display = d ? 'none' : '';
    document.getElementById('uUsername').required = !d;
    document.getElementById('uPass').required = !d;
    document.getElementById('passReq').style.display = d ? 'none' : '';
    document.getElementById('passHint').textContent = d
      ? 'برای تغییر رمز پر کنید؛ خالی بگذارید تا رمز فعلی بماند.'
      : 'حداقل ۸ کاراکتر.';

    modal.querySelector('form').dataset.submitted = '';
    const b = modal.querySelector('[type=submit]');
    b.disabled = false; b.textContent = 'ذخیره';
    App.openModal(modal);
  }

  document.getElementById('btnAdd').addEventListener('click', () => openFor(null));
  document.querySelectorAll('.btn-edit').forEach(b => b.addEventListener('click', () => openFor(b.dataset)));
})();
</script>

<?php layout_footer();
