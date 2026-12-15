<?php

// Removes expired links, old rate-limit records, abandoned sign-ups and stale sessions.
// The app also tidies up as it goes; run this daily (cron or Task Scheduler) on busy servers.
// Usage: php bin/cleanup.php

declare(strict_types=1);

use App\Core\Database;
use App\Core\EmailVerification;

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = Database::connect($config['db']);

$statements = [
    'expired password links'     => 'DELETE FROM password_resets WHERE COALESCE(expires_at, created_at + INTERVAL 1 DAY) < NOW()',
    'expired confirmation links' => 'DELETE FROM email_verifications WHERE created_at < NOW() - INTERVAL ' . EmailVerification::VALID_HOURS . ' HOUR',
    'old login failures'         => 'DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY',
    'old sign-up records'        => 'DELETE FROM signup_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY',
    'old wrong voting codes'     => 'DELETE FROM code_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY',
    'old public vote records'    => 'DELETE FROM public_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY',
];
foreach ($statements as $label => $sql) {
    printf("%-28s %d removed\n", $label, $pdo->exec($sql));
}

EmailVerification::purgeAbandoned($pdo);

$sessions = 0;
foreach (glob(BASE_PATH . '/storage/sessions/sess_*') ?: [] as $file) {
    if (filemtime($file) < time() - 7200 && @unlink($file)) {
        $sessions++;
    }
}
printf("%-28s %d removed\n", 'stale session files', $sessions);
