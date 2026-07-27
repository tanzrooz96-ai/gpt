<?php
/**
 * صفحه نصب - ساخت دیتابیس MySQL و فایل تنظیمات
 */
define('INSTALL_MODE', 1);
require __DIR__ . '/config.php';

/* اگر قبلاً نصب شده، اجازه نصب مجدد نده */
if (file_exists(DB_CONFIG)) {
    page_head('نصب');
    echo '<div class="login-wrap"><div class="card login-card">
        <div class="login-logo">✅</div>
        <h1 class="login-title">سیستم قبلاً نصب شده است</h1>
        <p class="muted center">برای نصب مجدد، ابتدا فایل <code>config/db.php</code> را از روی هاست حذف کنید.</p>
        <a href="login.php" class="btn btn-primary btn-block" style="margin-top:14px">ورود به سیستم</a>
    </div></div>';
    page_foot();
    exit;
}

const SCHEMA = "
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(64) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    name VARCHAR(128) NOT NULL,
    role VARCHAR(16) NOT NULL DEFAULT 'visitor',
    active TINYINT NOT NULL DEFAULT 1,
    last_login DATETIME NULL,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(191) NOT NULL,
    phone VARCHAR(32) NULL,
    address VARCHAR(255) NULL,
    lat DOUBLE NULL,
    lng DOUBLE NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_cust_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tours (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(191) NOT NULL,
    note VARCHAR(255) NULL,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tour_customers (
    tour_id INT NOT NULL,
    customer_id INT NOT NULL,
    PRIMARY KEY (tour_id, customer_id),
    CONSTRAINT fk_tc_tour FOREIGN KEY (tour_id) REFERENCES tours(id) ON DELETE CASCADE,
    CONSTRAINT fk_tc_cust FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tour_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tour_id INT NOT NULL,
    user_id INT NOT NULL,
    started_at DATETIME NOT NULL,
    ended_at DATETIME NULL,
    INDEX idx_sess_tour (tour_id),
    CONSTRAINT fk_ts_tour FOREIGN KEY (tour_id) REFERENCES tours(id) ON DELETE CASCADE,
    CONSTRAINT fk_ts_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS visits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    session_id INT NOT NULL,
    tour_id INT NOT NULL,
    customer_id INT NOT NULL,
    user_id INT NOT NULL,
    visit_type VARCHAR(16) NOT NULL,
    bought TINYINT NOT NULL,
    packages INT NULL,
    no_buy_reason VARCHAR(128) NULL,
    note VARCHAR(255) NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_session_customer (session_id, customer_id),
    INDEX idx_v_tour (tour_id),
    INDEX idx_v_user (user_id),
    CONSTRAINT fk_v_sess FOREIGN KEY (session_id) REFERENCES tour_sessions(id) ON DELETE CASCADE,
    CONSTRAINT fk_v_cust FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    action VARCHAR(32) NOT NULL,
    details VARCHAR(500) NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_log_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
";

$errors = [];
$done = false;
$manualConfig = null;

$in = [
    'db_host' => trim($_POST['db_host'] ?? 'localhost'),
    'db_port' => trim($_POST['db_port'] ?? '3306'),
    'db_name' => trim($_POST['db_name'] ?? ''),
    'db_user' => trim($_POST['db_user'] ?? ''),
    'db_pass' => $_POST['db_pass'] ?? '',
    'admin_name' => trim($_POST['admin_name'] ?? 'مدیر سیستم'),
    'admin_user' => trim($_POST['admin_user'] ?? 'admin'),
    'admin_pass' => $_POST['admin_pass'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if ($in['db_name'] === '' || !preg_match('/^[A-Za-z0-9_\-]+$/', $in['db_name'])) {
        $errors[] = 'نام دیتابیس الزامی است و فقط می‌تواند شامل حروف انگلیسی، عدد، خط تیره و زیرخط باشد.';
    }
    if ($in['db_user'] === '') {
        $errors[] = 'نام کاربری دیتابیس الزامی است.';
    }
    if (!ctype_digit($in['db_port'])) {
        $errors[] = 'پورت باید عدد باشد.';
    }
    if ($in['admin_user'] === '') {
        $errors[] = 'نام کاربری مدیر الزامی است.';
    }
    if (strlen($in['admin_pass']) < 4) {
        $errors[] = 'رمز عبور مدیر باید حداقل ۴ حرف باشد.';
    }

    if (!$errors) {
        try {
            /* اتصال به سرور دیتابیس */
            $opts = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ];
            try {
                /* اول بدون انتخاب دیتابیس وصل شو و در صورت امکان دیتابیس را بساز */
                $pdo = new PDO('mysql:host=' . $in['db_host'] . ';port=' . $in['db_port'] . ';charset=utf8mb4', $in['db_user'], $in['db_pass'], $opts);
                try {
                    $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . $in['db_name'] . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                } catch (PDOException $e) {
                    /* شاید کاربر مجوز ساخت دیتابیس ندارد؛ اگر دیتابیس از قبل ساخته شده باشد مشکلی نیست */
                }
                $pdo->exec('USE `' . $in['db_name'] . '`');
            } catch (PDOException $e) {
                /* بعضی هاست‌ها اتصال بدون دیتابیس را نمی‌پذیرند؛ مستقیم با نام دیتابیس وصل شو */
                $pdo = new PDO('mysql:host=' . $in['db_host'] . ';port=' . $in['db_port'] . ';dbname=' . $in['db_name'] . ';charset=utf8mb4', $in['db_user'], $in['db_pass'], $opts);
            }

            /* ساخت جدول‌ها */
            $pdo->exec(SCHEMA);

            /* ساخت کاربر مدیر (فقط اگر جدول کاربران خالی است) */
            $count = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
            if ($count === 0) {
                $st = $pdo->prepare('INSERT INTO users (username, password, name, role, created_at) VALUES (?,?,?,?,?)');
                $st->execute([$in['admin_user'], password_hash($in['admin_pass'], PASSWORD_DEFAULT), $in['admin_name'] ?: 'مدیر سیستم', 'admin', now()]);
            }

            /* نوشتن فایل تنظیمات */
            $cfgDir = dirname(DB_CONFIG);
            if (!is_dir($cfgDir)) {
                @mkdir($cfgDir, 0755, true);
            }
            $cfgCode = "<?php\n// تنظیمات اتصال دیتابیس - ساخته‌شده توسط install.php\nreturn " . var_export([
                'host' => $in['db_host'],
                'port' => (int)$in['db_port'],
                'name' => $in['db_name'],
                'user' => $in['db_user'],
                'pass' => $in['db_pass'],
            ], true) . ";\n";

            if (@file_put_contents(DB_CONFIG, $cfgCode) === false) {
                $manualConfig = $cfgCode;
            }
            $done = true;
        } catch (PDOException $e) {
            $errors[] = 'خطا در اتصال یا ساخت دیتابیس: ' . $e->getMessage();
        }
    }
}

page_head('نصب سیستم');
?>

<div class="login-wrap">
    <div class="card" style="width:100%;max-width:560px">
        <div class="login-logo">🛠</div>
        <h1 class="login-title">نصب <?= APP_NAME ?></h1>

        <?php if ($done): ?>
            <?php if ($manualConfig): ?>
                <div class="flash flash-error">جدول‌ها ساخته شدند اما امکان نوشتن فایل تنظیمات نبود.
                فایل <code>config/db.php</code> را دستی بسازید و محتوای زیر را داخل آن قرار دهید:</div>
                <pre style="direction:ltr;text-align:left;background:var(--soft);border-radius:10px;padding:12px;overflow-x:auto;font-size:12px"><?= esc($manualConfig) ?></pre>
            <?php else: ?>
                <div class="flash flash-ok">✅ نصب با موفقیت انجام شد! دیتابیس و جدول‌ها ساخته شدند.</div>
                <p class="muted center">نام کاربری مدیر: <strong><?= esc($in['admin_user']) ?></strong></p>
                <a href="login.php" class="btn btn-primary btn-block" style="margin-top:10px">ورود به سیستم →</a>
            <?php endif; ?>
        <?php else: ?>

            <p class="muted center">اطلاعات دیتابیس MySQL هاست خود را وارد کنید. اگر دیتابیس از قبل وجود نداشته باشد، در صورت داشتن مجوز، خودکار ساخته می‌شود.</p>

            <?php foreach ($errors as $e): ?>
                <div class="flash flash-error"><?= esc($e) ?></div>
            <?php endforeach; ?>

            <form method="post" autocomplete="off">
                <?= csrf_field() ?>

                <h2 style="margin-top:14px">🗄 اطلاعات دیتابیس</h2>
                <div class="grid-2">
                    <div>
                        <label>هاست دیتابیس <span class="req">*</span></label>
                        <input type="text" name="db_host" required value="<?= esc($in['db_host']) ?>" placeholder="localhost" style="direction:ltr">
                    </div>
                    <div>
                        <label>پورت</label>
                        <input type="text" name="db_port" value="<?= esc($in['db_port']) ?>" style="direction:ltr">
                    </div>
                </div>
                <label>نام دیتابیس <span class="req">*</span></label>
                <input type="text" name="db_name" required value="<?= esc($in['db_name']) ?>" placeholder="مثلاً: visit_tour" style="direction:ltr">
                <div class="grid-2">
                    <div>
                        <label>یوزر دیتابیس <span class="req">*</span></label>
                        <input type="text" name="db_user" required value="<?= esc($in['db_user']) ?>" style="direction:ltr">
                    </div>
                    <div>
                        <label>پسورد دیتابیس</label>
                        <input type="password" name="db_pass" value="<?= esc($in['db_pass']) ?>" style="direction:ltr">
                    </div>
                </div>

                <h2 style="margin-top:18px">👤 حساب مدیر سیستم</h2>
                <label>نام مدیر</label>
                <input type="text" name="admin_name" value="<?= esc($in['admin_name']) ?>">
                <div class="grid-2">
                    <div>
                        <label>نام کاربری مدیر <span class="req">*</span></label>
                        <input type="text" name="admin_user" required value="<?= esc($in['admin_user']) ?>" style="direction:ltr">
                    </div>
                    <div>
                        <label>رمز عبور مدیر <span class="req">*</span></label>
                        <input type="password" name="admin_pass" required minlength="4">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-block" style="margin-top:18px">🚀 نصب سیستم</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php page_foot(); ?>
