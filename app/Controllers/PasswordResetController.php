<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\MailException;
use App\Core\Mailer;
use App\Core\View;
use Throwable;

final class PasswordResetController extends Controller
{
    private const VALID_MINUTES = 60;
    private const MAX_PER_HOUR = 3;

    public function showRequest(): void
    {
        $this->requestForm();
    }

    /** Answers the same way whether or not the email has an account. */
    public function request(): void
    {
        $email = strtolower(trim($this->input('email')));

        if (!Mailer::isConfigured($this->config['mail'])) {
            $this->requestForm(503);

            return;
        }

        $stmt = $this->pdo()->prepare('SELECT id, name, email FROM users WHERE email = ? AND disabled_at IS NULL');
        $stmt->execute([$email]);
        if ($user = $stmt->fetch()) {
            $this->sendLink($user);
        }

        View::flash('If that email has an account, a reset link is on its way. It works for ' . self::VALID_MINUTES . ' minutes.');
        View::redirect('login');
    }

    public function showReset(): void
    {
        $token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
        $this->findReset($token);

        View::render('auth/reset', ['title' => 'Choose a new password', 'token' => $token, 'errors' => []]);
    }

    public function reset(): void
    {
        $token = $this->input('token');
        $reset = $this->findReset($token);
        $password = $this->input('password');

        $errors = Auth::passwordErrors($password, $this->input('password_confirmation'));
        if ($errors !== []) {
            View::render('auth/reset', ['title' => 'Choose a new password', 'token' => $token, 'errors' => $errors], 422);

            return;
        }

        $pdo = $this->pdo();
        $pdo->beginTransaction();
        try {
            // Deleting first makes the link single use, even if submitted twice at once.
            $stmt = $pdo->prepare('DELETE FROM password_resets WHERE token_hash = ?');
            $stmt->execute([hash('sha256', $token)]);
            if ($stmt->rowCount() !== 1) {
                $pdo->rollBack();
                $this->expired();
            }

            $pdo->prepare('UPDATE users SET password_hash = ?, email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $reset['user_id']]);
            $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$reset['user_id']]);
            $pdo->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$reset['email']]);
            Audit::record($pdo, (int) $reset['organization_id'], (int) $reset['user_id'], 'user.password_reset');
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        // Sessions opened with the old password are rejected by Auth::require().
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['auth_stamp']);
        View::flash('Your password has been changed. Log in with the new one.');
        View::redirect('login');
    }

    private function sendLink(array $user): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM password_resets WHERE COALESCE(expires_at, created_at + INTERVAL 1 DAY) < NOW()');

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 HOUR');
        $stmt->execute([$user['id']]);
        if ($stmt->fetchColumn() >= self::MAX_PER_HOUR) {
            return; // stops the form being used to flood someone's inbox
        }

        $token = bin2hex(random_bytes(32));
        $pdo->prepare('INSERT INTO password_resets (token_hash, user_id) VALUES (?, ?)')
            ->execute([hash('sha256', $token), $user['id']]);

        $link = rtrim($this->config['app_url'], '/') . '/reset-password?token=' . $token;
        $body = "Hello {$user['name']},\n\nUse this link to choose a new password. It works once, for "
            . self::VALID_MINUTES . " minutes:\n\n{$link}\n\nIf you did not ask for this, ignore this message.\n";

        try {
            $mailer = new Mailer($this->config['mail']);
            $mailer->send($user['email'], "Reset your {$this->config['app_name']} password", $body);
            $mailer->close();
        } catch (MailException $e) {
            error_log('Password reset mail failed: ' . $e->getMessage());
        }
    }

    private function findReset(string $token): array
    {
        $stmt = $this->pdo()->prepare(
            'SELECT r.user_id, u.email, u.organization_id
             FROM password_resets r JOIN users u ON u.id = r.user_id
             WHERE r.token_hash = ? AND u.disabled_at IS NULL
               AND COALESCE(r.expires_at, r.created_at + INTERVAL ' . self::VALID_MINUTES . ' MINUTE) > NOW()'
        );
        $stmt->execute([hash('sha256', $token)]);

        return $stmt->fetch() ?: $this->expired();
    }

    private function expired(): never
    {
        View::flash('That reset link is no longer valid. Ask for a new one.', true);
        View::redirect('forgot-password');
    }

    private function requestForm(int $status = 200): void
    {
        View::render('auth/forgot', [
            'title'     => 'Reset your password',
            'available' => Mailer::isConfigured($this->config['mail']),
        ], $status);
    }
}
