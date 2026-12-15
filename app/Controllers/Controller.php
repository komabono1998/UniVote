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
    /**
     * A button for whatever comes next with this election, for View::flash(): [label, path], or null when
     * nothing is left to do. Reads the election again, so it reflects the change just made.
     */
    protected function nextAction(array $election): ?array
    {
        $stmt = $this->pdo()->prepare('SELECT e.*, o.timezone FROM elections e JOIN organizations o ON o.id = e.organization_id WHERE e.id = ?');
        $stmt->execute([$election['id']]);
        $election = $stmt->fetch();
        $base = "elections/{$election['id']}";
        $next = \App\Core\Election::nextStep(\App\Core\Election::steps($election, \App\Core\Election::counts($this->pdo(), (int) $election['id'])));

        if (($next['key'] ?? null) === 'ballot') {
            // Straight to the first position that still needs candidates, with its form open.
            $stmt = $this->pdo()->prepare(
                'SELECT p.id, p.title FROM positions p WHERE p.election_id = ?
                 AND NOT EXISTS (SELECT 1 FROM candidates c WHERE c.position_id = p.id) ORDER BY p.sort_order, p.id LIMIT 1'
            );
            $stmt->execute([$election['id']]);
            $empty = $stmt->fetch();

            return $empty
                ? ["Next: candidates for {$empty['title']}", "{$base}?add={$empty['id']}#position-{$empty['id']}"]
                : ['Next: add a position', "{$base}#ballot"];
        }

        return match ($next['key'] ?? null) {
            'voters'  => ['Next: import voters', "{$base}/voters#add-voters"],
            'codes'   => ['Next: issue voting codes', "{$base}/voters#codes"],
            'open'    => ['Next: review and open voting', "{$base}#voting"],
            'results' => $election['live_results'] ? ['Watch live results', "{$base}/results"] : ['Manage voting', "{$base}#voting"],
            null      => ['View the results', "{$base}/results"],
            default   => null,
        };
    }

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
