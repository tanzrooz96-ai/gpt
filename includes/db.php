<?php
/**
 * لایه دیتابیس — PDO با اتصال تنبل (lazy) و کمک‌متدهای کوتاه.
 * همه کوئری‌ها prepared هستند؛ هیچ‌جا رشته SQL با ورودی کاربر ساخته نمی‌شود.
 */

declare(strict_types=1);

final class DB
{
    private static ?PDO $pdo = null;
    private static array $cfg = [];
    /** تعداد کوئری‌های اجراشده — برای پروفایل در حالت debug */
    public static int $queryCount = 0;

    public static function configure(array $dbConfig): void
    {
        self::$cfg = $dbConfig;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        $c = self::$cfg;
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $c['host'] ?? 'localhost',
            (int)($c['port'] ?? 3306),
            $c['name'] ?? '',
            $c['charset'] ?? 'utf8mb4'
        );

        self::$pdo = new PDO($dsn, $c['user'] ?? '', $c['pass'] ?? '', [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // prepared واقعی سمت سرور — نه شبیه‌سازی — تا LIMIT با int درست کار کند
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ]);

        // حالت سخت‌گیرانه: داده‌ای که در ستون جا نمی‌شود به‌جای بریده‌شدن، خطا می‌دهد
        self::$pdo->exec("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
        self::$pdo->exec("SET SESSION time_zone='+03:30'");

        return self::$pdo;
    }

    /** آیا اتصال برقرار شده؟ (برای لاگ خطا بدون ایجاد اتصال جدید) */
    public static function isConnected(): bool
    {
        return self::$pdo instanceof PDO;
    }

    public static function run(string $sql, array $params = []): PDOStatement
    {
        self::$queryCount++;
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st;
    }

    /** یک ردیف یا null */
    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** همه ردیف‌ها — همیشه با LIMIT صدا زده شود */
    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    /** اولین ستون اولین ردیف */
    public static function scalar(string $sql, array $params = [])
    {
        $v = self::run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    /** ستون اول همه ردیف‌ها به‌صورت آرایه ساده */
    public static function column(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql  = 'INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES ('
              . implode(',', array_fill(0, count($cols), '?')) . ')';
        self::run($sql, array_values($data));
        return (int)self::pdo()->lastInsertId();
    }

    public static function update(string $table, array $data, string $where, array $whereParams = []): int
    {
        $sets = [];
        foreach (array_keys($data) as $c) {
            $sets[] = '`' . $c . '`=?';
        }
        $sql = 'UPDATE `' . $table . '` SET ' . implode(',', $sets) . ' WHERE ' . $where;
        return self::run($sql, array_merge(array_values($data), $whereParams))->rowCount();
    }

    public static function begin(): void
    {
        if (!self::pdo()->inTransaction()) {
            self::pdo()->beginTransaction();
        }
    }

    public static function commit(): void
    {
        if (self::pdo()->inTransaction()) {
            self::pdo()->commit();
        }
    }

    public static function rollback(): void
    {
        if (self::pdo()->inTransaction()) {
            self::pdo()->rollBack();
        }
    }

    /**
     * اجرای یک بلوک داخل تراکنش. اگر استثنا رخ دهد rollback می‌شود.
     */
    public static function transaction(callable $fn)
    {
        self::begin();
        try {
            $result = $fn();
            self::commit();
            return $result;
        } catch (Throwable $e) {
            self::rollback();
            throw $e;
        }
    }

    /**
     * شماره سریال اتمیک. از UPDATE ... LAST_INSERT_ID استفاده می‌کند تا
     * دو درخواست هم‌زمان هرگز یک شماره نگیرند و لازم نباشد
     * MAX(invoice_no) روی جدول بزرگ خوانده شود.
     */
    public static function nextCounter(string $name, string $period = ''): int
    {
        self::run(
            'INSERT INTO counters (name, period, value) VALUES (?,?,1)
             ON DUPLICATE KEY UPDATE value = LAST_INSERT_ID(value + 1)',
            [$name, $period]
        );
        $id = (int)self::pdo()->lastInsertId();
        // در حالت درج اولیه، lastInsertId مقدار ۰ برمی‌گرداند
        return $id > 0 ? $id : 1;
    }
}
