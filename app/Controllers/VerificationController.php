<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\EmailVerification;
use App\Core\Mailer;
use App\Core\View;
use Throwable;

final class VerificationController extends Controller
{
    /**
     * With a token, asks the visitor to confirm. Opening the link alone changes nothing,
     * because mail scanners open links too. Without one, shows the "check your email" page.
     */
    public function show(): void
    {
        $token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
        if ($token !== '') {
            $this->find($token);
            View::render('auth/verify_confirm', ['title' => 'Confirm your email', 'token' => $token]);

            return;
        }

        $user = $this->pendingUser();
        View::render('auth/verify_pending', ['title' => 'Check your email', 'email' => $user['email']]);
    }

    public function confirm(): void
    {
        $token = $this->input('token');
        $account = $this->find($token);
        $pdo = $this->pdo();

        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE users SET email_verified_at = NOW() WHERE id = ? AND email_verified_at IS NULL')
                ->execute([$account['user_id']]);
            $pdo->prepare('DELETE FROM email_verifications WHERE user_id = ?')->execute([$account['user_id']]);
            Audit::record($pdo, (int) $account['organization_id'], (int) $account['user_id'], 'user.email_verified');
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        View::flash('Your email address is confirmed.');
        View::redirect(Auth::check() ? 'dashboard' : 'login');
    }

    public function resend(): void
    {
        $user = $this->pendingUser();
        $result = Mailer::isConfigured($this->config['mail'])
            ? EmailVerification::send($this->pdo(), $this->config, (int) $user['id'], $user['name'], $user['email'])
            : 'failed';

        View::flash([
            'sent'    => 'A new link is on its way.',
            'limited' => 'Several links were sent recently. Check your spam folder or try again in an hour.',
            'failed'  => 'The email could not be sent. Try again later.',
        ][$result], $result !== 'sent');
        View::redirect('verify-email');
    }

    private function pendingUser(): array
    {
        $user = Auth::user($this->pdo()) ?? View::redirect('login');
        if ($user['email_verified_at'] !== null) {
            View::redirect('dashboard');
        }

        return $user;
    }

    private function find(string $token): array
    {
        $stmt = $this->pdo()->prepare(
            'SELECT v.user_id, u.organization_id
             FROM email_verifications v JOIN users u ON u.id = v.user_id
             WHERE v.token_hash = ? AND v.created_at > NOW() - INTERVAL ' . EmailVerification::VALID_HOURS . ' HOUR'
        );
        $stmt->execute([hash('sha256', $token)]);
        if ($account = $stmt->fetch()) {
            return $account;
        }

        View::flash('That confirmation link is no longer valid. Log in to get a new one.', true);
        View::redirect(Auth::check() ? 'verify-email' : 'login');
    }
}
