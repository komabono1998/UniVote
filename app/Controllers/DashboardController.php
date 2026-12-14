<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\View;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $user = Auth::require($this->pdo());

        $stmt = $this->pdo()->prepare(
            'SELECT id, title, status FROM elections WHERE organization_id = ? ORDER BY created_at DESC, id DESC'
        );
        $stmt->execute([$user['organization_id']]);

        View::render('dashboard', ['title' => 'Dashboard', 'user' => $user, 'elections' => $stmt->fetchAll()]);
    }
}
