<?php

// Creates the database if needed and applies new files in database/migrations.
// Usage: php database/migrate.php

declare(strict_types=1);

use App\Core\Account;
use App\Core\Database;

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';
$db = $config['db'];

$pdo = Database::connect($db, false);
$pdo->exec("CREATE DATABASE IF NOT EXISTS `{$db['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `{$db['name']}`");
$pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
    name VARCHAR(190) NOT NULL PRIMARY KEY,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB');

$applied = $pdo->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
$record = $pdo->prepare('INSERT INTO schema_migrations (name) VALUES (?)');
$count = 0;

foreach (glob(__DIR__ . '/migrations/*.sql') as $file) {
    $name = basename($file);
    if (in_array($name, $applied, true)) {
        continue;
    }

    // Statements are separated by a semicolon at the end of a line.
    foreach (preg_split('/;\s*$/m', file_get_contents($file)) as $statement) {
        if (trim($statement) !== '') {
            $pdo->exec($statement);
        }
    }

    $record->execute([$name]);
    echo "Applied {$name}\n";
    $count++;
}

echo $count === 0 ? "Database is up to date.\n" : "Done.\n";

// The optional 'default_account' in config/local.php, for a login that exists as soon as the database does.
try {
    if ($message = Account::ensureDefault($pdo, $config)) {
        echo $message . "\n";
    }
} catch (RuntimeException $e) {
    fwrite(STDERR, 'Default account not created: ' . $e->getMessage() . "\n");
    exit(1);
}
