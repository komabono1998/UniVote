<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\CandidatePhoto;
use App\Core\Election;
use App\Core\View;
use App\Core\VoterGroups;
use InvalidArgumentException;

/** Positions and candidates of a draft election, with each candidate's statement and photo. */
final class BallotSetupController extends Controller
{
    public function addPosition(string $id): void
    {
        [$user, $election] = $this->draftElection($id);
        $title = $this->requiredText('title', 200, $election, 'Enter a position title (up to 200 characters).');
        $kind = $this->input('kind') === 'motion' ? 'motion' : 'candidates';
        [$description, $seats, $group, $passRule] = $this->positionSettings($election, $kind);

        $positionId = $this->transaction(function () use ($election, $title, $kind, $description, $seats, $group, $passRule): int {
            $this->pdo()->prepare(
                'INSERT INTO positions (election_id, title, kind, description, seats, group_id, pass_rule, sort_order)
                 SELECT ?, ?, ?, ?, ?, ?, ?, COALESCE(MAX(sort_order), 0) + 1 FROM positions WHERE election_id = ?'
            )->execute([$election['id'], $title, $kind, $description, $seats, $group, $passRule, $election['id']]);
            $positionId = (int) $this->pdo()->lastInsertId();
            if ($kind === 'motion') {
                Election::addMotionChoices($this->pdo(), $positionId);
            }

            return $positionId;
        });

        $this->audit($user, 'position.created', "election {$election['id']}, position {$positionId}");
        $this->back($election, $kind === 'motion' ? 'Motion added, with Yes and No.' : 'Position added. Now add its candidates.', $positionId, false, $kind !== 'motion');
    }

    public function updatePosition(string $id, string $positionId): void
    {
        [$user, $election] = $this->draftElection($id);
        $position = $this->position($election, $positionId);
        $title = $this->requiredText('title', 200, $election, 'Enter a position title (up to 200 characters).');
        [$description, $seats, $group, $passRule] = $this->positionSettings($election, $position['kind']);

        $this->pdo()->prepare('UPDATE positions SET title = ?, description = ?, seats = ?, group_id = ?, pass_rule = ? WHERE id = ?')
            ->execute([$title, $description, $seats, $group, $passRule, $position['id']]);

        $this->audit($user, 'position.updated', "election {$election['id']}, position {$position['id']}");
        $this->back($election, 'Position saved.', $position['id']);
    }

    public function deletePosition(string $id, string $positionId): void
    {
        [$user, $election] = $this->draftElection($id);
        $position = $this->position($election, $positionId);

        $photos = Election::photos($this->pdo(), (int) $election['id'], (int) $position['id']);
        $this->pdo()->prepare('DELETE FROM positions WHERE id = ?')->execute([$position['id']]);
        array_map([CandidatePhoto::class, 'delete'], $photos);

        $this->audit($user, 'position.deleted', "election {$election['id']}, position {$position['id']}");
        $this->back($election, 'Position deleted.');
    }

    public function addCandidate(string $id, string $positionId): void
    {
        [$user, $election] = $this->draftElection($id);
        $position = $this->candidatesPosition($election, $positionId);
        [$name, $description, $manifesto] = $this->candidateFields($election, $position);
        $photo = $this->uploadedPhoto($election, $position);

        $this->pdo()->prepare(
            'INSERT INTO candidates (position_id, name, description, manifesto, photo, sort_order)
             SELECT ?, ?, ?, ?, ?, COALESCE(MAX(sort_order), 0) + 1 FROM candidates WHERE position_id = ?'
        )->execute([$position['id'], $name, $description, $manifesto, $photo, $position['id']]);
        $candidateId = $this->pdo()->lastInsertId();

        $this->audit($user, 'candidate.created', "election {$election['id']}, candidate {$candidateId}");
        $this->back($election, 'Candidate added. Add another, or move on.', $position['id'], false, true);
    }

    public function updateCandidate(string $id, string $positionId, string $candidateId): void
    {
        [$user, $election] = $this->draftElection($id);
        $position = $this->candidatesPosition($election, $positionId);
        $candidate = $this->candidate($position, $candidateId);
        [$name, $description, $manifesto] = $this->candidateFields($election, $position);
        $photo = $this->uploadedPhoto($election, $position)
            ?? ($this->input('remove_photo') === '1' ? null : $candidate['photo']);

        $this->pdo()->prepare('UPDATE candidates SET name = ?, description = ?, manifesto = ?, photo = ? WHERE id = ?')
            ->execute([$name, $description, $manifesto, $photo, $candidate['id']]);
        if ($photo !== $candidate['photo']) {
            CandidatePhoto::delete($candidate['photo']);
        }

        $this->audit($user, 'candidate.updated', "election {$election['id']}, candidate {$candidate['id']}");
        $this->back($election, 'Candidate saved.', $position['id']);
    }

