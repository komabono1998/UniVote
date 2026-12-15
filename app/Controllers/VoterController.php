<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Mailer;
use App\Core\View;
use App\Core\VoterGroups;
use App\Core\VoterList;
use PDOException;

/**
 * Voter list of one election. The list can change only while the election is a draft;
 * codes can be issued until it closes (see VoterCodeController).
 */
final class VoterController extends VoterBaseController
{
    private const PER_PAGE = 100;
    private const MAX_UPLOAD_BYTES = 1_000_000;

    public function index(string $id): void
    {
        [, $election] = $this->election($id, 'voters.view');
        $this->page($election);
    }

    public function import(string $id): void
    {
        [$user, $election] = $this->draftElection($id);
        $pasted = $this->input('list');
        $upload = $_FILES['file'] ?? null;

        if (is_array($upload) && ($upload['error'] ?? null) !== UPLOAD_ERR_NO_FILE) {
            if ($upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > self::MAX_UPLOAD_BYTES) {
                $this->page($election, ['The file could not be uploaded. The limit is 1 MB.'], $pasted, 422);

                return;
            }
            $text = (string) file_get_contents($upload['tmp_name']);
            if (str_contains($text, "\0")) {
                $this->page($election, ['That is not a text file. In Excel, save it as CSV first.'], $pasted, 422);

                return;
            }
        } else {
            $text = $pasted;
        }

        [$rows, $errors] = VoterList::parse($text);
        if ($errors !== []) {
            $this->page($election, $errors, $pasted, 422);

            return;
        }

        $pdo = $this->pdo();
        // A voter already on the list (same identifier) is updated from the file: each detail that is
        // filled in replaces the old one, and an empty cell keeps it. A new address has not been sent
        // the current code, so it can be emailed again (set before email changes: MariaDB goes left to right).
        $insert = $pdo->prepare(
            'INSERT INTO voters (election_id, identifier, name, email, group_id, weight) VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE name = COALESCE(VALUES(name), name),
                 code_emailed = IF(VALUES(email) IS NULL OR email <=> VALUES(email), code_emailed, 0),
                 email = COALESCE(VALUES(email), email),
                 group_id = COALESCE(VALUES(group_id), group_id), weight = IF(? IS NULL, weight, VALUES(weight))'
        );
        $added = 0;
        $updated = 0;

        $this->transaction(function () use ($rows, $insert, $election, $pdo, &$added, &$updated): void {
            foreach ($rows as [$identifier, $name, $email, $path, $weight]) {
                $group = VoterGroups::findOrCreate($pdo, (int) $election['id'], $path);
                $insert->execute([$election['id'], $identifier, $name, $email, $group, $weight ?? 1, $weight]);
                // MariaDB reports 1 for a new row, 2 for a changed one and 0 for no change.
                $added += $insert->rowCount() === 1 ? 1 : 0;
                $updated += $insert->rowCount() === 2 ? 1 : 0;
            }
        });

        $skipped = count($rows) - $added - $updated;
        $this->audit($user, 'voters.imported', "election {$election['id']}: {$added} added, {$updated} updated");
        View::flash("{$added} voter(s) added."
            . ($updated ? " {$updated} already on the list were updated." : '')
            . ($skipped ? " {$skipped} already on the list had no changes." : ''), false, $this->nextAction($election));
        $this->back($election);
    }

    /** A blank register to fill in, in the same columns the import reads. */
    public function template(string $id): void
    {
        [, $election] = $this->election($id, 'voters.view');
        $labels = VoterGroups::labels($election);
        $weighted = (bool) $election['weighted'];

        $this->sendCsv($election, 'voter-register-template', [
            ['# Voter register for "' . $election['title'] . '". One voter per row; only the identifier is required.'],
            ['# Group: write the path from the top, such as "' . implode(' / ', array_slice($labels, 0, 2) ?: ['Group']) . '"; new groups are created for you.'
                . ($weighted ? ' Weight: shares or units (a whole number).' : '')],
            ['# Rows starting with # are ignored. Save as CSV and upload it on the Voters page.'],
            $this->columns($election),
        ]);
    }

    /** The register as it stands, in the template's columns: edit it and upload it again to update the list. */
    public function export(string $id): void
    {
        [, $election] = $this->election($id, 'voters.view');
        $groups = VoterGroups::all($this->pdo(), (int) $election['id']);
        $stmt = $this->pdo()->prepare('SELECT identifier, name, email, group_id, weight FROM voters WHERE election_id = ? ORDER BY identifier');
        $stmt->execute([$election['id']]);

        $rows = [$this->columns($election)];
        foreach ($stmt->fetchAll() as $voter) {
            $row = [$voter['identifier'], (string) $voter['name'], (string) $voter['email'], $groups[(int) $voter['group_id']]['path'] ?? ''];
            if ($election['weighted']) {
                $row[] = (string) $voter['weight'];
            }
            $rows[] = array_map([VoterList::class, 'safeCell'], $row);
        }
        $this->sendCsv($election, 'voter-register', $rows);
    }

