<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\View;

/** Positions and candidates of a draft election. */
final class BallotSetupController extends Controller
{
    public function addPosition(string $id): void
    {
        [$user, $election] = $this->draftElection($id);
        $title = $this->requiredText('title', 200, $election, 'Enter a position title (up to 200 characters).');

        $this->pdo()->prepare(
            'INSERT INTO positions (election_id, title, sort_order)
             SELECT ?, ?, COALESCE(MAX(sort_order), 0) + 1 FROM positions WHERE election_id = ?'
        )->execute([$election['id'], $title, $election['id']]);
        $positionId = $this->pdo()->lastInsertId();

        $this->audit($user, 'position.created', "election {$election['id']}, position {$positionId}");
        $this->back($election, 'Position added.', $positionId);
    }

    public function updatePosition(string $id, string $positionId): void
    {
        [$user, $election] = $this->draftElection($id);
        $position = $this->position($election, $positionId);
        $title = $this->requiredText('title', 200, $election, 'Enter a position title (up to 200 characters).');

        $this->pdo()->prepare('UPDATE positions SET title = ? WHERE id = ?')->execute([$title, $position['id']]);

        $this->audit($user, 'position.updated', "election {$election['id']}, position {$position['id']}");
        $this->back($election, 'Position saved.', $position['id']);
    }

    public function deletePosition(string $id, string $positionId): void
    {
        [$user, $election] = $this->draftElection($id);
        $position = $this->position($election, $positionId);

        $this->pdo()->prepare('DELETE FROM positions WHERE id = ?')->execute([$position['id']]);

        $this->audit($user, 'position.deleted', "election {$election['id']}, position {$position['id']}");
        $this->back($election, 'Position deleted.');
    }

    public function addCandidate(string $id, string $positionId): void
    {
        [$user, $election] = $this->draftElection($id);
        $position = $this->position($election, $positionId);
        [$name, $description] = $this->candidateFields($election, $position);

        $this->pdo()->prepare(
            'INSERT INTO candidates (position_id, name, description, sort_order)
             SELECT ?, ?, ?, COALESCE(MAX(sort_order), 0) + 1 FROM candidates WHERE position_id = ?'
        )->execute([$position['id'], $name, $description, $position['id']]);
        $candidateId = $this->pdo()->lastInsertId();

        $this->audit($user, 'candidate.created', "election {$election['id']}, candidate {$candidateId}");
        $this->back($election, 'Candidate added.', $position['id']);
    }

    public function updateCandidate(string $id, string $positionId, string $candidateId): void
    {
        [$user, $election] = $this->draftElection($id);
        $position = $this->position($election, $positionId);
        $candidate = $this->candidate($position, $candidateId);
        [$name, $description] = $this->candidateFields($election, $position);

        $this->pdo()->prepare('UPDATE candidates SET name = ?, description = ? WHERE id = ?')
            ->execute([$name, $description, $candidate['id']]);

        $this->audit($user, 'candidate.updated', "election {$election['id']}, candidate {$candidate['id']}");
        $this->back($election, 'Candidate saved.', $position['id']);
    }

    public function deleteCandidate(string $id, string $positionId, string $candidateId): void
    {
        [$user, $election] = $this->draftElection($id);
        $position = $this->position($election, $positionId);
        $candidate = $this->candidate($position, $candidateId);

        $this->pdo()->prepare('DELETE FROM candidates WHERE id = ?')->execute([$candidate['id']]);

        $this->audit($user, 'candidate.deleted', "election {$election['id']}, candidate {$candidate['id']}");
        $this->back($election, 'Candidate removed.', $position['id']);
    }

    private function position(array $election, string $positionId): array
    {
        $stmt = $this->pdo()->prepare('SELECT * FROM positions WHERE id = ? AND election_id = ?');
        $stmt->execute([ctype_digit($positionId) ? $positionId : 0, $election['id']]);

        return $stmt->fetch() ?: View::abort(404, 'Not found', 'That position does not exist.');
    }

    private function candidate(array $position, string $candidateId): array
    {
        $stmt = $this->pdo()->prepare('SELECT * FROM candidates WHERE id = ? AND position_id = ?');
        $stmt->execute([ctype_digit($candidateId) ? $candidateId : 0, $position['id']]);

        return $stmt->fetch() ?: View::abort(404, 'Not found', 'That candidate does not exist.');
    }

    /** @return array{0: string, 1: ?string} */
    private function candidateFields(array $election, array $position): array
    {
        $name = $this->requiredText('name', 150, $election, 'Enter a candidate name (up to 150 characters).', $position['id']);
        $description = trim($this->input('description'));

        if (mb_strlen($description) > 2000) {
            $this->back($election, 'Keep the description under 2000 characters.', $position['id'], true);
        }

        return [$name, $description !== '' ? $description : null];
    }

    private function requiredText(string $key, int $max, array $election, string $error, int|string|null $positionId = null): string
    {
        $value = trim($this->input($key));

        if ($value === '' || mb_strlen($value) > $max) {
            $this->back($election, $error, $positionId, true);
        }

        return $value;
    }

    private function back(array $election, string $message, int|string|null $positionId = null, bool $isError = false): never
    {
        View::flash($message, $isError);
        View::redirect("elections/{$election['id']}" . ($positionId ? "#position-{$positionId}" : ''));
    }
}
