<?php
/**
 * نصب‌کننده وب — یک‌بار اجرا می‌شود و سپس خودش را قفل می‌کند.
 * ۱) بررسی نیازمندی‌ها ۲) اتصال دیتابیس ۳) ساخت جدول‌ها ۴) ساخت مدیر سیستم
 */

declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/includes/jalali.php';

mb_internal_encoding('UTF-8');
date_default_timezone_set('Asia/Tehran');
error_reporting(E_ALL);
ini_set('display_errors', '1');

session_start();

$configFile = APP_ROOT . '/config/config.php';
$lockFile   = APP_ROOT . '/config/installed.lock';

// اگر قبلاً نصب شده، جلوی نصب دوباره را بگیر
if (is_file($lockFile) && is_file($configFile)) {
    http_response_code(403);
    exit('<!doctype html><meta charset="utf-8"><div style="font-family:sans-serif;direction:rtl;padding:2rem;background:#0B1220;color:#F2EDE4">'
        . '<h2>سیستم قبلاً نصب شده است</h2>'
        . '<p>برای نصب دوباره، فایل <code>config/installed.lock</code> را حذف کنید.</p>'
        . '<p><a style="color:#F5A623" href="../login.php">رفتن به صفحه ورود</a></p></div>');
}

$step   = (int)($_GET['step'] ?? 1);
$errors = [];
$notice = '';

// ---------------------------------------------------------------------
// بررسی نیازمندی‌ها
// ---------------------------------------------------------------------
function requirements(): array
{
    $storage = APP_ROOT . '/storage';
    return [
        ['نسخه PHP نسخه ۸٫۰ یا بالاتر', PHP_VERSION_ID >= 80000, PHP_VERSION],
        ['افزونه PDO MySQL',            extension_loaded('pdo_mysql'), ''],
        ['افزونه mbstring',             extension_loaded('mbstring'), ''],
        ['افزونه JSON',                 extension_loaded('json'), ''],
        ['افزونه GD (تغییر اندازه عکس کالا)', extension_loaded('gd'), 'اختیاری'],
        ['نوشتن در پوشه config',        is_writable(APP_ROOT . '/config'), ''],
        ['نوشتن در پوشه storage',       is_dir($storage) ? is_writable($storage) : is_writable(APP_ROOT), ''],
    ];
}

