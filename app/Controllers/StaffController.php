<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\MailException;
use App\Core\Mailer;
use App\Core\Role;
use App\Core\View;
use PDOException;

/** Staff accounts of one organization. The owner's account cannot be changed here. */
final class StaffController extends Controller
{
    private const INVITE_HOURS = 72;

    public function index(): void
    {
        $this->page($this->staff('organization.manage'));
    }

    public function invite(): void
    {
        $user = $this->staff('organization.manage');
        $old = [
            'name'  => trim($this->input('name')),
            'email' => strtolower(trim($this->input('email'))),
            'role'  => $this->input('role'),
        ];
        $errors = [];

        if ($old['name'] === '' || mb_strlen($old['name']) > 150) {
            $errors[] = 'Enter their name (up to 150 characters).';
        }
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 190) {
            $errors[] = 'Enter a valid email address.';
        }
        if (!isset(Role::DESCRIPTIONS[$old['role']])) {
            $errors[] = 'Choose a role.';
        }

        if ($errors === []) {
            try {
                // The password is random and unknown to everyone until the invitation is used.
                $this->pdo()->prepare(
                    'INSERT INTO users (organization_id, name, email, password_hash, role) VALUES (?, ?, ?, ?, ?)'
                )->execute([
                    $user['organization_id'], $old['name'], $old['email'],
                    password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), $old['role'],
                ]);
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000') {
                    throw $e;
                }
                $errors[] = 'That email already has an account. Each email can belong to one organisation.';
            }
        }

        if ($errors !== []) {
            $this->page($user, $errors, $old, 422);

            return;
        }

        $id = (int) $this->pdo()->lastInsertId();
        $this->audit($user, 'staff.invited', "user {$id} as {$old['role']}");
        $this->sendInvitation($user, ['id' => $id] + $old);
    }

    public function resend(string $userId): void
    {
        $user = $this->staff('organization.manage');
        $member = $this->member($user, $userId);
        if ($member['email_verified_at'] !== null) {
            View::abort(409, 'Already active', 'This person has already accepted their invitation.');
        }

        $this->audit($user, 'staff.reinvited', "user {$member['id']}");
        $this->sendInvitation($user, $member);
    }

    public function changeRole(string $userId): void
    {
        $user = $this->staff('organization.manage');
        $member = $this->member($user, $userId);
        $role = $this->input('role');
        if (!isset(Role::DESCRIPTIONS[$role])) {
            View::abort(422, 'Unknown role', 'Choose a role from the list.');
        }

        $this->pdo()->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $member['id']]);
        $this->audit($user, 'staff.role_changed', "user {$member['id']}: {$member['role']} to {$role}");
        View::flash('Role updated.');
        View::redirect('staff');
    }

    public function disable(string $userId): void
    {
        $this->setDisabled($userId, true);
    }

    public function enable(string $userId): void
    {
        $this->setDisabled($userId, false);
    }

    private function setDisabled(string $userId, bool $disabled): never
    {
        $user = $this->staff('organization.manage');
        $member = $this->member($user, $userId);

        $this->pdo()->prepare('UPDATE users SET disabled_at = ' . ($disabled ? 'NOW()' : 'NULL') . ' WHERE id = ?')
            ->execute([$member['id']]);
        if ($disabled) {
            $this->pdo()->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$member['id']]);
        }

        $this->audit($user, $disabled ? 'staff.disabled' : 'staff.enabled', "user {$member['id']}");
        View::flash($disabled ? 'Account disabled. They are signed out.' : 'Account enabled.');
        View::redirect('staff');
    }

    /** Someone in the same organization who may be changed: not the owner and not yourself. */
    private function member(array $user, string $userId): array
    {
        $stmt = $this->pdo()->prepare(
            'SELECT id, name, email, role, email_verified_at FROM users WHERE id = ? AND organization_id = ?'
        );
        $stmt->execute([ctype_digit($userId) ? $userId : 0, $user['organization_id']]);
        $member = $stmt->fetch() ?: View::abort(404, 'Not found', 'That staff member does not exist.');

        if ($member['role'] === 'owner' || (int) $member['id'] === (int) $user['id']) {
            View::abort(403, 'Not allowed', 'You cannot change the owner or your own account here.');
        }

        return $member;
    }

    /** Emails a link for choosing a password. Without a mail server the link is shown to pass on. */
    private function sendInvitation(array $user, array $member): never
    {
        $token = bin2hex(random_bytes(32));
        $this->pdo()->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$member['id']]);
        $this->pdo()->prepare(
            'INSERT INTO password_resets (token_hash, user_id, expires_at)
             VALUES (?, ?, NOW() + INTERVAL ' . self::INVITE_HOURS . ' HOUR)'
        )->execute([hash('sha256', $token), $member['id']]);

        $link = rtrim($this->config['app_url'], '/') . '/reset-password?token=' . $token;

        if (!Mailer::isConfigured($this->config['mail'])) {
            View::flash("Email is not set up. Give {$member['name']} this link: {$link}");
            View::redirect('staff');
        }

        $body = "Hello {$member['name']},\n\n{$user['name']} added you to {$user['organization_name']} on "
            . "{$this->config['app_name']}. Choose your password here (the link works once, for "
            . self::INVITE_HOURS . " hours):\n\n{$link}\n";
        try {
            $mailer = new Mailer($this->config['mail']);
            $mailer->send($member['email'], "Your {$this->config['app_name']} invitation", $body);
            $mailer->close();
            View::flash('Invitation sent.');
        } catch (MailException $e) {
            error_log('Invitation mail failed: ' . $e->getMessage());
            View::flash('The account was saved, but the email failed. Use "Send again" later.', true);
        }
        View::redirect('staff');
    }

    private function page(array $user, array $errors = [], array $old = [], int $status = 200): void
    {
        $stmt = $this->pdo()->prepare(
            "SELECT id, name, email, role, email_verified_at, disabled_at FROM users
             WHERE organization_id = ? ORDER BY role = 'owner' DESC, name"
        );
        $stmt->execute([$user['organization_id']]);

        View::render('staff', [
            'title'   => 'Staff',
            'me'      => $user,
            'members' => $stmt->fetchAll(),
            'errors'  => $errors,
            'old'     => $old,
        ], $status);
    }
}
