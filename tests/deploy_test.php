<?php

// Checks the release package, the install file and the HTTPS rules.
// Creates and removes a temporary database, so the database user needs that right.
// Usage: php tests/deploy_test.php

declare(strict_types=1);

require __DIR__ . '/helpers.php';

$root = dirname(__DIR__);
$scratch = 'univote_install_' . bin2hex(random_bytes(4));

try {
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("{$root}/bin/build-release.php"), $output, $status);
    check('release builds', $status === 0);

    $names = [];
    $archive = new PharData("{$root}/dist/univote.zip");
    $prefix = strlen('phar://' . str_replace('\\', '/', realpath("{$root}/dist/univote.zip")) . '/');
    foreach (new RecursiveIteratorIterator($archive) as $file) {
        $names[] = substr(str_replace('\\', '/', $file->getPathname()), $prefix);
    }
    check('package has the app and its protections', !array_diff(
        ['.htaccess', 'app/.htaccess', 'config/.htaccess', 'storage/.htaccess', 'public/.htaccess', 'public/index.php', 'storage/sessions/.gitkeep'],
        $names
    ));
    check('package has no local settings, logs, tests or git data', preg_grep('#(config/local\.php$|\.log$|^tests/|^bin/|^\.git|sess_)#', $names) === []);

    $pdo->exec("CREATE DATABASE `{$scratch}`");
    $pdo->exec("USE `{$scratch}`");
    foreach (preg_split('/;\s*$/m', file_get_contents("{$root}/dist/install.sql")) as $statement) {
        if (trim($statement) !== '') {
            $pdo->exec($statement);
        }
    }
    $columns = fn (string $database): array => $pdo->query(
        'SELECT CONCAT(table_name, ".", column_name, " ", column_type) FROM information_schema.columns
         WHERE table_schema = ' . $pdo->quote($database) . ' ORDER BY 1'
    )->fetchAll(PDO::FETCH_COLUMN);
    check('install.sql builds the same tables as the migrations', $columns($scratch) === $columns($config['db']['name']));

    $installed = startApp(['db' => ['name' => $scratch]]);
    check('the app runs on the installed database', str_contains(client($installed)('/health')['body'], '"ok"'));
    [$owner] = signUp($installed, 'first@example.test');
    check('an organization can sign up on it', $owner('/dashboard')['status'] === 200);

    // HTTPS rules, switched on by an https app_url.
    $secure = startApp(['app_url' => 'https://vote.example.test']);
    $r = client($secure)('/login?x=1');
    check('plain http is redirected to the configured host', $r['status'] === 301 && $r['location'] === 'https://vote.example.test/login?x=1');
    check('plain http cannot submit forms', client($secure)('/login', ['email' => 'a'])['status'] === 403);

    $curl = curl_init("{$secure}/login");
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => ['X-Forwarded-Proto: https']]);
    $response = (string) curl_exec($curl);
    check('https gets HSTS and a secure cookie', str_contains($response, 'Strict-Transport-Security')
        && preg_match('/^Set-Cookie: univote_session=.*secure.*httponly/mi', $response) === 1);

    check('sessions are kept inside the project', glob("{$root}/storage/sessions/sess_*") !== []);
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS `{$scratch}`");
}

finish();
