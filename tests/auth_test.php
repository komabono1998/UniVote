<?php

// End-to-end check of sign-up, login, logout and throttling against the running app.
// Usage: php tests/auth_test.php

declare(strict_types=1);

require __DIR__ . '/helpers.php';

$run = bin2hex(random_bytes(4));
$email = "owner-{$run}@example.test";
$password = bin2hex(random_bytes(12));
$orgName = "Test <Org> {$run}";

try {
    $owner = client($base);

    $r = $owner('/dashboard');
    check('dashboard requires login', $r['status'] === 303 && str_ends_with($r['location'], '/login'));

    $form = $owner('/register');
    $data = [
        '_token' => $form['token'], 'organization' => $orgName, 'name' => 'Test Owner',
        'email' => $email, 'password' => $password, 'password_confirmation' => $password,
    ];

    $r = $owner('/register', ['password' => 'short', 'password_confirmation' => 'short'] + $data);
    check('short password is rejected', $r['status'] === 422);

    $r = $owner('/register', ['password_confirmation' => $password . 'x'] + $data);
    check('mismatched passwords are rejected', $r['status'] === 422);

    $r = $owner('/register', $data);
    check('sign-up redirects to dashboard', $r['status'] === 303 && str_ends_with($r['location'], '/dashboard'));

    $r = $owner('/dashboard');
    check('dashboard shows the organization, escaped', str_contains($r['body'], "Test &lt;Org&gt; {$run}"));

    $stmt = $pdo->prepare('SELECT password_hash, role FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $row = $stmt->fetch();
    check('password is stored hashed, user is owner', $row && password_verify($password, $row['password_hash']) && $row['role'] === 'owner');

    $r = $owner('/logout', ['_token' => 'wrong']);
    check('logout without a valid token is refused', $r['status'] === 403);

    $r = $owner('/logout', ['_token' => $owner('/dashboard')['token']]);
    check('logout redirects to login', $r['status'] === 303);
    check('dashboard is closed after logout', $owner('/dashboard')['status'] === 303);

    $visitor = client($base);
    $token = $visitor('/register')['token'];
    $r = $visitor('/register', ['_token' => $token, 'email' => strtoupper($email)] + $data);
    check('duplicate email is rejected', $r['status'] === 422 && str_contains($r['body'], 'already registered'));

    $token = $visitor('/login')['token'];
    $r = $visitor('/login', ['_token' => $token, 'email' => $email, 'password' => 'not-the-password']);
    check('wrong password is rejected', $r['status'] === 422);

    $r = $visitor('/login', ['_token' => $token, 'email' => $email, 'password' => $password]);
    check('correct password logs in', $r['status'] === 303 && str_ends_with($r['location'], '/dashboard'));

    $attacker = client($base);
    $token = $attacker('/login')['token'];
    for ($i = 0; $i < 5; $i++) {
        $attacker('/login', ['_token' => $token, 'email' => $email, 'password' => 'guess-' . $i]);
    }
    $r = $attacker('/login', ['_token' => $token, 'email' => $email, 'password' => $password]);
    check('sixth attempt is blocked, even with the right password', $r['status'] === 429);

    $pdo->exec("DELETE FROM signup_attempts WHERE ip = '127.0.0.1'");
    $limited = startApp(['signups_per_hour' => 2]);
    $statuses = [];
    foreach ([1, 2, 3] as $i) {
        $spammer = client($limited);
        $statuses[] = $spammer('/register', ['_token' => $spammer('/register')['token'], 'email' => "limit{$i}-{$run}@example.test"] + $data)['status'];
    }
    check('sign-ups beyond the limit are refused', $statuses === [303, 303, 429]);
    $spammer = client($limited);
    $r = $spammer('/register', ['_token' => $spammer('/register')['token'], 'password' => 'short', 'password_confirmation' => 'short'] + $data);
    check('typing mistakes are not counted or blocked', $r['status'] === 422);
} finally {
    removeOrganization($pdo, $email);
    foreach ([1, 2, 3] as $i) {
        removeOrganization($pdo, "limit{$i}-{$run}@example.test");
    }
    $pdo->exec("DELETE FROM signup_attempts WHERE ip = '127.0.0.1'");
}

finish();
