<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

final class Results
{
    /**
     * The live count of an open or paused election, moved on in steps of $every ballots.
     *
     * @return array{results: ?array, counted: int, ballots: int, next: int, voters: int, voted: int}
     *   results is null until the first $every ballots are in; counted is how many ballots it includes.
     */
    public static function live(PDO $pdo, int $electionId, int $every): array
    {
        $every = max(1, $every);
        $stmt = $pdo->prepare(
            'SELECT (SELECT COUNT(*) FROM ballots WHERE election_id = ?) AS ballots,
                    COUNT(*) AS voters, COALESCE(SUM(has_voted), 0) AS voted
             FROM voters WHERE election_id = ?'
        );
        $stmt->execute([$electionId, $electionId]);
        ['ballots' => $ballots, 'voters' => $voters, 'voted' => $voted] = array_map('intval', $stmt->fetch());

        $stmt = $pdo->prepare('SELECT ballots, tally FROM live_tallies WHERE election_id = ?');
        $stmt->execute([$electionId]);
        $snapshot = $stmt->fetch() ?: null;
        $counted = $snapshot === null ? 0 : (int) $snapshot['ballots'];

        if ($ballots >= $counted + $every) {
            $results = self::tally($pdo, $electionId);
            $counted = $results['ballots'];
            $pdo->prepare('REPLACE INTO live_tallies (election_id, ballots, tally) VALUES (?, ?, ?)')
                ->execute([$electionId, $counted, json_encode($results, JSON_THROW_ON_ERROR)]);
        } else {
            $results = $snapshot === null ? null : json_decode($snapshot['tally'], true, 512, JSON_THROW_ON_ERROR);
        }

        return ['results' => $results, 'counted' => $counted, 'ballots' => $ballots, 'next' => $counted + $every,
            'voters' => $voters, 'voted' => $voted];
    }

    /**
     * Counts for one election. Callers must make sure it is closed first, or use live().
     *
     * Each position gets 'abstained', 'top' (the highest vote count) and 'tie',
     * with its candidates ordered from most to fewest votes.
     */
    public static function tally(PDO $pdo, int $electionId): array
    {
        $stmt = $pdo->prepare(
            'SELECT (SELECT COUNT(*) FROM ballots WHERE election_id = ?) AS ballots,
                    COUNT(*) AS voters,
                    COALESCE(SUM(has_voted), 0) AS voted
             FROM voters WHERE election_id = ?'
        );
        $stmt->execute([$electionId, $electionId]);
        $totals = array_map('intval', $stmt->fetch());

        $stmt = $pdo->prepare(
            'SELECT candidate_id, COUNT(*) FROM ballot_choices WHERE election_id = ? GROUP BY candidate_id'
        );
        $stmt->execute([$electionId]);
        $votes = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

        $positions = Election::ballot($pdo, $electionId);
        foreach ($positions as &$position) {
            foreach ($position['candidates'] as $id => &$candidate) {
                $candidate['votes'] = (int) ($votes[$id] ?? 0);
            }
            unset($candidate);

            usort($position['candidates'], fn (array $a, array $b): int => $b['votes'] <=> $a['votes']);
            $counts = array_column($position['candidates'], 'votes');
            $position['top'] = $counts === [] ? 0 : $counts[0];
            $position['tie'] = $position['top'] > 0 && count(array_keys($counts, $position['top'], true)) > 1;
            $position['abstained'] = $totals['ballots'] - array_sum($counts);
        }
        unset($position);

        return $totals + ['positions' => $positions];
    }
}
