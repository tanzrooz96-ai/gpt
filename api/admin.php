<?php
/**
 * عملیات پنل ادمین: مدیریت کاربران، ذخیره‌ی تنظیمات، بک‌آپ دستی، دانلود بک‌آپ.
 */
require_once __DIR__ . '/../includes/auth.php';

$u = api_require_role('admin');

/* دانلود امن فایل بک‌آپ (GET) */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'download_backup') {
    $name = basename((string) ($_GET['file'] ?? ''));
    $path = BACKUP_DIR . '/' . $name;
    if (!preg_match('/^backup-[\d-]+\.sql\.gz$/', $name) || !is_file($path)) {
        json_out(['ok' => false, 'message' => 'فایل یافت نشد'], 404);
    }
    log_event('backup.download', 'دانلود بک‌آپ: ' . $name);
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'message' => 'متد نامعتبر'], 405);
}
api_require_csrf();
$d = json_in();
$action = (string) ($d['action'] ?? '');

/* ---------- کاربران ---------- */
if ($action === 'user_save') {
    $id = (int) ($d['id'] ?? 0);
    $username = trim((string) ($d['username'] ?? ''));
    $fullName = trim((string) ($d['full_name'] ?? ''));
    $role = in_array($d['role'] ?? '', ['admin', 'supervisor', 'employee'], true) ? $d['role'] : 'employee';
    $password = (string) ($d['password'] ?? '');

    if ($username === '' || $fullName === '') {
        json_out(['ok' => false, 'message' => 'نام کاربری و نام کامل الزامی است'], 422);
    }
    if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
        json_out(['ok' => false, 'message' => 'نام کاربری فقط حروف لاتین/عدد، حداقل ۳ کاراکتر'], 422);
    }

    if ($id > 0) {
        $existing = qOne('SELECT id FROM users WHERE username = ? AND id <> ?', [$username, $id]);
        if ($existing) {
            json_out(['ok' => false, 'message' => 'این نام کاربری قبلاً استفاده شده'], 422);
        }
        q('UPDATE users SET username = ?, full_name = ?, role = ? WHERE id = ?', [$username, $fullName, $role, $id]);
        if ($password !== '') {
            if (mb_strlen($password) < 6) {
                json_out(['ok' => false, 'message' => 'رمز حداقل ۶ کاراکتر'], 422);
            }
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $id]);
        }
        log_event('user.update', "ویرایش کاربر #$id ($username)");
        json_out(['ok' => true, 'id' => $id]);
    }

    if (mb_strlen($password) < 6) {
        json_out(['ok' => false, 'message' => 'رمز حداقل ۶ کاراکتر'], 422);
    }
    if (qOne('SELECT id FROM users WHERE username = ?', [$username])) {
        json_out(['ok' => false, 'message' => 'این نام کاربری قبلاً استفاده شده'], 422);
    }
    q('INSERT INTO users (username, password_hash, full_name, role) VALUES (?,?,?,?)', [
        $username, password_hash($password, PASSWORD_DEFAULT), $fullName, $role,
    ]);
    $id = (int) db()->lastInsertId();
    log_event('user.create', "ساخت کاربر #$id ($username) با نقش $role");
    json_out(['ok' => true, 'id' => $id]);
}

if ($action === 'user_toggle') {
    $id = (int) ($d['id'] ?? 0);
    if ($id === $u['id']) {
        json_out(['ok' => false, 'message' => 'حساب خودتان را نمی‌توانید غیرفعال کنید'], 422);
    }
    q('UPDATE users SET is_active = 1 - is_active WHERE id = ?', [$id]);
    $row = qOne('SELECT username, is_active FROM users WHERE id = ?', [$id]);
    log_event('user.toggle', 'تغییر وضعیت کاربر ' . ($row['username'] ?? $id));
    json_out(['ok' => true, 'is_active' => (int) ($row['is_active'] ?? 0)]);
}

/* ---------- تنظیمات ---------- */
if ($action === 'settings_save') {
    $allowed = [
        'company_name', 'commission_mode', 'commission_rate', 'commission_tiers',
        'limits_enabled', 'limit_min_unit_price', 'limit_max_discount',
        'feature_reports', 'cron_token',
    ];
    foreach (array_keys(WORK_TYPES) as $t) {
        $allowed[] = 'feature_work_' . $t;
    }
    $saved = 0;
    foreach ($allowed as $key) {
        if (!array_key_exists($key, $d)) {
            continue;
        }
        $val = (string) $d[$key];
        if ($key === 'commission_tiers') {
            $tiers = json_decode($val, true);
            if (!is_array($tiers)) {
                json_out(['ok' => false, 'message' => 'قالب پله‌های پورسانت نامعتبر است'], 422);
            }
            $val = json_encode(array_values(array_map(fn($t) => [
                'from' => max(0, (int) ($t['from'] ?? 0)),
                'rate' => max(0, (int) ($t['rate'] ?? 0)),
            ], $tiers)));
        }
        setting_save($key, $val);
        $saved++;
    }
    log_event('settings.save', "ذخیره‌ی $saved تنظیم توسط ادمین");
    json_out(['ok' => true, 'saved' => $saved]);
}

/* ---------- بک‌آپ دستی ---------- */
if ($action === 'backup_now') {
    require_once __DIR__ . '/../includes/backup.php';
    try {
        $res = backup_database();
        log_event('backup.manual', 'بک‌آپ دستی: ' . $res['file'] . ' (' . round($res['size'] / 1024) . 'KB)');
        json_out(['ok' => true, 'file' => $res['file'], 'size' => $res['size']]);
    } catch (Throwable $e) {
        log_event('backup.error', 'خطای بک‌آپ دستی: ' . $e->getMessage(), 'error');
        json_out(['ok' => false, 'message' => 'خطا در ساخت بک‌آپ'], 500);
    }
}

json_out(['ok' => false, 'message' => 'درخواست ناشناخته'], 422);
