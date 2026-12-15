<?php

declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;
use PDO;

/**
 * Groups of voters in one election, up to three levels deep: College > Faculty > Class,
 * Region > Branch, District > Sub-county > Parish, or whatever an organisation uses.
 * A position can be limited to one group, and then only voters in that group (or in a
 * group under it) see it on their ballot.
 */
final class VoterGroups
{
    public const MAX_LEVELS = 3;
    public const MAX_NAME = 120;

    /**
     * Every group of an election, in tree order, with 'path' (names from the top), 'depth' and
     * 'ancestors' (its own id and the ids above it).
     *
     * @return array<int, array{id: int, parent_id: ?int, name: string, level: int, path: string, ancestors: list<int>}>
     */
    public static function all(PDO $pdo, int $electionId): array
    {
        $stmt = $pdo->prepare('SELECT id, parent_id, name, level FROM voter_groups WHERE election_id = ? ORDER BY name, id');
        $stmt->execute([$electionId]);
        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[(int) $row['id']] = ['id' => (int) $row['id'], 'parent_id' => $row['parent_id'] === null ? null : (int) $row['parent_id'],
                'name' => $row['name'], 'level' => (int) $row['level']];
        }

        // Depth first from the top level, so children follow their parent.
        $children = [];
        foreach ($rows as $row) {
            $children[$row['parent_id'] ?? 0][] = $row['id'];
        }
        $ordered = [];
        $walk = function (int $parent, array $ancestors, string $path) use (&$walk, &$ordered, $children, $rows): void {
            foreach ($children[$parent] ?? [] as $id) {
                $row = $rows[$id];
                $row['ancestors'] = array_merge([$id], $ancestors);
                $row['path'] = $path === '' ? $row['name'] : "{$path} / {$row['name']}";
                $ordered[$id] = $row;
                $walk($id, $row['ancestors'], $row['path']);
            }
        };
        $walk(0, [], '');

        return $ordered;
    }

    /** The level names for an election, such as ['College', 'Faculty', 'Class']. */
    public static function labels(array $election): array
    {
        $labels = json_decode((string) ($election['group_labels'] ?? ''), true);
        if (!is_array($labels) || $labels === []) {
            $labels = ElectionTypes::get($election['type'] ?? 'general')['groups'];
        }

        return array_values(array_slice(array_map('strval', $labels), 0, self::MAX_LEVELS));
    }

    /**
     * Splits "College of Science / Physics / Year 2" into its names. ">" works too.
     *
     * @return list<string>
     */
    public static function parsePath(string $path): array
    {
        $names = array_values(array_filter(array_map('trim', preg_split('#\s*[/>]\s*#', $path)), fn ($n) => $n !== ''));
        if (count($names) > self::MAX_LEVELS) {
            throw new InvalidArgumentException('a group can be at most ' . self::MAX_LEVELS . ' levels deep.');
        }
        foreach ($names as $name) {
            if (mb_strlen($name) > self::MAX_NAME) {
                throw new InvalidArgumentException('a group name is longer than ' . self::MAX_NAME . ' characters.');
            }
        }

        return $names;
    }

    /**
     * The id of the group at this path, creating any part of it that is missing.
     * Names match without regard to case. Returns null for an empty path.
     *
     * @param list<string> $names
     */
    public static function findOrCreate(PDO $pdo, int $electionId, array $names): ?int
    {
        $parent = null;
        foreach ($names as $level => $name) {
            $stmt = $pdo->prepare('SELECT id FROM voter_groups WHERE election_id = ? AND parent_id <=> ? AND name = ?');
            $stmt->execute([$electionId, $parent, $name]);
            $id = $stmt->fetchColumn();
            if ($id === false) {
                $pdo->prepare('INSERT INTO voter_groups (election_id, parent_id, name, level) VALUES (?, ?, ?, ?)')
                    ->execute([$electionId, $parent, $name, $level + 1]);
                $id = $pdo->lastInsertId();
            }
            $parent = (int) $id;
        }

        return $parent;
    }

    /**
     * Voters and how many have voted, for every group with the groups under it included,
     * plus voters in no group under the key 0.
     *
     * @return array<int, array{voters: int, voted: int}>
     */
    public static function turnout(PDO $pdo, int $electionId, array $groups): array
    {
        $stmt = $pdo->prepare(
            'SELECT COALESCE(group_id, 0) AS g, COUNT(*) AS voters, COALESCE(SUM(has_voted), 0) AS voted
             FROM voters WHERE election_id = ? GROUP BY COALESCE(group_id, 0)'
        );
        $stmt->execute([$electionId]);
        $turnout = array_fill_keys(array_keys($groups), ['voters' => 0, 'voted' => 0]) + [0 => ['voters' => 0, 'voted' => 0]];
        foreach ($stmt->fetchAll() as $row) {
            $owners = (int) $row['g'] === 0 ? [0] : ($groups[(int) $row['g']]['ancestors'] ?? [0]);
            foreach ($owners as $id) {
                $turnout[$id]['voters'] += (int) $row['voters'];
                $turnout[$id]['voted'] += (int) $row['voted'];
            }
        }

        return $turnout;
    }

    /** Whether a voter in $voterGroup may vote on a position limited to $positionGroup (null = everyone). */
    public static function covers(array $groups, ?int $positionGroup, ?int $voterGroup): bool
    {
        return $positionGroup === null
            || ($voterGroup !== null && in_array($positionGroup, $groups[$voterGroup]['ancestors'] ?? [], true));
    }
}
