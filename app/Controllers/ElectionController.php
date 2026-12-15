<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\CandidatePhoto;
use App\Core\Election;
use App\Core\ElectionTypes;
use App\Core\View;
use App\Core\VoterGroups;
use DateTimeImmutable;

final class ElectionController extends Controller
{
    /** Format used by <input type="datetime-local">. */
    private const INPUT_DATE = 'Y-m-d\TH:i';

    public function create(): void
    {
        $this->staff('elections.manage');
        $type = (string) ($_GET['type'] ?? '');
        if (!ElectionTypes::exists($type)) {
            // First choose what kind of election it is; the form then starts with that type's defaults.
            View::render('elections/types', ['title' => 'New election', 'types' => ElectionTypes::all()]);

            return;
        }
        $defaults = ElectionTypes::get($type);
        $this->form(null, [
            'type'          => $type,
            'live_results'  => '1',
            'weighted'      => $defaults['weighted'] ? '1' : '0',
            'quorum'        => (string) ($defaults['quorum'] ?? ''),
            'add_suggested' => '1',
        ]);
    }

    public function store(): void
    {
        $user = $this->staff('elections.manage');
        [$data, $errors] = $this->validate();

        if ($errors !== []) {
            $this->form(null, $data, $errors, 422);

            return;
        }

        $pdo = $this->pdo();
        $pdo->beginTransaction();
        $pdo->prepare(
            'INSERT INTO elections (organization_id, title, description, starts_at, ends_at, live_results, weighted, quorum_percent, type)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$user['organization_id'], ...$this->columns($data), $data['type']]);
        $id = (int) $pdo->lastInsertId();

        $suggested = $data['add_suggested'] === '1' ? ElectionTypes::get($data['type'])['positions'] : [];
        $addPosition = $pdo->prepare('INSERT INTO positions (election_id, title, kind, description, seats, sort_order) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($suggested as $order => [$positionTitle, $kind, $seats, $text]) {
            $addPosition->execute([$id, $positionTitle, $kind, $text, $seats, $order + 1]);
            if ($kind === 'motion') {
                Election::addMotionChoices($pdo, (int) $pdo->lastInsertId());
            }
        }
        $pdo->commit();

        $this->audit($user, 'election.created', "election {$id}");
        View::flash($suggested === []
            ? 'Election created. Now add its positions and candidates.'
            : 'Election created with ' . count($suggested) . ' suggested positions. Rename or delete any of them, then add candidates.',
            false, $this->nextAction(['id' => $id]));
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
            'groups'    => VoterGroups::all($this->pdo(), (int) $election['id']),
            'labels'    => VoterGroups::labels($election),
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
            View::flash($blockers[0], true, $this->nextAction($election));
        } else {
            $this->pdo()->prepare("UPDATE elections SET status = 'open' WHERE id = ? AND status = 'draft'")
                ->execute([$election['id']]);
            $this->audit($user, 'election.opened', "election {$election['id']}");
            View::flash('The election is open. Share this address with voters: ' . rtrim($this->config['app_url'], '/') . '/vote', false, $this->nextAction($election));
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
        View::flash('The election is closed and the votes are counted.', false, ['View the results', "elections/{$election['id']}/results"]);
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
            'type'        => $election['type'],
            'weighted'    => (string) $election['weighted'],
            'quorum'      => (string) ($election['quorum_percent'] ?? ''),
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

        $this->pdo()->prepare('UPDATE elections SET title = ?, description = ?, starts_at = ?, ends_at = ?, live_results = ?, weighted = ?, quorum_percent = ?, type = ? WHERE id = ?')
            ->execute([...$this->columns($data), $data['type'], $election['id']]);

        $this->audit($user, 'election.updated', "election {$election['id']}");
        View::flash('Election saved.', false, $this->nextAction($election));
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
        View::flash($message, false, $this->nextAction($election));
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
            'type'        => ElectionTypes::exists($this->input('type')) ? $this->input('type') : 'general',
            'weighted'    => $this->input('weighted') === '1' ? '1' : '0',
            'quorum'      => trim($this->input('quorum')),
            'add_suggested' => $this->input('add_suggested') === '1' ? '1' : '0',
        ];
        $errors = [];
        if ($data['quorum'] !== '' && (!ctype_digit($data['quorum']) || (int) $data['quorum'] < 1 || (int) $data['quorum'] > 100)) {
            $errors['quorum'] = 'Enter a percentage from 1 to 100, or leave it empty for no quorum.';
        }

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
            (int) $data['weighted'],
            $data['quorum'] !== '' ? (int) $data['quorum'] : null,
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
