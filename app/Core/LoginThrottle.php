<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Limits failed logins in a 15 minute window. Limits are tied to the caller's IP,
 * so someone else guessing cannot lock the real owner out from their own network.
 */
final class LoginThrottle
{
    private const PER_ACCOUNT = 5;
    private const PER_IP = 20;

    public function __construct(private PDO $pdo, private string $ip)
    {
    }

    public function isBlocked(string $email): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) AS total, COALESCE(SUM(email = ?), 0) AS for_email
             FROM login_attempts
             WHERE ip = ? AND attempted_at > NOW() - INTERVAL 15 MINUTE'
        );
        $stmt->execute([$email, $this->ip]);
        $count = $stmt->fetch();

        return $count['for_email'] >= self::PER_ACCOUNT || $count['total'] >= self::PER_IP;
    }

    public function recordFailure(string $email): void
    {
        $this->pdo->exec('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
        $this->pdo->prepare('INSERT INTO login_attempts (email, ip) VALUES (?, ?)')
            ->execute([$email, $this->ip]);
    }

    public function clear(string $email): void
    {
        $this->pdo->prepare('DELETE FROM login_attempts WHERE email = ? AND ip = ?')
            ->execute([$email, $this->ip]);
    }
}
