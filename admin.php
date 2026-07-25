<?php
require_once __DIR__ . '/includes/header.php';
$u = require_role('admin');

$tabs = [
    'users'    => 'کاربران',
    'logins'   => 'لاگ ورود',
    'events'   => 'رویدادها',
    'settings' => 'تنظیمات',
    'backup'   => 'بک‌آپ',
];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'users';

page_header('پنل مدیریت', ['nav' => 'admin']);
?>

<div class="seg mb" style="overflow-x:auto">
<?php foreach ($tabs as $k => $fa): ?>
  <a class="<?= $tab === $k ? 'on' : '' ?>" href="?tab=<?= $k ?>"><?= $fa ?></a>
<?php endforeach; ?>
</div>

<div class="row mb">
  <a class="btn btn-sm btn-ghost" href="<?= BASE_URL ?>/products.php"><svg class="ic"><use href="#i-box"/></svg> کالاها</a>
  <a class="btn btn-sm btn-ghost" href="<?= BASE_URL ?>/customers.php"><svg class="ic"><use href="#i-users"/></svg> مشتریان</a>
  <a class="btn btn-sm btn-ghost" href="<?= BASE_URL ?>/orders.php"><svg class="ic"><use href="#i-list"/></svg> فاکتورها</a>
</div>

<?php /* ================= کاربران ================= */ ?>
<?php if ($tab === 'users'):
    $users = qAll('SELECT id, username, full_name, role, is_active, created_at FROM users ORDER BY is_active DESC, role, full_name');
?>
<button class="btn btn-primary btn-block mb" id="add-user"><svg class="ic"><use href="#i-plus"/></svg> کاربر جدید</button>
<?php foreach ($users as $usr): ?>
<div class="list-item glass" style="<?= $usr['is_active'] ? '' : 'opacity:.5' ?>">
  <div class="grow">
    <div class="list-title"><?= h($usr['full_name']) ?>
      <span class="badge <?= $usr['role'] === 'admin' ? 'badge-gold' : ($usr['role'] === 'supervisor' ? 'badge-sent' : 'badge-muted') ?>"><?= ROLE_FA[$usr['role']] ?></span>
    </div>
    <div class="list-sub num"><?= h($usr['username']) ?> · عضویت <?= jdate_short($usr['created_at']) ?><?= $usr['is_active'] ? '' : ' · غیرفعال' ?></div>
  </div>
  <button class="icon-btn" aria-label="ویرایش"
          data-user='<?= h(json_encode(['id' => (int) $usr['id'], 'username' => $usr['username'], 'full_name' => $usr['full_name'], 'role' => $usr['role']], JSON_UNESCAPED_UNICODE)) ?>'>
    <svg class="ic"><use href="#i-edit"/></svg>
  </button>
  <?php if ((int) $usr['id'] !== $u['id']): ?>
  <button class="btn btn-sm <?= $usr['is_active'] ? 'btn-ghost' : 'btn-teal' ?>" data-utoggle="<?= (int) $usr['id'] ?>">
    <?= $usr['is_active'] ? 'غیرفعال' : 'فعال' ?>
  </button>
  <?php endif; ?>
</div>
<?php endforeach; ?>

