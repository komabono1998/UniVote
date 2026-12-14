<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

final class Database
{
    private static ?PDO $shared = null;

    /** One connection per request, opened on first use. */
    public static function shared(array $db): PDO
    {
        return self::$shared ??= self::connect($db);
    }

    /**
     * Files in database/migrations that have not been applied to this database yet.
     *
     * @return list<string>
     */
    public static function pendingMigrations(PDO $pdo): array
    {
        $files = array_map('basename', glob(BASE_PATH . '/database/migrations/*.sql') ?: []);
        try {
            $applied = $pdo->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
        } catch (\PDOException) {
            return $files; // no migrations table: the database was never set up
        }

        return array_values(array_diff($files, $applied));
    }

    public static function connect(array $db, bool $selectDatabase = true): PDO
    {
        $dsn = "mysql:host={$db['host']};port={$db['port']};charset=utf8mb4";
        if ($selectDatabase) {
            $dsn .= ";dbname={$db['name']}";
        }

        return new PDO($dsn, $db['user'], $db['password'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
}
