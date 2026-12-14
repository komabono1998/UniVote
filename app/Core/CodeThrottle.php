<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Limits wrong voting codes per network address in a 15 minute window.
 * Codes are far too long to guess, so this mainly stops one address from hammering
 * the server. The limit is generous because a whole campus can share one address.
 */
final class CodeThrottle
{
    public function __construct(private PDO $pdo, private string $ip, private int $limit)
    {
    }

    public function isBlocked(): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM code_attempts WHERE ip = ? AND attempted_at > NOW() - INTERVAL 15 MINUTE'
        );
        $stmt->execute([$this->ip]);

        return (int) $stmt->fetchColumn() >= $this->limit;
    }

    public function recordFailure(): void
    {
        $this->pdo->exec('DELETE FROM code_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
        $this->pdo->prepare('INSERT INTO code_attempts (ip) VALUES (?)')->execute([$this->ip]);
    }
}
