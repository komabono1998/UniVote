<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;

/** Owner accounts made from the command line: bin/create-account.php and the default account. */
final class Account
{
    /**
     * Creates an organisation and its owner, approved and with the email confirmed.
     * Returns the new user's id.
     */
    public static function createOwner(PDO $pdo, string $timezone, string $email, #[\SensitiveParameter] string $password, string $organization, string $name): int
    {
        self::check($email, $password);

        $pdo->beginTransaction();
        try {
            $slug = trim(substr((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($organization)), 0, 70), '-') ?: 'org';
            $slug .= '-' . bin2hex(random_bytes(3));
            $pdo->prepare("INSERT INTO organizations (name, slug, status, timezone) VALUES (?, ?, 'approved', ?)")
                ->execute([$organization, $slug, $timezone]);
            $organizationId = (int) $pdo->lastInsertId();
            $pdo->prepare("INSERT INTO users (organization_id, name, email, email_verified_at, password_hash, role) VALUES (?, ?, ?, NOW(), ?, 'owner')")
                ->execute([$organizationId, $name, strtolower($email), password_hash($password, PASSWORD_DEFAULT)]);
            $userId = (int) $pdo->lastInsertId();
            Audit::record($pdo, $organizationId, $userId, 'organization.registered', 'from the command line');
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        return $userId;
    }

    /** Sets a new password on an existing account and re-enables it. */
    public static function resetPassword(PDO $pdo, array $user, #[\SensitiveParameter] string $password): void
    {
        self::check($user['email'], $password);
        $pdo->prepare('UPDATE users SET password_hash = ?, email_verified_at = COALESCE(email_verified_at, NOW()), disabled_at = NULL WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        $pdo->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$user['email']]);
        Audit::record($pdo, (int) $user['organization_id'], (int) $user['id'], 'user.password_reset', 'from the command line');
    }

    public static function find(PDO $pdo, string $email): ?array
    {
        $stmt = $pdo->prepare('SELECT id, organization_id, email FROM users WHERE email = ?');
        $stmt->execute([strtolower(trim($email))]);

        return $stmt->fetch() ?: null;
    }

    /**
     * Makes sure the 'default_account' from the settings exists. An existing account is left as it is,
     * so a password changed in the app is not put back. Returns a line to print, or null when none is set.
     */
    public static function ensureDefault(PDO $pdo, array $config): ?string
    {
        $default = $config['default_account'] ?? null;
        if (!is_array($default) || ($default['email'] ?? '') === '') {
            return null;
        }
        $email = strtolower(trim($default['email']));
        if (self::find($pdo, $email) !== null) {
            return "Default account {$email} already exists; its password was not changed.";
        }

        self::createOwner(
            $pdo,
            $config['timezone'],
            $email,
            (string) ($default['password'] ?? ''),
            trim($default['organization'] ?? '') ?: 'My organisation',
            trim($default['name'] ?? '') ?: (string) strstr($email, '@', true)
        );

        return "Default account {$email} created. Log in at " . rtrim($config['app_url'], '/') . '/login';
    }

    private static function check(string $email, #[\SensitiveParameter] string $password): void
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            throw new RuntimeException("Not a valid email address: {$email}");
        }
        if ($errors = Auth::passwordErrors($password, $password)) {
            throw new RuntimeException(implode(' ', $errors));
        }
    }
}
