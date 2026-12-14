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
