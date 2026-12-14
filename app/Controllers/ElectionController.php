<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\CandidatePhoto;
use App\Core\Election;
use App\Core\View;
use DateTimeImmutable;

final class ElectionController extends Controller
{
    /** Format used by <input type="datetime-local">. */
    private const INPUT_DATE = 'Y-m-d\TH:i';

    public function create(): void
    {
        $this->staff('elections.manage');
        $this->form(null);
    }

    public function store(): void
    {
        $user = $this->staff('elections.manage');
        [$data, $errors] = $this->validate();

        if ($errors !== []) {
            $this->form(null, $data, $errors, 422);

            return;
        }

        $this->pdo()->prepare(
            'INSERT INTO elections (organization_id, title, description, starts_at, ends_at, live_results) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$user['organization_id'], ...$this->columns($data)]);
        $id = $this->pdo()->lastInsertId();

        $this->audit($user, 'election.created', "election {$id}");
        View::flash('Election created. Now add its positions and candidates.');
        View::redirect("elections/{$id}");
    }

    public function show(string $id): void
    {
        [, $election] = $this->election($id);

        $stmt = $this->pdo()->prepare(
            'SELECT COUNT(*) AS total, COALESCE(SUM(has_voted), 0) AS voted,
                    COALESCE(SUM(code_hash IS NULL), 0) AS without_code
             FROM voters WHERE election_id = ?'
        );
        $stmt->execute([$election['id']]);

        $steps = Election::steps($election, Election::counts($this->pdo(), (int) $election['id']));

        View::render('elections/show', [
            'title'     => $election['title'],
            'steps'     => $steps,
            'next'      => Election::nextStep($steps),
            'election'  => $election,
            'positions' => Election::ballot($this->pdo(), (int) $election['id']),
            'turnout'   => $stmt->fetch(),
            'state'     => Election::votingState($election),
            'blockers'  => $election['status'] === 'draft' ? Election::blockers($this->pdo(), $election) : [],
        ]);
    }

    public function open(string $id): void
    {
        [$user, $election] = $this->election($id, 'elections.control');
        if ($election['status'] !== 'draft') {
            View::abort(409, 'Election locked', 'Only a draft election can be opened.');
        }
        $blockers = Election::blockers($this->pdo(), $election);

        if ($blockers !== []) {
            View::flash($blockers[0], true);
        } else {
            $this->pdo()->prepare("UPDATE elections SET status = 'open' WHERE id = ? AND status = 'draft'")
                ->execute([$election['id']]);
            $this->audit($user, 'election.opened', "election {$election['id']}");
            View::flash('The election is open.');
        }

        View::redirect("elections/{$election['id']}");
    }

    /** Stops voting for a while, for example after a problem is reported. Ballots already cast stay. */
    public function pause(string $id): void
    {
        $this->changeStatus($id, 'open', 'paused', 'election.paused', 'Voting is paused. Voters are told to try again later.');
    }

    public function resume(string $id): void
    {
        $this->changeStatus($id, 'paused', 'open', 'election.resumed', 'Voting has resumed.');
    }

    /** Closing is final. It waits for ballots that are being cast at that moment. */
    public function close(string $id): void
    {
        [$user, $election] = $this->election($id, 'elections.control');

        $stmt = $this->pdo()->prepare("UPDATE elections SET status = 'closed' WHERE id = ? AND status IN ('open', 'paused')");
        $stmt->execute([$election['id']]);
        if ($stmt->rowCount() === 0) {
            View::abort(409, 'Not open', 'Only an open or paused election can be closed.');
        }

        $this->audit($user, 'election.closed', "election {$election['id']}");
        View::flash('The election is closed.');
        View::redirect("elections/{$election['id']}");
    }

    public function edit(string $id): void
    {
        [, $election] = $this->draftElection($id);

        $this->form($election, [
            'title'       => $election['title'],
            'description' => (string) $election['description'],
            'starts_at'   => $this->toInput($election['starts_at']),
            'ends_at'     => $this->toInput($election['ends_at']),
            'live_results' => (string) $election['live_results'],
        ]);
    }

    public function update(string $id): void
    {
        [$user, $election] = $this->draftElection($id);
        [$data, $errors] = $this->validate();

        if ($errors !== []) {
            $this->form($election, $data, $errors, 422);

            return;
        }

        $this->pdo()->prepare('UPDATE elections SET title = ?, description = ?, starts_at = ?, ends_at = ?, live_results = ? WHERE id = ?')
            ->execute([...$this->columns($data), $election['id']]);

        $this->audit($user, 'election.updated', "election {$election['id']}");
        View::flash('Election saved.');
        View::redirect("elections/{$election['id']}");
    }

    public function delete(string $id): void
    {
        [$user, $election] = $this->draftElection($id);

        $photos = Election::photos($this->pdo(), (int) $election['id']);
        $this->pdo()->prepare('DELETE FROM elections WHERE id = ?')->execute([$election['id']]);
        array_map([CandidatePhoto::class, 'delete'], $photos);

        $this->audit($user, 'election.deleted', "election {$election['id']}: {$election['title']}");
        View::flash('Election deleted.');
        View::redirect('dashboard');
    }

    /** Moves an election between open and paused. The update waits for ballots being cast. */
    private function changeStatus(string $id, string $from, string $to, string $action, string $message): void
    {
        [$user, $election] = $this->election($id, 'elections.control');

        $stmt = $this->pdo()->prepare('UPDATE elections SET status = ? WHERE id = ? AND status = ?');
        $stmt->execute([$to, $election['id'], $from]);
        if ($stmt->rowCount() === 0) {
            View::abort(409, 'Not possible', "The election is not {$from} at the moment.");
        }

        $this->audit($user, $action, "election {$election['id']}");
        View::flash($message);
        View::redirect("elections/{$election['id']}");
    }

    private function form(?array $election, array $old = [], array $errors = [], int $status = 200): void
    {
        View::render('elections/form', [
            'title'    => $election ? 'Edit election' : 'New election',
            'election' => $election,
            'old'      => $old,
            'errors'   => $errors,
        ], $status);
    }

    /** @return array{0: array<string, string>, 1: array<string, string>} the submitted values and any errors */
    private function validate(): array
    {
        $data = [
            'title'       => trim($this->input('title')),
            'description' => trim($this->input('description')),
            'starts_at'   => $this->input('starts_at'),
            'ends_at'     => $this->input('ends_at'),
            'live_results' => $this->input('live_results') === '1' ? '1' : '0',
        ];
        $errors = [];

        if ($data['title'] === '' || mb_strlen($data['title']) > 200) {
            $errors['title'] = 'Enter a title (up to 200 characters).';
        }
        if (mb_strlen($data['description']) > 2000) {
            $errors['description'] = 'Keep the description under 2000 characters.';
        }
        foreach (['starts_at', 'ends_at'] as $field) {
            if ($data[$field] !== '' && $this->parseDate($data[$field]) === null) {
                $errors[$field] = 'Enter a valid date and time.';
            }
        }
        if ($errors === [] && $data['starts_at'] !== '' && $data['ends_at'] !== '' && $data['ends_at'] <= $data['starts_at']) {
            $errors['ends_at'] = 'The end must be after the start.';
        }

        return [$data, $errors];
    }

    /** Validated values in the order title, description, starts_at, ends_at, live_results. */
    private function columns(array $data): array
    {
        return [
            $data['title'],
            $data['description'] !== '' ? $data['description'] : null,
            $this->parseDate($data['starts_at'])?->format('Y-m-d H:i:s'),
            $this->parseDate($data['ends_at'])?->format('Y-m-d H:i:s'),
            (int) $data['live_results'],
        ];
    }

    private function parseDate(string $value): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!' . self::INPUT_DATE, $value);

        // The round trip rejects rolled-over values such as 31 February.
        return $date && $date->format(self::INPUT_DATE) === $value ? $date : null;
    }

    private function toInput(?string $value): string
    {
        return $value === null ? '' : (new DateTimeImmutable($value))->format(self::INPUT_DATE);
    }
}
