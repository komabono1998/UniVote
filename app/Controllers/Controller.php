<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Role;
use App\Core\View;
use PDO;

abstract class Controller
{
    public function __construct(protected array $config)
    {
    }

    protected function pdo(): PDO
    {
        return Database::shared($this->config['db']);
    }

    /** A POSTed text field, or '' when missing or not text. */
    protected function input(string $key): string
    {
        $value = $_POST[$key] ?? '';

        return is_string($value) ? $value : '';
    }

    protected function authorize(array $user, string $permission): void
    {
        if (!Role::can($user['role'], $permission)) {
            View::abort(403, 'Not allowed', 'Your role does not allow this.');
        }
    }

    /** The signed-in staff member, provided their role has the permission. */
    protected function staff(string $permission): array
    {
        $user = Auth::require($this->pdo());
        $this->authorize($user, $permission);

        return $user;
    }

    /**
     * The signed-in organizer and one of their organization's elections.
     * Another organization's election is reported as not found.
     *
     * @return array{0: array, 1: array}
     */
    protected function election(string $id, string $permission = 'elections.view'): array
    {
        $user = $this->staff($permission);

        $stmt = $this->pdo()->prepare(
            'SELECT e.*, o.timezone FROM elections e JOIN organizations o ON o.id = e.organization_id
             WHERE e.id = ? AND e.organization_id = ?'
        );
        $stmt->execute([ctype_digit($id) ? $id : 0, $user['organization_id']]);
        $election = $stmt->fetch() ?: View::abort(404, 'Not found', 'That election does not exist.');

        return [$user, $election];
    }

    /** Like election(), for changes: only a draft may be edited. */
    protected function draftElection(string $id): array
    {
        [$user, $election] = $this->election($id, 'elections.manage');

        if ($election['status'] !== 'draft') {
            View::abort(409, 'Election locked', 'Only draft elections can be changed.');
        }

        return [$user, $election];
    }

    /**
     * Runs the callback in a database transaction and returns its result.
     * Anything thrown rolls the transaction back and is passed on.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    protected function transaction(callable $work): mixed
    {
        $pdo = $this->pdo();
        $pdo->beginTransaction();
        try {
            $result = $work();
            $pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    protected function audit(array $user, string $action, ?string $details = null): void
    {
        Audit::record($this->pdo(), (int) $user['organization_id'], (int) $user['id'], $action, $details);
    }
}
