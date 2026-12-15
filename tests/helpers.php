<?php

// Shared by the end-to-end tests. Each run starts its own copy of the app with test settings,
// so nothing in config/local.php (including your mail account) is ever used to send anything.
// Only the database must be running.

declare(strict_types=1);

use App\Core\Database;

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = Database::connect($config['db']);
$failures = 0;
$processes = [];
$dir = sys_get_temp_dir() . '/univote-test-' . bin2hex(random_bytes(4));
mkdir($dir);

register_shutdown_function(function () use ($dir): void {
    global $processes;
    foreach ($processes as $process) {
        proc_terminate($process);
        proc_close($process);
    }
    array_map('unlink', glob("{$dir}/*"));
    rmdir($dir);
});

/** Starts a PHP process and waits until its port accepts connections. */
function start(array $arguments, int $port, array $env = []): void
{
    global $processes;
    $quiet = ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'];
    $processes[] = proc_open([PHP_BINARY, ...$arguments], [1 => $quiet, 2 => $quiet], $pipes, dirname(__DIR__), $env + getenv());

    for ($i = 0; $i < 50; $i++) {
        usleep(100_000);
        if ($socket = @fsockopen('127.0.0.1', $port)) {
            fclose($socket);

            return;
        }
    }
    throw new RuntimeException("Nothing is listening on port {$port}.");
}

/** Starts the app with mail switched off unless the overrides say otherwise, and returns its address. */
function startApp(array $overrides = []): string
{
    global $config, $dir;
    $port = random_int(35000, 49000);
    $base = "http://127.0.0.1:{$port}";
    $settings = array_replace_recursive(
        ['db' => $config['db'], 'app_url' => $base, 'mail' => ['host' => ''], 'signups_per_hour' => 100000],
        $overrides
    );
    $file = "{$dir}/config-{$port}.php";
    file_put_contents($file, '<?php return ' . var_export($settings, true) . ';');
    start(['-S', "127.0.0.1:{$port}", '-t', 'public', 'public/index.php'], $port, ['UNIVOTE_CONFIG' => $file]);

    return $base;
}

function check(string $label, bool $ok): void
{
    global $failures;
    $failures += $ok ? 0 : 1;
    echo ($ok ? 'PASS  ' : 'FAIL  ') . $label . "\n";
}

function finish(): never
{
    global $failures;
    echo $failures === 0 ? "All checks passed.\n" : "{$failures} check(s) failed.\n";
    exit($failures === 0 ? 0 : 1);
}

/** A browser-like client with its own cookies. */
function client(string $base): Closure
{
    $curl = curl_init();
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_HEADER => true]);

    return function (string $path, ?array $post = null) use ($curl, $base): array {
        curl_setopt($curl, CURLOPT_URL, $base . $path);
        if ($post === null) {
            curl_setopt($curl, CURLOPT_HTTPGET, true);
        } else {
            // A CURLFile means a file upload, which needs a multipart body.
            $hasFile = array_filter($post, fn ($v) => $v instanceof CURLFile) !== [];
            curl_setopt($curl, CURLOPT_POSTFIELDS, $hasFile ? $post : http_build_query($post));
        }
        $response = (string) curl_exec($curl);
        preg_match('/^Location: (\S+)/mi', $response, $location);
        preg_match('/name="_token" value="([a-f0-9]+)"/', $response, $token);

        return [
            'status'   => curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
            'location' => $location[1] ?? '',
            'token'    => $token[1] ?? '',
            'body'     => $response,
        ];
    };
}

/** Signs up a new organization and returns its client and CSRF token. */
function signUp(string $base, string $email): array
{
    $client = client($base);
    $password = bin2hex(random_bytes(12));
    $client('/register', [
        '_token' => $client('/register')['token'], 'organization' => $email, 'name' => 'Owner',
        'email' => $email, 'password' => $password, 'password_confirmation' => $password,
    ]);

    // The login page redirects a signed-in user, so take the token from a page every user can open.
    return [$client, $client('/vote')['token']];
}

/** First column of the first row. */
function value(PDO $pdo, string $sql, array $params): mixed
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchColumn();
}

/** Removes a test organization and everything under it, found by its owner's email. */
function removeOrganization(PDO $pdo, string $email): void
{
    $stmt = $pdo->prepare('SELECT organization_id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($organizationId = $stmt->fetchColumn()) {
        // Cast ballots block deletion on purpose, so tests remove them first.
        foreach (['ballot_choices', 'ballot_abstentions', 'ballots'] as $table) {
            $pdo->prepare("DELETE FROM {$table} WHERE election_id IN (SELECT id FROM elections WHERE organization_id = ?)")
                ->execute([$organizationId]);
        }
        $pdo->prepare('DELETE FROM organizations WHERE id = ?')->execute([$organizationId]);
    }
    $pdo->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$email]);
}

$base = startApp();
