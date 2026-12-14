<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Election;
use App\Core\View;

final class AuditController extends Controller
{
    private const PER_PAGE = 50;

    public function index(): void
    {
        $user = $this->staff('audit.view');

        $stmt = $this->pdo()->prepare('SELECT COUNT(*) FROM audit_log WHERE organization_id = ?');
        $stmt->execute([$user['organization_id']]);
        $pages = max(1, (int) ceil($stmt->fetchColumn() / self::PER_PAGE));
        $page = min($pages, max(1, (int) filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT)));

        // UNIX_TIMESTAMP keeps times right even if the database uses another time zone than the app.
        $stmt = $this->pdo()->prepare(
            'SELECT UNIX_TIMESTAMP(a.created_at) AS at, a.action, a.details, u.name
             FROM audit_log a LEFT JOIN users u ON u.id = a.user_id
             WHERE a.organization_id = ? ORDER BY a.id DESC LIMIT ? OFFSET ?'
        );
        $stmt->execute([$user['organization_id'], self::PER_PAGE, ($page - 1) * self::PER_PAGE]);

        View::render('audit', [
            'title'    => 'Audit log',
            'entries'  => $stmt->fetchAll(),
            'page'     => $page,
            'pages'    => $pages,
            'timezone' => Election::timezone($user),
        ]);
    }
}
