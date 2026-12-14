<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

final class SignupLimit
{
    /**
     * Counts this sign-up against the caller's address and says whether it is allowed.
     * Recording before counting means simultaneous requests cannot slip past the limit.
     */
    public static function allow(PDO $pdo, string $ip, int $perHour): bool
    {
        $pdo->exec('DELETE FROM signup_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
        $pdo->prepare('INSERT INTO signup_attempts (ip) VALUES (?)')->execute([$ip]);
        $id = $pdo->lastInsertId();

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM signup_attempts WHERE ip = ? AND attempted_at > NOW() - INTERVAL 1 HOUR');
        $stmt->execute([$ip]);
        if ($stmt->fetchColumn() <= $perHour) {
            return true;
        }

        // A refused attempt does not count, so the wait is never extended by retrying.
        $pdo->prepare('DELETE FROM signup_attempts WHERE id = ?')->execute([$id]);

        return false;
    }
}
