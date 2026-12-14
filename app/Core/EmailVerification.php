<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/** Confirms that an organizer owns the email address they signed up with. */
final class EmailVerification
{
    public const VALID_HOURS = 24;
    private const MAX_PER_HOUR = 3;

    /**
     * Emails a confirmation link.
     *
     * @return 'sent'|'limited'|'failed'
     */
    public static function send(PDO $pdo, array $config, int $userId, string $name, string $email): string
    {
        $pdo->exec('DELETE FROM email_verifications WHERE created_at < NOW() - INTERVAL ' . self::VALID_HOURS . ' HOUR');

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM email_verifications WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 HOUR');
        $stmt->execute([$userId]);
        if ($stmt->fetchColumn() >= self::MAX_PER_HOUR) {
            return 'limited';
        }

        $token = bin2hex(random_bytes(32));
        $link = rtrim($config['app_url'], '/') . '/verify-email?token=' . $token;
        $body = "Hello {$name},\n\nConfirm your email address to start using {$config['app_name']}. "
            . 'The link works for ' . self::VALID_HOURS . " hours:\n\n{$link}\n\n"
            . "If you did not sign up, ignore this message and do not open the link.\n";

        try {
            $mailer = new Mailer($config['mail']);
            $mailer->send($email, "Confirm your {$config['app_name']} email", $body);
            $mailer->close();
        } catch (MailException $e) {
            error_log('Verification mail failed: ' . $e->getMessage());

            return 'failed';
        }

        $pdo->prepare('INSERT INTO email_verifications (token_hash, user_id) VALUES (?, ?)')
            ->execute([hash('sha256', $token), $userId]);

        return 'sent';
    }

    /**
     * Removes sign-ups never confirmed within the link's lifetime, so no one can
     * hold on to an address they do not own. Such accounts cannot have created anything.
     */
    public static function purgeAbandoned(PDO $pdo): void
    {
        $pdo->exec(
            'DELETE FROM organizations WHERE id IN (
                 SELECT organization_id FROM users
                 WHERE email_verified_at IS NULL AND created_at < NOW() - INTERVAL ' . self::VALID_HOURS . ' HOUR
             )
             AND id NOT IN (SELECT organization_id FROM users WHERE email_verified_at IS NOT NULL)
             AND id NOT IN (SELECT organization_id FROM elections)'
        );
    }
}
