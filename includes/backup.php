<?php
/**
 * بک‌آپ کامل دیتابیس با PHP خالص (بدون نیاز به exec/mysqldump —
 * روی شیرد-هاستینگ‌هایی که exec بسته است هم کار می‌کند). خروجی gzip.
 */
require_once __DIR__ . '/db.php';

function backup_database(): array
{
    $pdo = db();
    if (!is_dir(BACKUP_DIR)) {
        mkdir(BACKUP_DIR, 0755, true);
    }

    $file = BACKUP_DIR . '/backup-' . date('Ymd-His') . '.sql.gz';
    $gz = gzopen($file, 'wb6');
    if (!$gz) {
        throw new RuntimeException('امکان ساخت فایل بک‌آپ نیست');
    }

    gzwrite($gz, "-- Pakhsh backup " . date('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");

    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM);
        gzwrite($gz, "DROP TABLE IF EXISTS `$table`;\n" . $create[1] . ";\n\n");

        $st = $pdo->query("SELECT * FROM `$table`", PDO::FETCH_NUM);
        $batch = [];
        $cols = null;
        while ($row = $st->fetch()) {
            $vals = array_map(function ($v) use ($pdo) {
                if ($v === null) {
                    return 'NULL';
                }
                return $pdo->quote((string) $v);
            }, $row);
            $batch[] = '(' . implode(',', $vals) . ')';
            if (count($batch) >= 200) {
                gzwrite($gz, "INSERT INTO `$table` VALUES\n" . implode(",\n", $batch) . ";\n");
                $batch = [];
            }
        }
        if ($batch) {
            gzwrite($gz, "INSERT INTO `$table` VALUES\n" . implode(",\n", $batch) . ";\n");
        }
        gzwrite($gz, "\n");
    }
    gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
    gzclose($gz);

    // نگه‌داشتن حداکثر ۳۰ بک‌آپ اخیر
    $files = glob(BACKUP_DIR . '/backup-*.sql.gz');
    rsort($files);
    foreach (array_slice($files, 30) as $old) {
        @unlink($old);
    }

    return ['file' => basename($file), 'size' => filesize($file)];
}
