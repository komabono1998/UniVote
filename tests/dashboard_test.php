<?php

// The dashboard and the setup steps on the election page, and the account script.
// Usage: php tests/dashboard_test.php

declare(strict_types=1);

require __DIR__ . '/helpers.php';

$run = bin2hex(random_bytes(4));
$email = "dash-{$run}@example.test";
$scripted = "script-{$run}@example.test";
$defaulted = "default-{$run}@example.test";

try {
    [$owner, $token] = signUp($base, $email);
    $post = fn (string $path, array $data = []): array => $owner($path, ['_token' => $token] + $data);

    $page = $owner('/dashboard')['body'];
    check('an empty dashboard explains how to start', str_contains($page, 'Run your first election') && str_contains($page, 'Create an election'));

    $election = basename($post('/elections', ['title' => "Dash {$run}"])['location']);
    $path = "/elections/{$election}";

    $page = $owner('/dashboard')['body'];
    check('a new draft is listed as being set up', str_contains($page, 'Being set up') && str_contains($page, "Dash {$run}"));
    check('the draft points to its next step', str_contains($page, 'Continue: Positions &amp; candidates'));
    check('headline numbers are shown', str_contains($page, 'Registered voters') && str_contains($page, 'Votes cast'));
    check('recent activity is shown to the owner', str_contains($page, 'Recent activity') && str_contains($page, 'Election created'));

    $page = $owner($path)['body'];
    check('the election page shows 1 of 6 steps done', str_contains($page, '1 of 6 steps done'));

    $post("{$path}/positions", ['title' => 'Chair']);
    $position = (int) value($pdo, 'SELECT id FROM positions WHERE election_id = ?', [$election]);
    check('a position without candidates is still to do', str_contains($owner($path)['body'], '1 position without candidates'));
    $post("{$path}/positions/{$position}/candidates", ['name' => 'Alex']);
    $post("{$path}/voters", ['list' => "a1\na2"]);
    $page = $owner($path)['body'];
    check('ballot and register count as done', str_contains($page, '3 of 6 steps done') && str_contains($page, '2 voters still need a code'));

    $post("{$path}/voters/codes");
    $page = $owner($path)['body'];
    check('with codes issued, the next step is opening', str_contains($page, '4 of 6 steps done') && str_contains($page, 'Review and open'));

    $post("{$path}/open");
    $page = $owner('/dashboard')['body'];
    check('an open election moves to Voting now with its turnout', str_contains($page, 'Voting now') && str_contains($page, '0</strong> of 2 voted'));

    // The account script makes an approved owner who can log in straight away.
    $script = escapeshellarg(dirname(__DIR__) . '/bin/create-account.php');
    putenv('UNIVOTE_PASSWORD=Correct-horse-1');
    exec(escapeshellarg(PHP_BINARY) . " {$script} " . escapeshellarg($scripted) . ' "Script Org" 2>&1', $out, $code);
    check('the account script creates an account', $code === 0 && value($pdo, 'SELECT role FROM users WHERE email = ?', [$scripted]) === 'owner');
    $login = client($base);
    $r = $login('/login', ['_token' => $login('/login')['token'], 'email' => $scripted, 'password' => 'Correct-horse-1']);
    check('that account can log in and use the dashboard', str_ends_with($r['location'], '/dashboard') && $login('/dashboard')['status'] === 200);
    putenv('UNIVOTE_PASSWORD=short');
    exec(escapeshellarg(PHP_BINARY) . " {$script} " . escapeshellarg($scripted) . ' 2>&1', $out, $code);
    check('the account script refuses a weak password', $code === 1);

    // The default account from the settings is made by migrate.php, once.
    $migrate = function (array $default) use ($dir, $config): array {
        $file = "{$dir}/default-account.php";
        file_put_contents($file, '<?php return ' . var_export(['db' => $config['db'], 'default_account' => $default], true) . ';');
        putenv("UNIVOTE_CONFIG={$file}"); // the child process inherits it, on Windows too
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/database/migrate.php') . ' 2>&1', $out, $code);
        putenv('UNIVOTE_CONFIG');

        return [$code, implode("\n", $out)];
    };
    [$code, $out] = $migrate(['email' => $defaulted, 'password' => 'Default-pass-1', 'organization' => 'Default Org']);
    check('migrate creates the default account', $code === 0 && str_contains($out, 'created')
        && value($pdo, 'SELECT o.status FROM users u JOIN organizations o ON o.id = u.organization_id WHERE u.email = ?', [$defaulted]) === 'approved');
    $login = client($base);
    $r = $login('/login', ['_token' => $login('/login')['token'], 'email' => $defaulted, 'password' => 'Default-pass-1']);
    check('the default account can log in', str_ends_with($r['location'], '/dashboard'));
    [$code, $out] = $migrate(['email' => $defaulted, 'password' => 'Another-pass-2']);
    check('running migrate again keeps the account and its password', $code === 0 && str_contains($out, 'already exists')
        && (int) value($pdo, 'SELECT COUNT(*) FROM users WHERE email = ?', [$defaulted]) === 1);
    [$code] = $migrate(['email' => "weak-{$run}@example.test", 'password' => 'short']);
    check('a default account with a weak password is refused', $code === 1 && value($pdo, 'SELECT COUNT(*) FROM users WHERE email = ?', ["weak-{$run}@example.test"]) == 0);
} finally {
    putenv('UNIVOTE_PASSWORD');
    removeOrganization($pdo, $email);
    removeOrganization($pdo, $scripted);
    removeOrganization($pdo, $defaulted);
}

finish();
