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
            Database::connect($this->config['db'])->query('SELECT 1 FROM schema_migrations LIMIT 1');
            $ok = true;
        } catch (PDOException $e) {
            error_log('Health check failed: ' . $e->getMessage());
            $ok = false;
        }

        http_response_code($ok ? 200 : 503);
        header('Content-Type: application/json');
        echo json_encode(['status' => $ok ? 'ok' : 'database unavailable']);
    }
}
