<?php

// Creates an organisation and its owner account, approved and with the email already confirmed.
// For setting up your own account on a new server without needing email.
// Usage: php bin/create-account.php you@example.com "Your organisation" "Your name"
// The password is asked for on screen, so it never ends up in your command history.
// If the email already has an account, its password is changed instead.

declare(strict_types=1);

use App\Core\Account;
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

if ($existing = Account::find($pdo, $email)) {
    Account::resetPassword($pdo, $existing, $password);
    echo "{$email} already had an account. Its password is changed and it is enabled.\n";
    exit(0);
}

Account::createOwner($pdo, $config['timezone'], $email, $password, $organization, $name);
echo "Account created for {$email} ({$organization}). Log in at " . rtrim($config['app_url'], '/') . "/login\n";
echo "Change the time zone under Settings if {$config['timezone']} is wrong.\n";
