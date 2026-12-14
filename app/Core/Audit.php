<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/** Records organizer actions. Never use this for anything a voter does with a ballot. */
final class Audit
{
    public static function record(PDO $pdo, int $organizationId, int $userId, string $action, ?string $details = null): void
    {
        $pdo->prepare('INSERT INTO audit_log (organization_id, user_id, action, details) VALUES (?, ?, ?, ?)')
            ->execute([$organizationId, $userId, $action, $details]);
    }
}
