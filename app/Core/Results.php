<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

final class Results
{
    /**
     * Counts for one election. Callers must make sure it is closed first.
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
