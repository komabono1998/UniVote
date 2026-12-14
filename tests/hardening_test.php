<?php

// Checks the limit on wrong voting codes and the security headers.
// Usage: php tests/hardening_test.php

declare(strict_types=1);

require __DIR__ . '/helpers.php';

$pdo->exec("DELETE FROM code_attempts WHERE ip = '127.0.0.1'");

try {
    $limited = startApp(['code_failures_per_15_minutes' => 3]);
    $voter = client($limited);
    $token = $voter('/vote')['token'];

    for ($i = 0; $i < 3; $i++) {
        $r = $voter('/vote', ['_token' => $token, 'identifier' => 'x', 'code' => 'AAAA-BBBB-CCCC-DDD' . $i]);
    }
    check('wrong codes are refused normally', $r['status'] === 422);

    $r = $voter('/vote', ['_token' => $token, 'identifier' => 'x', 'code' => 'AAAA-BBBB-CCCC-DDDZ']);
    check('too many wrong codes are blocked', $r['status'] === 429 && str_contains($r['body'], 'Too many wrong codes'));
    check('a fresh browser on the same network is blocked too', client($limited)('/vote', ['_token' => client($limited)('/vote')['token']])['status'] !== 200);
    check('only failures are stored', (int) value($pdo, "SELECT COUNT(*) FROM code_attempts WHERE ip = ?", ['127.0.0.1']) === 3);

    $page = client($base)('/login')['body'];
    foreach (['Content-Security-Policy', 'X-Frame-Options', 'Cross-Origin-Opener-Policy', 'Permissions-Policy', 'X-Content-Type-Options'] as $header) {
        check("{$header} header is sent", preg_match('/^' . preg_quote($header, '/') . ':/mi', $page) === 1);
    }
} finally {
    $pdo->exec("DELETE FROM code_attempts WHERE ip = '127.0.0.1'");
}

finish();