// ---------------------------------------------------------------------
// پردازش فرم‌ها
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // --- مرحله ۲: اتصال دیتابیس و ساخت جدول‌ها ---
    if (($_POST['action'] ?? '') === 'db') {
        $host = trim($_POST['db_host'] ?? 'localhost');
        $port = (int)($_POST['db_port'] ?? 3306);
        $name = trim($_POST['db_name'] ?? '');
        $user = trim($_POST['db_user'] ?? '');
        $pass = (string)($_POST['db_pass'] ?? '');
        $base = rtrim(trim($_POST['base_path'] ?? ''), '/');

        if ($name === '' || $user === '') {
            $errors[] = 'نام دیتابیس و نام کاربری الزامی است.';
        } else {
            try {
                $pdo = new PDO(
                    "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
                    $user,
                    $pass,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                );

                // اجرای schema — دستور به دستور
                $sql = file_get_contents(APP_ROOT . '/db/schema.sql');
                if ($sql === false) {
                    throw new RuntimeException('فایل db/schema.sql پیدا نشد.');
                }
                // حذف کامنت‌های خطی
                $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
                foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
                    $pdo->exec($stmt);
                }

                $_SESSION['install_db'] = compact('host', 'port', 'name', 'user', 'pass') + ['base' => $base];
                header('Location: ?step=3');
                exit;

            } catch (Throwable $e) {
                $errors[] = 'خطا در اتصال یا ساخت جدول‌ها: ' . $e->getMessage();
            }
        }
        $step = 2;
    }

    // --- مرحله ۳: ساخت مدیر سیستم و نوشتن config ---
    if (($_POST['action'] ?? '') === 'admin') {
        $db        = $_SESSION['install_db'] ?? null;
        $username  = trim($_POST['username'] ?? '');
        $fullName  = trim($_POST['full_name'] ?? '');
        $password  = (string)($_POST['password'] ?? '');
        $password2 = (string)($_POST['password2'] ?? '');
        $company   = trim($_POST['company'] ?? 'شرکت پخش');

        if (!$db) {
            $errors[] = 'اطلاعات دیتابیس یافت نشد. از مرحله اول شروع کنید.';
        } elseif ($username === '' || $fullName === '') {
            $errors[] = 'نام کاربری و نام کامل الزامی است.';
        } elseif (!preg_match('/^[A-Za-z0-9_.-]{3,64}$/', $username)) {
            $errors[] = 'نام کاربری فقط حروف انگلیسی، عدد و _ . - و بین ۳ تا ۶۴ کاراکتر باشد.';
        } elseif (mb_strlen($password) < 8) {
            $errors[] = 'رمز عبور باید حداقل ۸ کاراکتر باشد.';
        } elseif ($password !== $password2) {
            $errors[] = 'تکرار رمز عبور مطابقت ندارد.';
        } else {
            try {
                $pdo = new PDO(
                    "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4",
                    $db['user'],
                    $db['pass'],
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                );

                $now = date('Y-m-d H:i:s');
                $st  = $pdo->prepare(
                    'INSERT INTO users (username, password_hash, full_name, role, is_active, created_at, updated_at)
                     VALUES (?,?,?,?,1,?,?)
                     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash),
                                             full_name = VALUES(full_name),
                                             role = "admin", is_active = 1, updated_at = VALUES(updated_at)'
                );
                $st->execute([$username, password_hash($password, PASSWORD_DEFAULT), $fullName, 'admin', $now, $now]);

                // تنظیمات پیش‌فرض
                require_once APP_ROOT . '/includes/db.php';
                require_once APP_ROOT . '/includes/app.php';
                $defaults = App::defaultSettings();
                $defaults['company_name'] = $company;
                $ins = $pdo->prepare(
                    'INSERT INTO settings (setting_key, setting_value, updated_at) VALUES (?,?,?)
                     ON DUPLICATE KEY UPDATE setting_value = setting_value'
                );
                foreach ($defaults as $k => $v) {
                    $ins->execute([$k, (string)$v, $now]);
                }

                // نوشتن فایل پیکربندی
                $config = [
                    'db' => [
                        'host' => $db['host'], 'port' => (int)$db['port'], 'name' => $db['name'],
                        'user' => $db['user'], 'pass' => $db['pass'], 'charset' => 'utf8mb4',
                        'mysqldump' => 'mysqldump',
                    ],
                    'app' => [
                        'name' => $company, 'base_path' => $db['base'],
                        'timezone' => 'Asia/Tehran', 'debug' => false,
                    ],
                    'security' => [
                        'app_key' => bin2hex(random_bytes(32)),
                        'cookie_secure' => true,
                        'session_name' => 'PAKHSHSESS',
                        'session_lifetime' => 480,
                        'max_login_attempts' => 8,
                        'lockout_minutes' => 15,
                    ],
                    'storage'    => ['path' => APP_ROOT . '/storage', 'backup_keep' => 14],
                    'cron_token' => bin2hex(random_bytes(16)),
                ];

                $php = "<?php\n// این فایل توسط نصب‌کننده ساخته شده است.\n// آن را در جای امن نگه دارید و در مخزن عمومی قرار ندهید.\n\nreturn "
                     . var_export($config, true) . ";\n";

                if (file_put_contents($configFile, $php) === false) {
                    throw new RuntimeException('نوشتن config/config.php ممکن نشد. دسترسی پوشه config را بررسی کنید.');
                }

                // ساخت پوشه‌های ذخیره‌سازی و محافظت از آن‌ها
                foreach (['storage', 'storage/backups', 'storage/logs', 'uploads', 'uploads/products'] as $d) {
                    $p = APP_ROOT . '/' . $d;
                    if (!is_dir($p)) {
                        @mkdir($p, 0775, true);
                    }
                }
                @file_put_contents(APP_ROOT . '/storage/.htaccess', "Require all denied\nDeny from all\n");
                @file_put_contents(APP_ROOT . '/config/.htaccess', "Require all denied\nDeny from all\n");
                @file_put_contents($lockFile, date('c'));

                unset($_SESSION['install_db']);
                $_SESSION['install_done'] = ['user' => $username, 'token' => $config['cron_token']];
                header('Location: ?step=4');
                exit;

            } catch (Throwable $e) {
                $errors[] = 'خطا: ' . $e->getMessage();
            }
        }
        $step = 3;
    }
}

