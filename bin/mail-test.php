<?php

// Sends one message with your mail settings, to check they work.
// Usage: php bin/mail-test.php you@example.com

declare(strict_types=1);

use App\Core\MailException;
use App\Core\Mailer;

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';
$to = $argv[1] ?? '';

if ($to === '' || !Mailer::isConfigured($config['mail'])) {
    exit("Fill in the 'mail' settings in config/local.php, then run: php bin/mail-test.php you@example.com\n");
}

try {
    $mailer = new Mailer($config['mail']);
    $mailer->send($to, "{$config['app_name']} test message", "Your mail settings work.\n");
    $mailer->close();
    echo "Sent to {$to}. Check the inbox and spam folder.\n";
} catch (MailException $e) {
    echo "Failed: {$e->getMessage()}\n";
    exit(1);
}
