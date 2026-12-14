<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

final class Auth
{
    private const MIN_PASSWORD = 10;
    private const MAX_PASSWORD_BYTES = 72; // bcrypt ignores anything longer

    /** @return array<string, string> errors keyed by form field */
    public static function passwordErrors(#[\SensitiveParameter] string $password, #[\SensitiveParameter] string $confirmation): array
    {
        if (mb_strlen($password) < self::MIN_PASSWORD || strlen($password) > self::MAX_PASSWORD_BYTES) {
            return ['password' => 'Use ' . self::MIN_PASSWORD . ' to ' . self::MAX_PASSWORD_BYTES . ' characters.'];
        }

        return $password === $confirmation ? [] : ['password_confirmation' => 'The passwords do not match.'];
    }

    public static function login(int $userId, string $name, string $passwordHash): void
    {
        // New session id and CSRF token, so nothing planted before login carries over.
        session_regenerate_id(true);
        unset($_SESSION['csrf_token']);

        $_SESSION['user_id'] = $userId;
        $_SESSION['user_name'] = $name;
        $_SESSION['auth_stamp'] = hash('sha256', $passwordHash); // changes when the password does
    }

    public static function logout(): void
    {
        $_SESSION = [];
        $cookie = session_get_cookie_params();
        unset($cookie['lifetime']);
        setcookie(session_name(), '', ['expires' => time() - 3600] + $cookie);
        session_destroy();
    }

    public static function check(): bool
    {
        return isset($_SESSION['user_id']);
    }

    /** The signed-in organizer with their organization, confirmed or not; null when signed out. */
    public static function user(PDO $pdo): ?array
    {
        if (!self::check()) {
            return null;
        }

        $stmt = $pdo->prepare(
            'SELECT u.id, u.name, u.email, u.email_verified_at, u.role, u.organization_id, u.password_hash,
                    o.name AS organization_name, o.status AS organization_status, o.timezone
             FROM users u JOIN organizations o ON o.id = u.organization_id
             WHERE u.id = ? AND u.disabled_at IS NULL'
        );
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
        if ($user && hash_equals(hash('sha256', $user['password_hash']), $_SESSION['auth_stamp'] ?? '')) {
            unset($user['password_hash']);

            return View::$user = $user;
        }
        self::logout(); // the account is gone or disabled, or its password has changed

        return null;
    }

    /**
     * A signed-in staff member with a confirmed email in an approved organization, or a redirect.
     * Use the returned organization_id to scope every organizer query, and check Role::can().
     */
    public static function require(PDO $pdo): array
    {
        $user = self::user($pdo) ?? View::redirect('login');
        if ($user['email_verified_at'] === null) {
            View::redirect('verify-email');
        }
        if ($user['organization_status'] !== 'approved') {
            View::redirect('pending');
        }

        return $user;
    }

    /** Platform administrators are named in the settings file, so the app cannot grant the role. */
    public static function isSuperAdmin(?array $user, array $config): bool
    {
        return $user !== null
            && $user['email_verified_at'] !== null
            && in_array(strtolower($user['email']), array_map('strtolower', $config['super_admins']), true);
    }
}