$done = $_SESSION['install_done'] ?? null;
?><!doctype html>
<html lang="fa" dir="rtl" data-theme="dark">
<head>
<meta charset="utf-8">
<title>نصب سامانه پخش</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<script>
// نصب‌کننده پیش از ساخت config اجرا می‌شود، پس تم را مستقیم از سیستم می‌گیرد.
(function () {
  var m = document.cookie.match(/(?:^|;\s*)theme=(light|dark)/);
  document.documentElement.dataset.theme = m ? m[1]
    : (window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches
       ? 'light' : 'dark');
})();
</script>
<link rel="stylesheet" href="../assets/css/app.css">
<style>
  .install { max-width: 620px; margin: 0 auto; padding: 24px 16px 60px; }
  .req-row { display:flex; align-items:center; gap:12px; padding:10px 0; border-bottom:1px solid var(--border); font-size:.88rem; }
  .req-row:last-child { border-bottom:0; }
  .req-row .st { margin-inline-start:auto; font-weight:700; font-size:.8rem; }
  .ok { color: var(--green); } .bad { color: #FF9B9B; } .warn { color: var(--amber); }
  .stepdots { display:flex; gap:6px; margin-bottom:24px; }
  .stepdots i { flex:1; height:3px; border-radius:99px; background:var(--glass-3); }
  .stepdots i.on { background: var(--amber); }
  code { background: rgba(0,0,0,.35); padding:2px 6px; border-radius:6px; font-size:.85em; direction:ltr; display:inline-block; }
</style>
</head>
<body>
<div class="install">

  <div style="text-align:center;margin-bottom:24px">
    <h1 style="margin-bottom:4px">نصب سامانه پخش</h1>
    <p class="faint small">سامانه مدیریت عملیات پخش مواد غذایی</p>
  </div>

  <div class="stepdots">
    <?php for ($i = 1; $i <= 4; $i++): ?>
      <i class="<?= $i <= $step ? 'on' : '' ?>"></i>
    <?php endfor; ?>
  </div>

  <?php foreach ($errors as $err): ?>
    <div class="alert error"><div><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></div></div>
  <?php endforeach; ?>

  <?php if ($step === 1): ?>
    <div class="card">
      <h2>۱. بررسی نیازمندی‌ها</h2>
      <?php $allOk = true; foreach (requirements() as [$label, $ok, $note]):
        $optional = ($note === 'اختیاری');
        if (!$ok && !$optional) { $allOk = false; } ?>
        <div class="req-row">
          <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
          <span class="st <?= $ok ? 'ok' : ($optional ? 'warn' : 'bad') ?>">
            <?= $ok ? '✓ آماده' : ($optional ? '! اختیاری' : '✕ ناموجود') ?>
          </span>
        </div>
      <?php endforeach; ?>

      <?php if ($allOk): ?>
        <a class="btn btn-primary btn-block mt-4" href="?step=2">ادامه</a>
      <?php else: ?>
        <div class="alert error mt-4"><div>پیش از ادامه، موارد قرمز را برطرف کنید.</div></div>
        <a class="btn btn-ghost btn-block" href="?step=1">بررسی دوباره</a>
      <?php endif; ?>
    </div>

  <?php elseif ($step === 2): ?>
    <form class="card" method="post">
      <input type="hidden" name="action" value="db">
      <h2>۲. اتصال دیتابیس</h2>
      <p class="faint small mb-4">اطلاعات دیتابیس MySQL که در cPanel ساخته‌اید را وارد کنید.
        جدول‌ها به‌صورت خودکار ساخته می‌شوند.</p>

      <div class="row">
        <div class="field col"><label>میزبان (Host)</label>
          <input name="db_host" value="<?= htmlspecialchars($_POST['db_host'] ?? 'localhost', ENT_QUOTES, 'UTF-8') ?>" required></div>
        <div class="field" style="flex:0 0 110px"><label>پورت</label>
          <input name="db_port" value="<?= htmlspecialchars($_POST['db_port'] ?? '3306', ENT_QUOTES, 'UTF-8') ?>"></div>
      </div>
      <div class="field"><label>نام دیتابیس <span class="req">*</span></label>
        <input name="db_name" value="<?= htmlspecialchars($_POST['db_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required></div>
      <div class="field"><label>نام کاربری دیتابیس <span class="req">*</span></label>
        <input name="db_user" value="<?= htmlspecialchars($_POST['db_user'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required></div>
      <div class="field"><label>رمز عبور دیتابیس</label>
        <input type="password" name="db_pass" value=""></div>
      <div class="field"><label>مسیر نصب</label>
        <input name="base_path" placeholder="اگر در پوشه اصلی نصب شده خالی بگذارید"
               value="<?= htmlspecialchars($_POST['base_path'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
        <div class="hint">اگر سایت روی <code>example.com/pakhsh</code> است، اینجا بنویسید <code>/pakhsh</code></div></div>

      <button class="btn btn-primary btn-block" type="submit">اتصال و ساخت جدول‌ها</button>
    </form>

  <?php elseif ($step === 3): ?>
    <form class="card" method="post">
      <input type="hidden" name="action" value="admin">
      <h2>۳. ساخت حساب مدیر سیستم</h2>
      <p class="faint small mb-4">این حساب دسترسی کامل دارد. بقیه کاربران را بعداً از پنل مدیریت می‌سازید.</p>

      <div class="field"><label>نام شرکت</label>
        <input name="company" value="<?= htmlspecialchars($_POST['company'] ?? 'شرکت پخش', ENT_QUOTES, 'UTF-8') ?>"></div>
      <div class="field"><label>نام و نام خانوادگی <span class="req">*</span></label>
        <input name="full_name" value="<?= htmlspecialchars($_POST['full_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required></div>
      <div class="field"><label>نام کاربری <span class="req">*</span></label>
        <input name="username" dir="ltr" style="text-align:left"
               value="<?= htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
        <div class="hint">فقط حروف انگلیسی، عدد و - _ .</div></div>
      <div class="field"><label>رمز عبور <span class="req">*</span></label>
        <input type="password" name="password" required minlength="8">
        <div class="hint">حداقل ۸ کاراکتر</div></div>
      <div class="field"><label>تکرار رمز عبور <span class="req">*</span></label>
        <input type="password" name="password2" required minlength="8"></div>

      <button class="btn btn-primary btn-block" type="submit">ساخت حساب و پایان نصب</button>
    </form>

  <?php else: ?>
    <div class="card">
      <h2 class="green">✓ نصب با موفقیت انجام شد</h2>
      <p>حساب مدیر سیستم با نام کاربری
        <code><?= htmlspecialchars($done['user'] ?? '', ENT_QUOTES, 'UTF-8') ?></code> ساخته شد.</p>

      <div class="alert warning mt-4"><div>
        <strong>مهم — دو کار باقی مانده:</strong>
        <ol style="margin:8px 0 0;padding-inline-start:20px">
          <li>پوشه <code>install</code> را از روی هاست حذف کنید.</li>
          <li>برای بک‌آپ خودکار شبانه، در cPanel یک Cron Job روزانه بسازید:<br>
            <code>php <?= htmlspecialchars(APP_ROOT, ENT_QUOTES, 'UTF-8') ?>/cron/backup.php</code>
          </li>
        </ol>
      </div></div>

      <?php if (!empty($done['token'])): ?>
      <div class="field mt-4">
        <label>توکن اجرای بک‌آپ از طریق آدرس (اگر cron خط فرمان ندارید)</label>
        <input readonly dir="ltr" style="text-align:left"
               value="cron/backup.php?token=<?= htmlspecialchars($done['token'], ENT_QUOTES, 'UTF-8') ?>">
        <div class="hint">این توکن در <code>config/config.php</code> هم ذخیره شده است.</div>
      </div>
      <?php endif; ?>

      <a class="btn btn-primary btn-block mt-4" href="../login.php">ورود به سامانه</a>
    </div>
  <?php endif; ?>

</div>
</body>
</html>
