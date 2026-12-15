<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Election;
use App\Core\View;
use App\Core\VoterGroups;
use InvalidArgumentException;

/**
 * The voter groups of an election (colleges, faculties, classes, branches, regions...), their
 * level names, and positions made for every group of one level, such as a representative for each
 * faculty. Groups can be changed while the election is a draft.
 */
final class GroupController extends Controller
{
    public function index(string $id): void
    {
        [, $election] = $this->election($id, 'voters.view');
        $groups = VoterGroups::all($this->pdo(), (int) $election['id']);

        $stmt = $this->pdo()->prepare('SELECT group_id, COUNT(*) FROM positions WHERE election_id = ? AND group_id IS NOT NULL GROUP BY group_id');
        $stmt->execute([$election['id']]);

        View::render('elections/groups', [
            'title'     => 'Voter groups',
            'election'  => $election,
            'groups'    => $groups,
            'labels'    => VoterGroups::labels($election),
            'turnout'   => VoterGroups::turnout($this->pdo(), (int) $election['id'], $groups),
            'positions' => array_map('intval', $stmt->fetchAll(\PDO::FETCH_KEY_PAIR)),
            'next'      => $election['status'] === 'draft' ? $this->nextAction($election) : null,
        ]);
    }

    /** Adds groups from lines like "College of Science / Physics / Year 2", creating each level as needed. */
    public function add(string $id): void
    {
        [$user, $election] = $this->draftElection($id);
        $lines = array_filter(array_map('trim', preg_split('/\R/', $this->input('paths'))), fn ($l) => $l !== '');
        if ($lines === []) {
            $this->back($election, 'Type at least one group.', true);
        }
        if (count($lines) > 500) {
            $this->back($election, 'Add at most 500 groups at a time.', true);
        }

        $paths = [];
        foreach ($lines as $number => $line) {
            try {
                $paths[] = VoterGroups::parsePath($line);
            } catch (InvalidArgumentException $e) {
                $this->back($election, 'Line ' . ($number + 1) . ': ' . $e->getMessage(), true);
            }
        }

        $before = count(VoterGroups::all($this->pdo(), (int) $election['id']));
        $this->transaction(function () use ($paths, $election): void {
            foreach ($paths as $names) {
                VoterGroups::findOrCreate($this->pdo(), (int) $election['id'], $names);
            }
        });
        $added = count(VoterGroups::all($this->pdo(), (int) $election['id'])) - $before;

        $this->audit($user, 'groups.added', "election {$election['id']}: {$added} added");
        View::flash($added === 0 ? 'Those groups already exist.' : "{$added} group(s) added.", false,
            ['Next: a position for each group', "elections/{$election['id']}/groups#per-title"]);
        View::redirect("elections/{$election['id']}/groups");
    }

    public function labels(string $id): void
    {
        [$user, $election] = $this->draftElection($id);
        $labels = [];
        foreach ([1, 2, 3] as $level) {
            $label = trim($this->input("label{$level}"));
            if (mb_strlen($label) > 40) {
                $this->back($election, 'Keep each level name under 40 characters.', true);
            }
            $labels[] = $label !== '' ? $label : ['Group', 'Subgroup', 'Section'][$level - 1];
        }

        $this->pdo()->prepare('UPDATE elections SET group_labels = ? WHERE id = ?')
            ->execute([json_encode($labels, JSON_UNESCAPED_UNICODE), $election['id']]);
        $this->audit($user, 'groups.labels_changed', "election {$election['id']}");
        $this->back($election, 'Level names saved.');
    }

    public function rename(string $id, string $groupId): void
    {
        [$user, $election] = $this->draftElection($id);
        $group = $this->group($election, $groupId);
        $name = trim($this->input('name'));
        if ($name === '' || mb_strlen($name) > VoterGroups::MAX_NAME || preg_match('#[/>]#', $name)) {
            $this->back($election, 'Enter a name of up to ' . VoterGroups::MAX_NAME . ' characters, without / or >.', true);
        }

        $stmt = $this->pdo()->prepare('SELECT COUNT(*) FROM voter_groups WHERE election_id = ? AND parent_id <=> ? AND name = ? AND id <> ?');
        $stmt->execute([$election['id'], $group['parent_id'], $name, $group['id']]);
        if ((int) $stmt->fetchColumn() > 0) {
            $this->back($election, 'There is already a group with that name here.', true);
        }

        $this->pdo()->prepare('UPDATE voter_groups SET name = ? WHERE id = ?')->execute([$name, $group['id']]);
        $this->audit($user, 'group.renamed', "election {$election['id']}, group {$group['id']}");
        $this->back($election, 'Group renamed.');
    }

