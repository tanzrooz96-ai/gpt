<?php
require_once __DIR__ . '/../config/config.php';

date_default_timezone_set('Asia/Tehran');
mb_internal_encoding('UTF-8');

/** اتصال PDO یکتا برای کل درخواست */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+03:30'",
                ]
            );
        } catch (PDOException $e) {
            http_response_code(500);
            if (php_sapi_name() === 'cli') {
                fwrite(STDERR, 'DB connection failed: ' . $e->getMessage() . "\n");
            } else {
                header('Content-Type: text/html; charset=utf-8');
                echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><body style="font-family:sans-serif;background:#0B1220;color:#F3EFE7;display:flex;align-items:center;justify-content:center;height:100vh;margin:0"><div style="text-align:center"><h2>اتصال به دیتابیس برقرار نشد</h2><p>تنظیمات <code>config/config.php</code> را بررسی کنید و در صورت نصب اولیه، <code>install.php</code> را اجرا کنید.</p></div></body></html>';
            }
            exit;
        }
    }
    return $pdo;
}

/** اجرای کوئری آماده و برگرداندن statement */
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function qOne(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function qAll(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function qVal(string $sql, array $params = [], $default = null)
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? $default : $v;
}
