<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\EmailVerification;
use App\Core\LoginThrottle;
use App\Core\Mailer;
use App\Core\SignupLimit;
use App\Core\View;
use DateTimeZone;
use PDO;
use PDOException;

final class AuthController extends Controller
{
    public function showRegister(): void
    {
        $this->redirectIfSignedIn();
        $this->registerForm();
    }

    public function register(): void
    {
        $this->redirectIfSignedIn();

        $old = [
            'organization' => trim($this->input('organization')),
            'name'         => trim($this->input('name')),
            'email'        => strtolower(trim($this->input('email'))),
            'timezone'     => $this->input('timezone') ?: $this->config['timezone'],
        ];
        $password = $this->input('password');
        $errors = [];

        if ($old['organization'] === '' || mb_strlen($old['organization']) > 150) {
            $errors['organization'] = 'Enter your organization name (up to 150 characters).';
        }
        if ($old['name'] === '' || mb_strlen($old['name']) > 150) {
            $errors['name'] = 'Enter your name (up to 150 characters).';
        }
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 190) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if (!in_array($old['timezone'], DateTimeZone::listIdentifiers(), true)) {
            $errors['timezone'] = 'Choose a time zone from the list.';
        }
        $errors += Auth::passwordErrors($password, $this->input('password_confirmation'));

        $pdo = Database::shared($this->config['db']);
        EmailVerification::purgeAbandoned($pdo);
        if (!isset($errors['email']) && $this->findUser($pdo, $old['email'])) {
            $errors['email'] = 'That email is already registered. Log in instead.';
        }

        // Only complete sign-ups count towards the limit, not typing mistakes.
        $onlyDuplicate = array_keys($errors) === ['email'] && str_contains($errors['email'], 'already registered');
        if (($errors === [] || $onlyDuplicate)
            && !SignupLimit::allow($pdo, $_SERVER['REMOTE_ADDR'] ?? 'unknown', (int) $this->config['signups_per_hour'])) {
            $this->registerForm($old, ['organization' => 'Too many sign-ups from your network. Try again in an hour.'], 429);

            return;
        }

        if ($errors !== []) {
            $this->registerForm($old, $errors, 422);

            return;
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        try {
            $pdo->beginTransaction();

            // With platform administrators configured, a new organisation waits for one of them.
            $admins = array_map('strtolower', $this->config['super_admins']);
            $status = $admins === [] || in_array($old['email'], $admins, true) ? 'approved' : 'pending';

            $pdo->prepare('INSERT INTO organizations (name, slug, status, timezone) VALUES (?, ?, ?, ?)')
                ->execute([$old['organization'], $this->uniqueSlug($pdo, $old['organization']), $status, $old['timezone']]);
            $organizationId = (int) $pdo->lastInsertId();

            $pdo->prepare('INSERT INTO users (organization_id, name, email, password_hash, role) VALUES (?, ?, ?, ?, ?)')
                ->execute([$organizationId, $old['name'], $old['email'], $passwordHash, 'owner']);
            $userId = (int) $pdo->lastInsertId();

            Audit::record($pdo, $organizationId, $userId, 'organization.registered');
            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            // Two sign-ups with the same email at the same moment.
            if ($e->getCode() === '23000' && $this->findUser($pdo, $old['email'])) {
                $this->registerForm($old, ['email' => 'That email is already registered. Log in instead.'], 422);

                return;
            }
            throw $e;
        }

        Auth::login($userId, $old['name'], $passwordHash);

        if (Mailer::isConfigured($this->config['mail'])) {
            if (EmailVerification::send($pdo, $this->config, $userId, $old['name'], $old['email']) !== 'sent') {
                View::flash('The confirmation email could not be sent. Use the button below to try again.', true);
            }
            View::redirect('verify-email');
        }

        // Without a mail server there is no way to confirm, so the account is usable straight away.
        $pdo->prepare('UPDATE users SET email_verified_at = NOW() WHERE id = ?')->execute([$userId]);
        View::redirect('dashboard');
    }

    public function showLogin(): void
    {
        $this->redirectIfSignedIn();
        $this->loginForm();
    }

    public function login(): void
    {
        $this->redirectIfSignedIn();

        $email = strtolower(trim($this->input('email')));
        $password = $this->input('password');

        if ($email === '' || strlen($email) > 190 || $password === '') {
            $this->loginForm($email, 'Enter your email and password.', 422);

            return;
        }

        $pdo = Database::shared($this->config['db']);
        $throttle = new LoginThrottle($pdo, $_SERVER['REMOTE_ADDR'] ?? 'unknown');

        if ($throttle->isBlocked($email)) {
            $this->loginForm($email, 'Too many failed attempts. Wait 15 minutes and try again.', 429);

            return;
        }

        $user = $this->findUser($pdo, $email);
        // Verify against a dummy hash for unknown emails so response time does not reveal which accounts exist.
        $hash = $user['password_hash'] ?? '$2y$10$ShnInOZnyC4vatGOmQrREOVh1z6wP5xG.nql9J55xqOXPM8Mm.FZ2';

        if (!password_verify($password, $hash) || !$user || $user['disabled_at'] !== null) {
            $throttle->recordFailure($email);
            $this->loginForm($email, 'Wrong email or password.', 422);

            return;
        }

        $throttle->clear($email);
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $user['id']]);
        }
        Audit::record($pdo, (int) $user['organization_id'], (int) $user['id'], 'user.login');

        Auth::login((int) $user['id'], $user['name'], $hash);
        View::redirect('dashboard');
    }

    public function logout(): void
    {
        Auth::logout();
        View::redirect('login');
    }

    private function registerForm(array $old = [], array $errors = [], int $status = 200): void
    {
        $old += ['timezone' => $this->config['timezone']];
        View::render('auth/register', ['title' => 'Register your organization', 'old' => $old, 'errors' => $errors], $status);
    }

    private function loginForm(string $email = '', ?string $error = null, int $status = 200): void
    {
        View::render('auth/login', ['title' => 'Log in', 'email' => $email, 'error' => $error], $status);
    }

    private function redirectIfSignedIn(): void
    {
        if (Auth::check()) {
            View::redirect('dashboard');
        }
    }

    private function findUser(PDO $pdo, string $email): ?array
    {
        $stmt = $pdo->prepare('SELECT id, organization_id, name, password_hash, disabled_at FROM users WHERE email = ?');
        $stmt->execute([$email]);

        return $stmt->fetch() ?: null;
    }

    private function uniqueSlug(PDO $pdo, string $name): string
    {
        $base = trim(substr((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), 0, 70), '-') ?: 'org';
        $stmt = $pdo->prepare('SELECT 1 FROM organizations WHERE slug = ?');
        $slug = $base;

        while (true) {
            $stmt->execute([$slug]);
            if (!$stmt->fetchColumn()) {
                return $slug;
            }
            $slug = $base . '-' . bin2hex(random_bytes(3));
        }
    }
}