    /** @return list<string> */
    private function columns(array $election): array
    {
        return $election['weighted'] ? ['identifier', 'name', 'email', 'group', 'weight'] : ['identifier', 'name', 'email', 'group'];
    }

    /** @param list<list<string>> $rows */
    private function sendCsv(array $election, string $prefix, array $rows): void
    {
        $file = $prefix . '-' . trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($election['title'])), '-') . "-{$election['id']}.csv";
        header('Cache-Control: no-store');
        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"{$file}\"");
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // so Excel reads names with accents correctly
        foreach ($rows as $row) {
            fputcsv($out, $row, ',', '"', '');
        }
    }

    /** Adds one voter to a draft election's list. */
    public function add(string $id): void
    {
        [$user, $election] = $this->draftElection($id);
        $fields = $this->voterFields();

        [$group, $weight] = $this->groupAndWeight($election);
        $error = VoterList::rowError(...$fields) ?? VoterList::weightError($weight);
        if ($error === null) {
            try {
                $this->pdo()->prepare('INSERT INTO voters (election_id, identifier, name, email, group_id, weight) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$election['id'], ...VoterList::row(...$fields), $group, $weight === '' ? 1 : (int) $weight]);
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000') {
                    throw $e;
                }
                $error = 'that identifier is already on the list.';
            }
        }
        if ($error !== null) {
            View::flash('Voter not added: ' . $error, true);
            $this->back($election);
        }

        $voterId = $this->pdo()->lastInsertId();
        $this->audit($user, 'voter.added', "election {$election['id']}, voter {$voterId}");
        View::flash('Voter added.', false, $this->nextAction($election));
        $this->back($election);
    }

    /**
     * Form to correct a voter's details. Name and email can be fixed until the election closes,
     * for example when a code was sent to a mistyped address; the identifier only in a draft.
     */
    public function edit(string $id, string $voterId): void
    {
        [, $election] = $this->editableList($id);
        $voter = $this->voter($election, $voterId);
        $this->editForm($election, $voter, [
            'identifier' => $voter['identifier'],
            'name'       => (string) $voter['name'],
            'email'      => (string) $voter['email'],
        ]);
    }

    public function update(string $id, string $voterId): void
    {
        [$user, $election] = $this->editableList($id);
        $voter = $this->voter($election, $voterId);
        $old = array_combine(['identifier', 'name', 'email'], $this->voterFields());
        $draft = $election['status'] === 'draft';
        if (!$draft) {
            $old['identifier'] = $voter['identifier'];
        }
        // The group and weight decide what a voter may vote on and how much it counts, so they lock when voting opens.
        [$group, $weight] = $draft ? $this->groupAndWeight($election) : [$voter['group_id'], (string) $voter['weight']];
        $old += ['group_id' => (string) $group, 'weight' => $weight];

        $error = VoterList::rowError($old['identifier'], $old['name'], $old['email']) ?? VoterList::weightError($weight);
        if ($error !== null) {
            $this->editForm($election, $voter, $old, ucfirst($error), 422);

            return;
        }

        [$identifier, $name, $email] = VoterList::row($old['identifier'], $old['name'], $old['email']);
        try {
            // A new address has not been sent the current code, so it can be emailed again.
            $this->pdo()->prepare(
                'UPDATE voters SET identifier = ?, name = ?, email = ?, group_id = ?, weight = ?,
                        code_emailed = IF(email <=> ?, code_emailed, 0)
                 WHERE id = ?'
            )->execute([$identifier, $name, $email, $group, $weight === '' ? 1 : (int) $weight, $email, $voter['id']]);
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
            $this->editForm($election, $voter, $old, 'Another voter already has that identifier.', 422);

            return;
        }

        $this->audit($user, 'voter.updated', "election {$election['id']}, voter {$voter['id']}");
        View::flash('Voter saved.');
        $this->back($election);
    }

    public function delete(string $id, string $voterId): void
    {
        [$user, $election] = $this->draftElection($id);
        $voter = $this->voter($election, $voterId);

        $this->pdo()->prepare('DELETE FROM voters WHERE id = ?')->execute([$voter['id']]);

        $this->audit($user, 'voter.deleted', "election {$election['id']}, voter {$voter['id']}");
        View::flash('Voter removed.');
        $this->back($election);
    }

    public function deleteAll(string $id): void
    {
        [$user, $election] = $this->draftElection($id);

        $stmt = $this->pdo()->prepare('DELETE FROM voters WHERE election_id = ?');
        $stmt->execute([$election['id']]);

        $this->audit($user, 'voters.cleared', "election {$election['id']}: {$stmt->rowCount()}");
        View::flash('Voter list cleared.');
        $this->back($election);
    }

    /** @return array{0: string, 1: string, 2: string} trimmed identifier, name and email from the form */
    /** The group chosen in the form (null for none) and the weight as typed. @return array{0: ?int, 1: string} */
    private function groupAndWeight(array $election): array
    {
        $group = $this->input('group_id');
        $groups = VoterGroups::all($this->pdo(), (int) $election['id']);

        return [isset($groups[(int) $group]) ? (int) $group : null, trim($this->input('weight'))];
    }

    private function voterFields(): array
    {
        return [trim($this->input('identifier')), trim($this->input('name')), strtolower(trim($this->input('email')))];
    }

    private function editableList(string $id): array
    {
        [$user, $election] = $this->election($id, 'elections.manage');
        if ($election['status'] === 'closed') {
            View::abort(409, 'Election closed', 'The voter list of a closed election cannot be changed.');
        }

        return [$user, $election];
    }

    private function editForm(array $election, array $voter, array $old, ?string $error = null, int $status = 200): void
    {
        View::render('voters/edit', [
            'title'    => 'Edit voter',
            'groups'   => VoterGroups::all($this->pdo(), (int) $election['id']),
            'election' => $election,
            'voter'    => $voter,
            'old'      => $old,
            'error'    => $error,
        ], $status);
    }

    private function page(array $election, array $errors = [], string $pasted = '', int $status = 200): void
    {
        $stmt = $this->pdo()->prepare(
            'SELECT COUNT(*) AS total,
                    COALESCE(SUM(has_voted), 0) AS voted,
                    COALESCE(SUM(code_hash IS NULL AND has_voted = 0), 0) AS without_code,
                    COALESCE(SUM(email IS NOT NULL AND has_voted = 0), 0) AS with_email,
                    COALESCE(SUM(email IS NOT NULL AND has_voted = 0 AND code_emailed = 0), 0) AS to_email
             FROM voters WHERE election_id = ?'
        );
        $stmt->execute([$election['id']]);
        $counts = $stmt->fetch();

        // Search matches the identifier, name or email anywhere; % and _ are taken literally.
        $search = mb_substr(trim((string) filter_input(INPUT_GET, 'q')), 0, 190);
        $groups = VoterGroups::all($this->pdo(), (int) $election['id']);
        $groupFilter = (int) filter_input(INPUT_GET, 'group', FILTER_VALIDATE_INT);
        $where = 'election_id = ?';
        $params = [$election['id']];
        if (isset($groups[$groupFilter])) {
            // The chosen group and every group under it.
            $inside = array_keys(array_filter($groups, fn ($g) => in_array($groupFilter, $g['ancestors'], true)));
            $where .= ' AND group_id IN (' . implode(',', array_map('intval', $inside)) . ')';
        } else {
            $groupFilter = 0;
        }
        if ($search !== '') {
            $like = '%' . addcslashes($search, '\\%_') . '%';
            $where .= ' AND (identifier LIKE ? OR name LIKE ? OR email LIKE ?)';
            array_push($params, $like, $like, $like);
        }

        $stmt = $this->pdo()->prepare("SELECT COUNT(*) FROM voters WHERE {$where}");
        $stmt->execute($params);
        $matches = (int) $stmt->fetchColumn();

        $pages = max(1, (int) ceil($matches / self::PER_PAGE));
        $page = min($pages, max(1, (int) filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT)));

        $stmt = $this->pdo()->prepare(
            "SELECT id, identifier, name, email, group_id, weight, has_voted, code_emailed, code_hash IS NOT NULL AS has_code
             FROM voters WHERE {$where} ORDER BY identifier LIMIT ? OFFSET ?"
        );
        $stmt->execute([...$params, self::PER_PAGE, ($page - 1) * self::PER_PAGE]);

        View::render('voters/index', [
            'title'    => 'Voters',
            'election' => $election,
            'voters'   => $stmt->fetchAll(),
            'counts'   => $counts,
            'page'     => $page,
            'pages'    => $pages,
            'search'   => $search,
            'groups'   => $groups,
            'groupFilter' => $groupFilter,
            'matches'  => $matches,
            'errors'   => $errors,
            'pasted'   => $pasted,
            'canEmail' => Mailer::isConfigured($this->config['mail']),
            'next'     => $election['status'] === 'draft' ? $this->nextAction($election) : null,
        ], $status);
    }
}