    public function delete(string $id, string $groupId): void
    {
        [$user, $election] = $this->draftElection($id);
        $group = $this->group($election, $groupId);

        $stmt = $this->pdo()->prepare(
            'SELECT (SELECT COUNT(*) FROM voter_groups WHERE parent_id = ?) AS children,
                    (SELECT COUNT(*) FROM voters WHERE group_id = ?) AS voters,
                    (SELECT COUNT(*) FROM positions WHERE group_id = ?) AS positions'
        );
        $stmt->execute([$group['id'], $group['id'], $group['id']]);
        $used = array_map('intval', $stmt->fetch());
        if (array_sum($used) > 0) {
            $this->back($election, "\"{$group['name']}\" still has " . implode(', ', array_filter([
                $used['children'] ? "{$used['children']} group(s) under it" : null,
                $used['voters'] ? "{$used['voters']} voter(s)" : null,
                $used['positions'] ? "{$used['positions']} position(s) for it" : null,
            ])) . '. Move or delete those first.', true);
        }

        $this->pdo()->prepare('DELETE FROM voter_groups WHERE id = ?')->execute([$group['id']]);
        $this->audit($user, 'group.deleted', "election {$election['id']}, group {$group['id']}");
        $this->back($election, 'Group deleted.');
    }

    /** Makes one position for every group of a level, such as "Faculty Representative – Faculty of Science". */
    public function positions(string $id): void
    {
        [$user, $election] = $this->draftElection($id);
        $title = trim($this->input('title'));
        $level = (int) $this->input('level');
        $seats = max(1, min(20, (int) $this->input('seats')));
        if ($title === '' || mb_strlen($title) > 120) {
            $this->back($election, 'Enter a position title of up to 120 characters.', true);
        }

        $groups = array_filter(VoterGroups::all($this->pdo(), (int) $election['id']), fn ($g) => $g['level'] === $level);
        if ($groups === []) {
            $this->back($election, 'There are no groups at that level yet.', true);
        }

        $added = $this->transaction(function () use ($groups, $title, $seats, $election): int {
            $exists = $this->pdo()->prepare('SELECT COUNT(*) FROM positions WHERE election_id = ? AND group_id = ? AND title = ?');
            $insert = $this->pdo()->prepare(
                "INSERT INTO positions (election_id, title, kind, seats, group_id, sort_order)
                 SELECT ?, ?, 'candidates', ?, ?, COALESCE(MAX(sort_order), 0) + 1 FROM positions WHERE election_id = ?"
            );
            $added = 0;
            foreach ($groups as $group) {
                $positionTitle = mb_substr("{$title} – {$group['name']}", 0, 200);
                $exists->execute([$election['id'], $group['id'], $positionTitle]);
                if ((int) $exists->fetchColumn() === 0) {
                    $insert->execute([$election['id'], $positionTitle, $seats, $group['id'], $election['id']]);
                    $added++;
                }
            }

            return $added;
        });

        $this->audit($user, 'positions.created_per_group', "election {$election['id']}: {$added} added");
        View::flash("{$added} position(s) added, one for each group.", false, $this->nextAction($election));
        View::redirect("elections/{$election['id']}#ballot");
    }

    private function group(array $election, string $groupId): array
    {
        $stmt = $this->pdo()->prepare('SELECT * FROM voter_groups WHERE id = ? AND election_id = ?');
        $stmt->execute([ctype_digit($groupId) ? $groupId : 0, $election['id']]);

        return $stmt->fetch() ?: View::abort(404, 'Not found', 'That group does not exist.');
    }

    private function back(array $election, string $message, bool $isError = false): never
    {
        View::flash($message, $isError);
        View::redirect("elections/{$election['id']}/groups");
    }
}