<script>
function userForm(usr) {
  usr = usr || {};
  var wrap = document.createElement('div');
  wrap.innerHTML = '<h3>' + (usr.id ? 'ویرایش کاربر' : 'کاربر جدید') + '</h3>' +
    '<div class="field"><label>نام کاربری (لاتین)</label><input class="input input-num" id="uf-username" dir="ltr" autocapitalize="none" value="' + (usr.username || '') + '"></div>' +
    '<div class="field"><label>نام و نام خانوادگی</label><input class="input" id="uf-name" value="' + (usr.full_name || '').replace(/"/g, '&quot;') + '"></div>' +
    '<div class="field"><label>نقش</label><select class="input" id="uf-role">' +
    '<option value="employee">کارمند</option><option value="supervisor">سرپرست</option><option value="admin">ادمین</option></select></div>' +
    '<div class="field"><label>' + (usr.id ? 'رمز جدید (خالی = بدون تغییر)' : 'رمز عبور (حداقل ۶ کاراکتر)') + '</label>' +
    '<input class="input" type="password" id="uf-pass" dir="ltr"></div>' +
    '<div class="modal-actions"><button class="btn btn-ghost" data-no>انصراف</button>' +
    '<button class="btn btn-primary" data-yes>ذخیره</button></div>';
  var m = App.openModal(wrap);
  if (usr.role) wrap.querySelector('#uf-role').value = usr.role;
  wrap.querySelector('[data-no]').addEventListener('click', function () { m.close(); });
  wrap.querySelector('[data-yes]').addEventListener('click', function () {
    App.api('/api/admin.php', { json: {
      action: 'user_save', id: usr.id || 0,
      username: wrap.querySelector('#uf-username').value.trim(),
      full_name: wrap.querySelector('#uf-name').value.trim(),
      role: wrap.querySelector('#uf-role').value,
      password: wrap.querySelector('#uf-pass').value
    }}).then(function () { location.reload(); })
      .catch(function (err) { App.toast(err.message, 'err'); });
  });
}
document.getElementById('add-user').addEventListener('click', function () { userForm(); });
document.addEventListener('click', function (e) {
  var ed = e.target.closest('[data-user]');
  if (ed) { userForm(JSON.parse(ed.dataset.user)); return; }
  var tg = e.target.closest('[data-utoggle]');
  if (tg) {
    App.confirm('وضعیت این کاربر تغییر کند؟').then(function (yes) {
      if (!yes) return;
      App.api('/api/admin.php', { json: { action: 'user_toggle', id: parseInt(tg.dataset.utoggle, 10) } })
        .then(function () { location.reload(); })
        .catch(function (err) { App.toast(err.message, 'err'); });
    });
  }
});
</script>
<?php endif; ?>

<?php /* ================= لاگ ورود ================= */ ?>
<?php if ($tab === 'logins'):
    [$page, $pp, $off] = paginate(30);
    $total = (int) qVal('SELECT COUNT(*) FROM login_logs', [], 0);
    $rows = qAll("SELECT ll.*, us.full_name FROM login_logs ll
                  LEFT JOIN users us ON us.id = ll.user_id
                  ORDER BY ll.id DESC LIMIT $pp OFFSET $off");
?>
<div class="table-wrap glass">
<table class="tbl">
  <thead><tr><th>کاربر</th><th>نتیجه</th><th>IP</th><th>زمان</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= h($r['full_name'] ?? '') ?><div class="meta"><?= h($r['username']) ?></div></td>
      <td><span class="badge <?= $r['success'] ? 'badge-green' : 'badge-red' ?>"><?= $r['success'] ? 'موفق' : 'ناموفق' ?></span></td>
      <td class="num" dir="ltr"><?= h($r['ip']) ?></td>
      <td class="num"><?= jdate_full($r['created_at']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<div class="pager">
  <?php if ($page > 1): ?><a class="btn btn-sm btn-ghost" href="?tab=logins&page=<?= $page - 1 ?>">قبلی</a><?php endif; ?>
  <span class="num">صفحه <?= fa_digits($page) ?> از <?= fa_digits(max(1, (int) ceil($total / $pp))) ?></span>
  <?php if ($off + $pp < $total): ?><a class="btn btn-sm btn-ghost" href="?tab=logins&page=<?= $page + 1 ?>">بعدی</a><?php endif; ?>
</div>
<?php endif; ?>

<?php /* ================= رویدادها ================= */ ?>
<?php if ($tab === 'events'):
    [$page, $pp, $off] = paginate(30);
    $level = in_array($_GET['level'] ?? '', ['info', 'warning', 'error'], true) ? $_GET['level'] : '';
    $w = $level ? 'WHERE el.level = ?' : '';
    $params = $level ? [$level] : [];
    $total = (int) qVal("SELECT COUNT(*) FROM event_logs el $w", $params, 0);
    $rows = qAll("SELECT el.*, us.full_name FROM event_logs el
                  LEFT JOIN users us ON us.id = el.user_id
                  $w ORDER BY el.id DESC LIMIT $pp OFFSET $off", $params);
?>
<div class="seg mb">
  <a class="<?= $level === '' ? 'on' : '' ?>" href="?tab=events">همه</a>
  <a class="<?= $level === 'info' ? 'on' : '' ?>" href="?tab=events&level=info">اطلاع</a>
  <a class="<?= $level === 'warning' ? 'on' : '' ?>" href="?tab=events&level=warning">هشدار</a>
  <a class="<?= $level === 'error' ? 'on' : '' ?>" href="?tab=events&level=error">خطا</a>
</div>
<?php foreach ($rows as $r): ?>
<div class="list-item glass">
  <svg class="ic <?= $r['level'] === 'error' ? 'accent-red' : ($r['level'] === 'warning' ? 'accent-amber' : 'accent-teal') ?>">
    <use href="#i-<?= $r['level'] === 'info' ? 'check' : 'alert' ?>"/></svg>
  <div class="grow">
    <div class="list-title" style="font-size:.85rem"><?= h($r['message']) ?></div>
    <div class="list-sub num"><?= h($r['event']) ?> · <?= h($r['full_name'] ?? 'سیستم') ?> · <?= jdate_full($r['created_at']) ?></div>
  </div>
</div>
<?php endforeach; ?>
<?php if (!$rows): ?><div class="card glass empty-state"><p>رویدادی نیست.</p></div><?php endif; ?>
<div class="pager">
  <?php if ($page > 1): ?><a class="btn btn-sm btn-ghost" href="?tab=events&level=<?= $level ?>&page=<?= $page - 1 ?>">قبلی</a><?php endif; ?>
  <span class="num">صفحه <?= fa_digits($page) ?> از <?= fa_digits(max(1, (int) ceil($total / $pp))) ?></span>
  <?php if ($off + $pp < $total): ?><a class="btn btn-sm btn-ghost" href="?tab=events&level=<?= $level ?>&page=<?= $page + 1 ?>">بعدی</a><?php endif; ?>
</div>
<?php endif; ?>

<?php /* ================= تنظیمات ================= */ ?>
<?php if ($tab === 'settings'):
    $s = settings_all();
    $tiers = json_decode($s['commission_tiers'] ?? '[]', true) ?: [];
?>
<div class="card glass mb">
  <h3 style="font-size:.95rem;margin-bottom:12px">عمومی</h3>
  <div class="field"><label>نام شرکت</label>
    <input class="input" id="s-company" value="<?= h($s['company_name'] ?? '') ?>"></div>
  <div class="field"><label>توکن کرانِ وب (برای بک‌آپ شبانه از طریق URL — خالی = فقط CLI)</label>
    <input class="input input-num" id="s-cron" dir="ltr" value="<?= h($s['cron_token'] ?? '') ?>"></div>
</div>

<div class="card glass mb">
  <h3 style="font-size:.95rem;margin-bottom:12px">پورسانت</h3>
  <div class="field"><label>روش محاسبه</label>
    <select class="input" id="s-cmode">
      <option value="flat" <?= ($s['commission_mode'] ?? '') === 'flat' ? 'selected' : '' ?>>نرخ ثابت به‌ازای هر امتیاز</option>
      <option value="tiered" <?= ($s['commission_mode'] ?? '') === 'tiered' ? 'selected' : '' ?>>جدول پله‌ای</option>
    </select></div>
  <div class="field"><label>نرخ ثابت (تومان به‌ازای هر امتیاز)</label>
    <input class="input input-num" id="s-crate" data-money inputmode="numeric" value="<?= h($s['commission_rate'] ?? '0') ?>"></div>
  <div class="field"><label>پله‌ها (از امتیازِ X به بالا، نرخ Y)</label>
    <div id="tier-rows"></div>
    <button class="btn btn-sm btn-ghost" id="tier-add" type="button">+ پله‌ی جدید</button>
  </div>
</div>

<div class="card glass mb">
  <h3 style="font-size:.95rem;margin-bottom:12px">حدود فروش (اختیاری)</h3>
  <label class="row mb" style="cursor:pointer">
    <input type="checkbox" id="s-limits" <?= ($s['limits_enabled'] ?? '0') === '1' ? 'checked' : '' ?>>
    <span>فعال‌سازی کف قیمت و سقف تخفیف (عبور = نیاز به تایید سرپرست)</span>
  </label>
  <div class="field"><label>کف حداقل قیمت فروش هر واحد (تومان)</label>
    <input class="input input-num" id="s-minprice" data-money inputmode="numeric" value="<?= h($s['limit_min_unit_price'] ?? '0') ?>"></div>
  <div class="field"><label>سقف تخفیف هر فاکتور بدون تایید (تومان)</label>
    <input class="input input-num" id="s-maxdisc" data-money inputmode="numeric" value="<?= h($s['limit_max_discount'] ?? '0') ?>"></div>
</div>

<div class="card glass mb">
  <h3 style="font-size:.95rem;margin-bottom:12px">فعال/غیرفعال‌سازی بخش‌ها</h3>
  <?php foreach (WORK_TYPES as $t => $wt): ?>
  <label class="row" style="cursor:pointer;padding:7px 0">
    <input type="checkbox" class="s-feature" data-key="feature_work_<?= $t ?>" <?= ($s['feature_work_' . $t] ?? '1') === '1' ? 'checked' : '' ?>>
    <span><?= h($wt['title']) ?></span>
  </label>
  <?php endforeach; ?>
  <label class="row" style="cursor:pointer;padding:7px 0">
    <input type="checkbox" class="s-feature" data-key="feature_reports" <?= ($s['feature_reports'] ?? '1') === '1' ? 'checked' : '' ?>>
    <span>بخش گزارش‌ها</span>
  </label>
</div>

<button class="btn btn-primary btn-block" id="s-save">ذخیره‌ی تنظیمات</button>

<script>
var tiers = <?= json_encode(array_values($tiers)) ?>;
function renderTiers() {
  var box = document.getElementById('tier-rows');
  box.innerHTML = '';
  tiers.forEach(function (t, i) {
    var row = document.createElement('div');
    row.className = 'row mb';
    row.innerHTML = '<input class="input input-num grow" placeholder="از امتیاز" inputmode="numeric" value="' + (t.from || 0) + '" data-tf="' + i + '">' +
      '<input class="input input-num grow" placeholder="نرخ (تومان)" inputmode="numeric" value="' + (t.rate || 0) + '" data-tr="' + i + '">' +
      '<button class="icon-btn" type="button" data-tdel="' + i + '"><svg class="ic"><use href="#i-x"/></svg></button>';
    box.appendChild(row);
  });
}
renderTiers();
document.getElementById('tier-add').addEventListener('click', function () {
  tiers.push({ from: 0, rate: 0 });
  renderTiers();
});
document.addEventListener('click', function (e) {
  var del = e.target.closest('[data-tdel]');
  if (del) { tiers.splice(parseInt(del.dataset.tdel, 10), 1); renderTiers(); }
});
document.addEventListener('input', function (e) {
  if (e.target.dataset.tf !== undefined) tiers[e.target.dataset.tf].from = parseInt(Jalali.enDigits(e.target.value).replace(/\D/g, ''), 10) || 0;
  if (e.target.dataset.tr !== undefined) tiers[e.target.dataset.tr].rate = parseInt(Jalali.enDigits(e.target.value).replace(/\D/g, ''), 10) || 0;
});

document.getElementById('s-save').addEventListener('click', function () {
  var payload = {
    action: 'settings_save',
    company_name: document.getElementById('s-company').value.trim(),
    cron_token: document.getElementById('s-cron').value.trim(),
    commission_mode: document.getElementById('s-cmode').value,
    commission_rate: String(App.moneyValue(document.getElementById('s-crate'))),
    commission_tiers: JSON.stringify(tiers),
    limits_enabled: document.getElementById('s-limits').checked ? '1' : '0',
    limit_min_unit_price: String(App.moneyValue(document.getElementById('s-minprice'))),
    limit_max_discount: String(App.moneyValue(document.getElementById('s-maxdisc')))
  };
  document.querySelectorAll('.s-feature').forEach(function (cb) {
    payload[cb.dataset.key] = cb.checked ? '1' : '0';
  });
  App.api('/api/admin.php', { json: payload })
    .then(function () { App.toast('تنظیمات ذخیره شد', 'ok'); })
    .catch(function (err) { App.toast(err.message, 'err'); });
});
</script>
<?php endif; ?>

<?php /* ================= بک‌آپ ================= */ ?>
<?php if ($tab === 'backup'):
    $files = glob(BACKUP_DIR . '/backup-*.sql.gz') ?: [];
    rsort($files);
?>
<div class="card glass mb">
  <h3 style="font-size:.95rem;margin-bottom:8px">بک‌آپ کامل دیتابیس</h3>
  <p class="hint mb">بک‌آپ خودکار شبانه: در cPanel یک Cron Job بسازید:<br>
  <code dir="ltr" style="font-size:.72rem;display:block;background:rgba(8,14,26,.6);padding:8px;border-radius:8px;margin-top:6px;overflow-x:auto">0 2 * * * /usr/local/bin/php <?= h(APP_ROOT) ?>/cron/backup.php</code></p>
  <button class="btn btn-primary btn-block" id="backup-now"><svg class="ic"><use href="#i-download"/></svg> بک‌آپ دستی الان</button>
</div>

<h2 class="section-title">بک‌آپ‌های موجود (<?= fa_digits(count($files)) ?>)</h2>
<?php foreach (array_slice($files, 0, 30) as $f): $name = basename($f); ?>
<div class="list-item glass">
  <svg class="ic accent-teal"><use href="#i-shield"/></svg>
  <div class="grow">
    <div class="list-title num" dir="ltr" style="text-align:right;font-size:.82rem"><?= h($name) ?></div>
    <div class="list-sub num"><?= fa_digits(round(filesize($f) / 1024)) ?> کیلوبایت</div>
  </div>
  <a class="btn btn-sm btn-ghost" href="<?= BASE_URL ?>/api/admin.php?action=download_backup&file=<?= urlencode($name) ?>">دانلود</a>
</div>
<?php endforeach; ?>
<?php if (!$files): ?><div class="card glass empty-state"><p>هنوز بک‌آپی گرفته نشده.</p></div><?php endif; ?>

<script>
document.getElementById('backup-now').addEventListener('click', function () {
  var b = this;
  b.disabled = true;
  b.textContent = 'در حال ساخت بک‌آپ…';
  App.api('/api/admin.php', { json: { action: 'backup_now' } })
    .then(function (res) {
      App.toast('بک‌آپ ساخته شد: ' + res.file, 'ok');
      setTimeout(function () { location.reload(); }, 900);
    })
    .catch(function (err) {
      App.toast(err.message, 'err');
      b.disabled = false;
      b.textContent = 'بک‌آپ دستی الان';
    });
});
</script>
<?php endif; ?>

<?php page_footer(); ?>
