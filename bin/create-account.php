<?php

// Creates an organisation and its owner account, approved and with the email already confirmed.
// For setting up your own account on a new server without needing email.
// Usage: php bin/create-account.php you@example.com "Your organisation" "Your name"
// The password is asked for on screen, so it never ends up in your command history.
// If the email already has an account, its password is changed instead.

declare(strict_types=1);

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';

$email = strtolower(trim($argv[1] ?? ''));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
    fwrite(STDERR, "Usage: php bin/create-account.php you@example.com \"Organisation\" \"Your name\"\n");
    exit(1);
}
$organization = trim($argv[2] ?? '') ?: 'My organisation';
$name = trim($argv[3] ?? '') ?: strstr($email, '@', true);

/** Reads a line without showing it where the terminal allows that. */
function askHidden(string $prompt): string
{
    // UNIVOTE_PASSWORD lets scripts and tests supply it; people should type it.
    if (($env = getenv('UNIVOTE_PASSWORD')) !== false) {
        return $env;
    }
    echo $prompt;
    $hide = PHP_OS_FAMILY !== 'Windows' && stream_isatty(STDIN);
    if ($hide) {
        shell_exec('stty -echo');
    }
    $line = rtrim((string) fgets(STDIN), "\r\n");
    if ($hide) {
        shell_exec('stty echo');
        echo "\n";
    }

    return $line;
}

$password = askHidden('Password: ');
$confirmation = getenv('UNIVOTE_PASSWORD') !== false ? $password : askHidden('Same password again: ');
if ($errors = Auth::passwordErrors($password, $confirmation)) {
    fwrite(STDERR, implode("\n", $errors) . "\n");
    exit(1);
}

$pdo = Database::connect($config['db']);
$hash = password_hash($password, PASSWORD_DEFAULT);

$stmt = $pdo->prepare('SELECT id, organization_id FROM users WHERE email = ?');
$stmt->execute([$email]);
if ($existing = $stmt->fetch()) {
    $pdo->prepare('UPDATE users SET password_hash = ?, email_verified_at = COALESCE(email_verified_at, NOW()), disabled_at = NULL WHERE id = ?')
        ->execute([$hash, $existing['id']]);
    $pdo->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$email]);
    Audit::record($pdo, (int) $existing['organization_id'], (int) $existing['id'], 'user.password_reset', 'from the command line');
    echo "{$email} already had an account. Its password is changed and it is enabled.\n";
    exit(0);
}

$pdo->beginTransaction();
$slug = trim(substr((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($organization)), 0, 70), '-') ?: 'org';
$slug .= '-' . bin2hex(random_bytes(3));
$pdo->prepare("INSERT INTO organizations (name, slug, status, timezone) VALUES (?, ?, 'approved', ?)")
    ->execute([$organization, $slug, $config['timezone']]);
$organizationId = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO users (organization_id, name, email, email_verified_at, password_hash, role) VALUES (?, ?, ?, NOW(), ?, 'owner')")
    ->execute([$organizationId, $name, $email, $hash]);
Audit::record($pdo, $organizationId, (int) $pdo->lastInsertId(), 'organization.registered', 'from the command line');
$pdo->commit();

echo "Account created for {$email} ({$organization}). Log in at " . rtrim($config['app_url'], '/') . "/login\n";
echo "Change the time zone under Settings if {$config['timezone']} is wrong.\n";
