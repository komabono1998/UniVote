<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\View;
use PDOException;

final class HomeController
{
    public function __construct(private array $config)
    {
    }

    public function index(): void
    {
        View::render('home', ['title' => 'Online voting']);
    }

    /** Reports whether the app can reach its migrated database. */
    public function health(): void
    {
        try {
            $pending = Database::pendingMigrations(Database::connect($this->config['db']));
            $status = $pending === [] ? 'ok' : 'database needs updating: run php database/migrate.php';
        } catch (PDOException $e) {
            error_log('Health check failed: ' . $e->getMessage());
            $status = 'database unavailable';
        }

        http_response_code($status === 'ok' ? 200 : 503);
        header('Content-Type: application/json');
        echo json_encode(['status' => $status]);
    }
}
