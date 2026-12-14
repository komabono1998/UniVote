<?php

// Checks mail sending, password reset and emailed voting codes without sending real mail.
// Uses a fake mail server; only the database must be running.
// Usage: php tests/mail_test.php

declare(strict_types=1);

use App\Core\MailException;
use App\Core\Mailer;
use App\Core\VotingCode;

require __DIR__ . '/helpers.php';

$run = bin2hex(random_bytes(4));

/** Messages received so far, oldest first; the folder is then emptied. */
function inbox(string $dir): array
{
    $messages = [];
    foreach (glob("{$dir}/*.json") as $file) {
        $messages[] = json_decode(file_get_contents($file), true);
        unlink($file);
    }

    return $messages;
}

$email = "mail-{$run}@example.test";

try {
    [$smtpPort, $tlsPort, $sslPort] = [random_int(20000, 24999), random_int(25000, 29999), random_int(30000, 34999)];

    // A throwaway certificate for "127.0.0.1" lets the encrypted paths be tested with verification on.
    $opensslConfig = "{$dir}/openssl.cnf";
    file_put_contents($opensslConfig, "[req]\ndistinguished_name=dn\n[dn]\n[ext]\nsubjectAltName=IP:127.0.0.1\nbasicConstraints=CA:TRUE\n");
    $options = ['config' => $opensslConfig, 'private_key_bits' => 2048, 'x509_extensions' => 'ext', 'digest_alg' => 'sha256'];
    $key = openssl_pkey_new($options);
    $certificate = openssl_csr_sign(openssl_csr_new(['commonName' => '127.0.0.1'], $key, $options), null, $key, 1, $options);
    openssl_x509_export($certificate, $certPem);
    openssl_pkey_export($key, $keyPem, null, $options);
    file_put_contents("{$dir}/cert.pem", $certPem);
    file_put_contents("{$dir}/server.pem", $certPem . $keyPem);

    start(['tests/fake_smtp.php', (string) $smtpPort, $dir], $smtpPort);
    start(['tests/fake_smtp.php', (string) $tlsPort, $dir, 'tls', "{$dir}/server.pem"], $tlsPort);
    start(['tests/fake_smtp.php', (string) $sslPort, $dir, 'ssl', "{$dir}/server.pem"], $sslPort);

    $settings = ['host' => '127.0.0.1', 'port' => $smtpPort, 'encryption' => 'none', 'username' => 'tester',
        'password' => 'test-secret', 'from_address' => 'vote@example.test', 'from_name' => 'Élection Office', 'cafile' => ''];

    foreach (['tls' => $tlsPort, 'ssl' => $sslPort] as $mode => $port) {
        $secure = ['encryption' => $mode, 'port' => $port, 'cafile' => "{$dir}/cert.pem"] + $settings;
        $mailer = new Mailer($secure);
        $mailer->send('someone@example.test', 'Résumé of votes', ".leading dot\nñ");
        $mailer->close();
        $got = inbox($dir)[0] ?? null;
        check("{$mode}: message arrives encrypted and intact", $got && $got['secure'] && $got['body'] === ".leading dot\nñ" && str_contains($got['headers'], '=?UTF-8?B?'));

        try {
            (new Mailer(['cafile' => ''] + $secure))->connect();
            check("{$mode}: untrusted certificate is refused", false);
        } catch (MailException) {
            check("{$mode}: untrusted certificate is refused", true);
        }
    }

    try {
        (new Mailer(['password' => 'wrong'] + $settings))->connect();
        check('wrong password is reported', false);
    } catch (MailException $e) {
        check('wrong password is reported without echoing it', str_contains($e->getMessage(), '535') && !str_contains($e->getMessage(), 'wrong'));
    }
    try {
        (new Mailer(['host' => 'mail.example.test'] + $settings))->connect();
        check('unencrypted mail to another machine is refused', false);
    } catch (MailException $e) {
        check('unencrypted mail to another machine is refused', str_contains($e->getMessage(), 'encryption'));
    }

    // The web app, running against the fake server.
    $base = startApp(['mail' => $settings]);

    [$owner, $token] = signUp($base, $email);
    $post = fn (string $path, array $data = []): array => $owner($path, ['_token' => $token] + $data);

    // Email verification.
    $verified = fn (string $address): bool => value($pdo, 'SELECT email_verified_at FROM users WHERE email = ?', [$address]) !== null;
    $linkIn = function (array $messages): string {
        preg_match('/verify-email\?token=([a-f0-9]{64})/', $messages[0]['body'] ?? '', $m);

        return $m[1] ?? '';
    };
    $verification = $linkIn(inbox($dir));
    check('sign-up emails a confirmation link', $verification !== '' && !$verified($email));
    $r = $owner('/dashboard');
    check('an unconfirmed account cannot use the dashboard', str_ends_with($r['location'], '/verify-email'));
    check('nor create an election', str_ends_with($post('/elections', ['title' => 'Too early'])['location'], '/verify-email'));
    check('the waiting page shows the address', str_contains($owner('/verify-email')['body'], $email));
    for ($i = 0; $i < 4; $i++) {
        $post('/verify-email/resend');
    }
    check('confirmation emails are limited per hour', count(inbox($dir)) === 2);
    check('opening the link alone confirms nothing', $owner("/verify-email?token={$verification}")['status'] === 200 && !$verified($email));
    $r = $post('/verify-email', ['token' => $verification]);
    check('confirming unlocks the account', $verified($email) && str_ends_with($r['location'], '/dashboard') && $owner('/dashboard')['status'] === 200);
    check('the link cannot be reused', str_ends_with($owner("/verify-email?token={$verification}")['location'], '/verify-email'));

    // An address nobody confirmed is freed after a day.
    $squatted = "squat-{$run}@example.test";
    signUp($base, $squatted);
    inbox($dir);
    $pdo->prepare('UPDATE users SET created_at = NOW() - INTERVAL 2 DAY WHERE email = ?')->execute([$squatted]);
    $before = value($pdo, 'SELECT id FROM users WHERE email = ?', [$squatted]);
    signUp($base, $squatted);
    $after = value($pdo, 'SELECT id FROM users WHERE email = ?', [$squatted]);
    check('an abandoned sign-up is replaced', $after !== false && $after !== $before);
    check('confirmed accounts are kept', $verified($email));

    // A password reset also confirms the address.
    inbox($dir);
    $guest = client($base);
    $guestToken = $guest('/forgot-password')['token'];
    $guest('/forgot-password', ['_token' => $guestToken, 'email' => $squatted]);
    preg_match('/token=([a-f0-9]{64})/', inbox($dir)[0]['body'] ?? '', $m);
    $secret = bin2hex(random_bytes(12));
    $guest('/reset-password', ['_token' => $guestToken, 'token' => $m[1] ?? '', 'password' => $secret, 'password_confirmation' => $secret]);
    check('resetting the password confirms the address', $verified($squatted));

    // Emailed voting codes.
    $election = basename($post('/elections', ['title' => 'Mail test'])['location']);
    $path = "/elections/{$election}";
    $list = "{$path}/voters";
    $post($list, ['list' => "v1, Alex\nv2, Sam, sam-{$run}@example.test\nv3, Bo, bounce@example.test\nauto-{$run}@example.test"]);
    $voter = function (string $identifier) use ($pdo, $election): array {
        $stmt = $pdo->prepare('SELECT * FROM voters WHERE election_id = ? AND identifier = ?');
        $stmt->execute([$election, $identifier]);

        return $stmt->fetch();
    };
    check('an email identifier is used as the address', $voter("auto-{$run}@example.test")['email'] === "auto-{$run}@example.test");
    $post($list, ['list' => "v1, Alex, alex-{$run}@example.test"]);
    check('re-importing fills in a missing email', $voter('v1')['email'] === "alex-{$run}@example.test");
    check('a bad email rejects the import', $post($list, ['list' => 'v9, X, not-an-email'])['status'] === 422);

    $post("{$list}/email");
    $messages = array_column(inbox($dir), null, 'to');
    check('codes are emailed, the bounce does not stop the rest', count($messages) === 3);
    preg_match('/code: ([A-Z0-9-]{19})/', $messages["alex-{$run}@example.test"]['body'] ?? '', $m);
    $code = $m[1] ?? '';
    check('the emailed code is the valid one', $voter('v1')['code_hash'] === VotingCode::hash($code) && $voter('v1')['code_emailed'] === 1);
    check('the email links to the voting page', str_contains($messages["alex-{$run}@example.test"]['body'], "{$base}/vote"));
    check('a failed send leaves the voter without a new code', $voter('v3')['code_hash'] === null && $voter('v3')['code_emailed'] === 0);
    check('the organizer page does not show the code', !str_contains($owner($list)['body'], $code));

    $post("{$list}/email");
    check('already emailed voters are not sent another', inbox($dir) === [] && $voter('v1')['code_hash'] === VotingCode::hash($code));

    $post("{$list}/{$voter('v1')['id']}/email");
    check('one voter can be sent a new code', count(inbox($dir)) === 1 && $voter('v1')['code_hash'] !== VotingCode::hash($code));
    check('emailing is audited', (int) value($pdo, "SELECT COUNT(*) FROM audit_log a JOIN users u ON u.id = a.user_id WHERE u.email = ? AND a.action LIKE '%emailed'", [$email]) === 3);

    // Password reset.
    $visitor = client($base);
    $visitorToken = $visitor('/forgot-password')['token'];
    $visitor('/forgot-password', ['_token' => $visitorToken, 'email' => "nobody-{$run}@example.test"]);
    check('no mail for an unknown address', inbox($dir) === []);
    $visitor('/forgot-password', ['_token' => $visitorToken, 'email' => $email]);
    $messages = inbox($dir);
    preg_match('/token=([a-f0-9]{64})/', $messages[0]['body'] ?? '', $m);
    $reset = $m[1] ?? '';
    check('reset link is emailed', $reset !== '' && $messages[0]['to'] === $email);
    check('only the token hash is stored', (int) value($pdo, 'SELECT COUNT(*) FROM password_resets WHERE token_hash = ?', [hash('sha256', $reset)]) === 1);

    $page = $visitor("/reset-password?token={$reset}");
    check('the link opens the form', $page['status'] === 200 && str_contains($page['body'], $reset));
    check('a made-up link is refused', $visitor('/reset-password?token=' . str_repeat('0', 64))['status'] === 303);
    $new = bin2hex(random_bytes(12));
    $form = ['_token' => $visitorToken, 'token' => $reset, 'password' => $new, 'password_confirmation' => $new];
    check('a short password is rejected', $visitor('/reset-password', ['password' => 'short'] + $form)['status'] === 422);
    $r = $visitor('/reset-password', $form);
    check('password is changed', str_ends_with($r['location'], '/login'));
    check('the link works only once', str_ends_with($visitor('/reset-password', $form)['location'], '/forgot-password'));
    check('sessions using the old password are signed out', $owner('/dashboard')['status'] === 303);
    $visitorToken = $visitor('/login')['token'];
    $r = $visitor('/login', ['_token' => $visitorToken, 'email' => $email, 'password' => $new]);
    check('the new password logs in', str_ends_with($r['location'], '/dashboard') && $visitor('/dashboard')['status'] === 200);

    // A staff invitation sent by email.
    inbox($dir);
    $invitee = "staff-{$run}@example.test";
    $visitor('/staff', ['_token' => $visitor('/vote')['token'], 'name' => 'Helper', 'email' => $invitee, 'role' => 'auditor']);
    $messages = inbox($dir);
    preg_match('/token=([a-f0-9]{64})/', $messages[0]['body'] ?? '', $m);
    check('a staff invitation is emailed', ($messages[0]['to'] ?? '') === $invitee && isset($m[1]));
    check('it stays valid for days, not an hour', (int) value($pdo, 'SELECT COUNT(*) FROM password_resets
        WHERE token_hash = ? AND expires_at > NOW() + INTERVAL 70 HOUR', [hash('sha256', $m[1] ?? '')]) === 1);

    $other = client($base);
    $otherToken = $other('/forgot-password')['token'];
    for ($i = 0; $i < 5; $i++) {
        $other('/forgot-password', ['_token' => $otherToken, 'email' => $email]);
    }
    check('reset emails are limited per hour', count(inbox($dir)) === 3);
} finally {
    removeOrganization($pdo, $email);
    removeOrganization($pdo, "squat-{$run}@example.test");
}

finish();
