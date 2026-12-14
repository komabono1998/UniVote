<?php

// New code on an old database: the organizer is told to run the migrations instead of seeing a SQL error.
// Creates and removes a temporary database, so the database user needs that right.
// Usage: php tests/upgrade_test.php

declare(strict_types=1);

require __DIR__ . "/helpers.php";

use App\Core\Database;

$root = dirname(__DIR__);
$scratch = 'univote_old_' . bin2hex(random_bytes(4));
$file = "{$dir}/old-database.php";
$migrate = function () use ($file, $root): int {
    putenv("UNIVOTE_CONFIG={$file}");
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("{$root}/database/migrate.php") . ' 2>&1', $out, $code);
    putenv('UNIVOTE_CONFIG');

    return $code;
};

try {
    file_put_contents($file, '<?php return ' . var_export(['db' => ['name' => $scratch] + $config['db']], true) . ';');
    check('a fresh database migrates', $migrate() === 0);

    // Turn it into a database from before candidate profiles (migration 007).
    $old = Database::connect(['name' => $scratch] + $config['db']);
    $old->exec("DELETE FROM schema_migrations WHERE name LIKE '007%'");
    $old->exec('ALTER TABLE candidates DROP COLUMN manifesto, DROP COLUMN photo');
    $old->exec("ALTER TABLE elections MODIFY status ENUM('draft', 'open', 'closed') NOT NULL DEFAULT 'draft'");

    $app = startApp(['db' => ['name' => $scratch]]);
    $r = client($app)('/health');
    check('health reports that the database needs updating', $r['status'] === 503 && str_contains($r['body'], 'needs updating'));

    [$owner, $token] = signUp($app, "old-{$scratch}@example.test");
    $election = basename($owner('/elections', ['_token' => $token, 'title' => 'Old'])['location']);
    $r = $owner("/elections/{$election}");
    check('the election page explains how to fix it', $r['status'] === 503
        && str_contains($r['body'], 'The database needs updating') && str_contains($r['body'], '007_')
        && str_contains($r['body'], 'migrate.php') && !str_contains($r['body'], 'SQLSTATE'));

    check('running the migrations fixes it', $migrate() === 0 && $owner("/elections/{$election}")['status'] === 200
        && str_contains(client($app)('/health')['body'], '"ok"'));
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS `{$scratch}`");
}

finish();