    public function deleteCandidate(string $id, string $positionId, string $candidateId): void
    {
        [$user, $election] = $this->draftElection($id);
        $position = $this->candidatesPosition($election, $positionId);
        $candidate = $this->candidate($position, $candidateId);

        $this->pdo()->prepare('DELETE FROM candidates WHERE id = ?')->execute([$candidate['id']]);
        CandidatePhoto::delete($candidate['photo']);

        $this->audit($user, 'candidate.deleted', "election {$election['id']}, candidate {$candidate['id']}");
        $this->back($election, 'Candidate removed.', $position['id']);
    }

    private function position(array $election, string $positionId): array
    {
        $stmt = $this->pdo()->prepare('SELECT * FROM positions WHERE id = ? AND election_id = ?');
        $stmt->execute([ctype_digit($positionId) ? $positionId : 0, $election['id']]);

        return $stmt->fetch() ?: View::abort(404, 'Not found', 'That position does not exist.');
    }

    /** A position that has candidates; a motion's Yes and No cannot be changed. */
    private function candidatesPosition(array $election, string $positionId): array
    {
        $position = $this->position($election, $positionId);
        if ($position['kind'] === 'motion') {
            $this->back($election, 'A motion always has the answers Yes and No.', $position['id'], true);
        }

        return $position;
    }

    /**
     * Description, seats, group and pass rule from the position form.
     *
     * @return array{0: ?string, 1: int, 2: ?int, 3: string}
     */
    private function positionSettings(array $election, string $kind): array
    {
        $description = trim(str_replace("\r\n", "\n", $this->input('description')));
        if (mb_strlen($description) > 2000) {
            $this->back($election, 'Keep the description under 2000 characters.', null, true);
        }
        $seats = $this->input('seats');
        if ($kind === 'motion' || $seats === '') {
            $seats = '1';
        }
        if (!ctype_digit($seats) || (int) $seats < 1 || (int) $seats > 20) {
            $this->back($election, 'Seats must be a number from 1 to 20.', null, true);
        }

        $group = null;
        if ($this->input('group_id') !== '') {
            $groups = VoterGroups::all($this->pdo(), (int) $election['id']);
            $group = (int) $this->input('group_id');
            if (!isset($groups[$group])) {
                $this->back($election, 'That group does not exist.', null, true);
            }
        }

        return [$description !== '' ? $description : null, (int) $seats, $group,
            $this->input('pass_rule') === 'two_thirds' ? 'two_thirds' : 'majority'];
    }

    private function candidate(array $position, string $candidateId): array
    {
        $stmt = $this->pdo()->prepare('SELECT * FROM candidates WHERE id = ? AND position_id = ?');
        $stmt->execute([ctype_digit($candidateId) ? $candidateId : 0, $position['id']]);

        return $stmt->fetch() ?: View::abort(404, 'Not found', 'That candidate does not exist.');
    }

    /** @return array{0: string, 1: ?string, 2: ?string} name, short description and manifesto */
    private function candidateFields(array $election, array $position): array
    {
        $name = $this->requiredText('name', 150, $election, 'Enter a candidate name (up to 150 characters).', $position['id']);
        $description = trim($this->input('description'));
        $manifesto = trim(str_replace("\r\n", "\n", $this->input('manifesto')));

        if (mb_strlen($description) > 2000) {
            $this->back($election, 'Keep the description under 2000 characters.', $position['id'], true);
        }
        if (mb_strlen($manifesto) > 10000) {
            $this->back($election, 'Keep the manifesto under 10,000 characters.', $position['id'], true);
        }

        return [$name, $description !== '' ? $description : null, $manifesto !== '' ? $manifesto : null];
    }

    /** The stored name of a newly uploaded photo, or null when none was sent. */
    private function uploadedPhoto(array $election, array $position): ?string
    {
        $upload = $_FILES['photo'] ?? null;
        if (!CandidatePhoto::wasUploaded($upload)) {
            return null;
        }

        try {
            return CandidatePhoto::store($upload);
        } catch (InvalidArgumentException $e) {
            $this->back($election, $e->getMessage(), $position['id'], true);
        }
    }

    private function requiredText(string $key, int $max, array $election, string $error, int|string|null $positionId = null): string
    {
        $value = trim($this->input($key));

        if ($value === '' || mb_strlen($value) > $max) {
            $this->back($election, $error, $positionId, true);
        }

        return $value;
    }

    /** Back to the election page at the position. $openAdd opens that position's "Add a candidate" form, ready to type. */
    private function back(array $election, string $message, int|string|null $positionId = null, bool $isError = false, bool $openAdd = false): never
    {
        View::flash($message, $isError, $isError ? null : $this->nextAction($election));
        View::redirect("elections/{$election['id']}" . ($openAdd && $positionId ? "?add={$positionId}" : '') . ($positionId ? "#position-{$positionId}" : ''));
    }
}
