<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\MailException;
use App\Core\Mailer;
use App\Core\View;

/**
 * For platform administrators: approve and suspend organisations.
 * It deliberately shows no election contents, voters or results.
 */
final class PlatformController extends Controller
{
    public function index(): void
    {
        $this->superAdmin();

        $organizations = $this->pdo()->query(
            "SELECT o.id, o.name, o.status, o.created_at, u.name AS owner_name, u.email AS owner_email,
                    u.email_verified_at,
                    (SELECT COUNT(*) FROM elections e WHERE e.organization_id = o.id) AS elections
             FROM organizations o
             LEFT JOIN users u ON u.organization_id = o.id AND u.role = 'owner'
             ORDER BY o.status = 'pending' DESC, o.created_at DESC, o.id DESC"
        )->fetchAll();

        View::render('platform', ['title' => 'Platform', 'organizations' => $organizations]);
    }

    public function approve(string $id): void
    {
        $this->setStatus($id, 'approved');
    }

    public function suspend(string $id): void
    {
        $this->setStatus($id, 'suspended');
    }

    private function setStatus(string $id, string $status): never
    {
        $user = $this->superAdmin();

        $stmt = $this->pdo()->prepare(
            "SELECT o.id, o.name, o.status, u.email FROM organizations o
             LEFT JOIN users u ON u.organization_id = o.id AND u.role = 'owner'
             WHERE o.id = ?"
        );
        $stmt->execute([ctype_digit($id) ? $id : 0]);
        $organization = $stmt->fetch() ?: View::abort(404, 'Not found', 'That organisation does not exist.');

        if ((int) $organization['id'] === (int) $user['organization_id'] && $status === 'suspended') {
            View::abort(409, 'Not allowed', 'You cannot suspend your own organisation.');
        }

        $this->pdo()->prepare('UPDATE organizations SET status = ? WHERE id = ?')->execute([$status, $organization['id']]);
        // Recorded in that organisation's log, so its staff can see what was done to them.
        $this->audit(
            ['organization_id' => $organization['id'], 'id' => $user['id']],
            $status === 'approved' ? 'organization.approved' : 'organization.suspended'
        );

        if ($status === 'approved' && $organization['status'] === 'pending') {
            $this->notifyApproved($organization);
        }

        View::flash("{$organization['name']} is now {$status}.");
        View::redirect('platform');
    }

    private function notifyApproved(array $organization): void
    {
        if ($organization['email'] === null || !Mailer::isConfigured($this->config['mail'])) {
            return;
        }
        try {
            $mailer = new Mailer($this->config['mail']);
            $mailer->send(
                $organization['email'],
                "{$organization['name']} is approved",
                "Your organisation has been approved. Log in here:\n\n" . rtrim($this->config['app_url'], '/') . "/login\n"
            );
            $mailer->close();
        } catch (MailException $e) {
            error_log('Approval mail failed: ' . $e->getMessage());
        }
    }

    /** Anyone else is told the page does not exist. */
    private function superAdmin(): array
    {
        $user = Auth::user($this->pdo()) ?? View::redirect('login');
        if (!Auth::isSuperAdmin($user, $this->config)) {
            View::abort(404, 'Not found', 'That page does not exist.');
        }

        return $user;
    }
}
