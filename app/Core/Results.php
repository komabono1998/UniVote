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

        // Turnout, the quorum and turnout per group are already public to staff, so they are always current.
        $stmt = $pdo->prepare(
            'SELECT e.weighted, e.quorum_percent, e.group_labels, e.type,
                    COALESCE(SUM(v.weight), 0) AS voter_weight, COALESCE(SUM(IF(v.has_voted = 1, v.weight, 0)), 0) AS voted_weight
             FROM elections e LEFT JOIN voters v ON v.election_id = e.id WHERE e.id = ? GROUP BY e.id'
        );
        $stmt->execute([$electionId]);
        $election = $stmt->fetch();
        [$part, $whole] = $election['weighted'] ? [(int) $election['voted_weight'], (int) $election['voter_weight']] : [$voted, $voters];
        $groups = VoterGroups::all($pdo, $electionId);

        return ['results' => $results, 'counted' => $counted, 'ballots' => $ballots, 'next' => $counted + $every,
            'voters' => $voters, 'voted' => $voted,
            'quorum' => $election['quorum_percent'] === null ? null : [
                'needed'  => (int) $election['quorum_percent'],
                'reached' => $whole > 0 && $part * 100 >= (int) $election['quorum_percent'] * $whole,
                'percent' => $whole === 0 ? 0.0 : round($part * 100 / $whole, 1),
            ],
            'groups'  => $groups,
            'labels'  => VoterGroups::labels($election),
            'turnout' => VoterGroups::turnout($pdo, $electionId, $groups)];
    }

    /**
     * Counts for one election. Callers must make sure it is closed first, or use live().
     *
     * Every count is weighted: in a weighted election a ballot counts for its voter's shares or units,
     * otherwise for 1. Per position, percentages are of the ballots that had that position on them,
     * since positions for one group only appear on that group's ballots.
     */
    public static function tally(PDO $pdo, int $electionId): array
    {
        $stmt = $pdo->prepare('SELECT * FROM elections WHERE id = ?');
        $stmt->execute([$electionId]);
        $election = $stmt->fetch();

        $stmt = $pdo->prepare(
            'SELECT (SELECT COUNT(*) FROM ballots WHERE election_id = ?) AS ballots,
                    (SELECT COALESCE(SUM(weight), 0) FROM ballots WHERE election_id = ?) AS ballot_weight,
                    COUNT(*) AS voters, COALESCE(SUM(has_voted), 0) AS voted,
                    COALESCE(SUM(weight), 0) AS voter_weight, COALESCE(SUM(IF(has_voted = 1, weight, 0)), 0) AS voted_weight
             FROM voters WHERE election_id = ?'
        );
        $stmt->execute([$electionId, $electionId, $electionId]);
        $totals = array_map('intval', $stmt->fetch());

        // Each of these queries takes the election id twice and returns id => weighted total.
        $sum = function (string $sql) use ($pdo, $electionId): array {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$electionId, $electionId]);

            return array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
        };
        $votes = $sum('SELECT c.candidate_id, SUM(b.weight) FROM ballot_choices c JOIN ballots b ON b.id = c.ballot_id
                       WHERE c.election_id = ? AND b.election_id = ? GROUP BY c.candidate_id');
        $abstained = $sum('SELECT a.position_id, SUM(b.weight) FROM ballot_abstentions a JOIN ballots b ON b.id = a.ballot_id
                           WHERE a.election_id = ? AND b.election_id = ? GROUP BY a.position_id');
        // Ballots that had each position: those with a choice for it or an abstention on it.
        $answered = $sum('SELECT position_id, SUM(weight) FROM (
                              SELECT DISTINCT c.ballot_id, c.position_id, b.weight FROM ballot_choices c JOIN ballots b ON b.id = c.ballot_id WHERE c.election_id = ?
                              UNION
                              SELECT a.ballot_id, a.position_id, b.weight FROM ballot_abstentions a JOIN ballots b ON b.id = a.ballot_id WHERE a.election_id = ?
                          ) answered GROUP BY position_id');

        $positions = Election::ballot($pdo, $electionId);
        foreach ($positions as $id => &$position) {
            foreach ($position['candidates'] as $candidateId => &$candidate) {
                $candidate['votes'] = $votes[$candidateId] ?? 0;
            }
            unset($candidate);
            $position['ballots'] = $answered[$id] ?? 0;
            $position['abstained'] = $abstained[$id] ?? 0;

            if ($position['kind'] === 'motion') {
                $position += self::motion($position);
            } else {
                $position = self::winners($position);
            }
        }
        unset($position);

        $groups = VoterGroups::all($pdo, $electionId);
        $weighted = (bool) $election['weighted'];
        $quorum = $election['quorum_percent'] === null ? null : (int) $election['quorum_percent'];
        [$part, $whole] = $weighted ? [$totals['voted_weight'], $totals['voter_weight']] : [$totals['voted'], $totals['voters']];

        return $totals + [
            'weighted'  => $weighted,
            'quorum'    => $quorum === null ? null : [
                'needed'  => $quorum,
                'reached' => $whole > 0 && $part * 100 >= $quorum * $whole,
                'percent' => $whole === 0 ? 0.0 : round($part * 100 / $whole, 1),
            ],
            'groups'    => $groups,
            'labels'    => VoterGroups::labels($election),
            'turnout'   => VoterGroups::turnout($pdo, $electionId, $groups),
            'positions' => $positions,
        ];
    }

    /**
     * Sorts the candidates and marks who won the position's seats. When candidates tie for the last
     * seat, they are marked as tied instead of elected, for the organisers to settle.
     */
    private static function winners(array $position): array
    {
        $candidates = array_values($position['candidates']);
        usort($candidates, fn (array $a, array $b): int => $b['votes'] <=> $a['votes']);
        $seats = $position['seats'];
        $cut = $candidates[$seats - 1]['votes'] ?? 0;          // votes of the last winning place
        $next = $candidates[$seats]['votes'] ?? -1;            // votes of the first place outside it
        $tiedAtCut = $cut > 0 && $cut === $next;

        foreach ($candidates as &$candidate) {
            $candidate['outcome'] = match (true) {
                $candidate['votes'] === 0                      => null,
                $tiedAtCut && $candidate['votes'] === $cut     => 'tied',
                $candidate['votes'] >= $cut && $cut > 0        => 'elected',
                default                                        => null,
            };
        }
        unset($candidate);

        $counts = array_column($candidates, 'votes');
        $position['candidates'] = $candidates;
        $position['top'] = $counts === [] ? 0 : $counts[0];
        $position['tie'] = $tiedAtCut;

        return $position;
    }

    /** Yes, No and whether the motion passed. Abstentions count for neither side. */
    private static function motion(array $position): array
    {
        $answer = [];
        foreach ($position['candidates'] as $candidate) {
            $answer[strtolower($candidate['name'])] = $candidate['votes'];
        }
        $yes = $answer['yes'] ?? 0;
        $no = $answer['no'] ?? 0;
        $passed = $position['pass_rule'] === 'two_thirds' ? $yes > 0 && $yes * 3 >= ($yes + $no) * 2 : $yes > $no;

        return [
            'yes'     => $yes,
            'no'      => $no,
            'outcome' => $yes + $no === 0 ? 'none' : ($passed ? 'passed' : 'rejected'),
            'top'     => max($yes, $no),
            'tie'     => false,
        ];
    }
}
