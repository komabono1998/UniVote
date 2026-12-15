<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/** Reading a submitted ballot and storing it, the same way for registered and public voting. */
final class BallotBox
{
    /**
     * The submitted choices that are valid for this ballot, as position id => the chosen candidate ids.
     * An empty list is an abstention. A position with several seats takes from 1 up to that many candidates;
     * "0" means abstain and cannot be combined with a candidate.
     *
     * @return array<int, list<int>>
     */
    public static function choices(array $positions, mixed $submitted): array
    {
        $submitted = is_array($submitted) ? $submitted : [];
        $choices = [];

        foreach ($positions as $positionId => $position) {
            $value = $submitted[$positionId] ?? null;
            $values = is_string($value) ? [$value] : (is_array($value) ? array_filter($value, 'is_string') : []);
            $values = array_values(array_unique($values));
            if ($values === ['0']) {
                $choices[$positionId] = [];
                continue;
            }
            $valid = $values !== [] && count($values) <= $position['seats'];
            foreach ($values as $candidate) {
                $valid = $valid && ctype_digit($candidate) && isset($position['candidates'][(int) $candidate]);
            }
            if ($valid) {
                $choices[$positionId] = array_map('intval', $values);
            }
        }

        return $choices;
    }

    /** Says which positions still need an answer. */
    public static function missing(array $positions, array $choices): string
    {
        $titles = [];
        foreach (array_diff_key($positions, $choices) as $position) {
            $titles[] = $position['seats'] > 1 ? "{$position['title']} (choose 1 to {$position['seats']}, or abstain)" : $position['title'];
        }

        return 'Make a choice for every position, or choose to abstain. Still to answer: ' . implode('; ', $titles) . '.';
    }

    /**
     * Stores one ballot with its choices and abstentions. Run inside the caller's transaction, after it has
     * checked that this voter or device may vote. The ballot carries its weight but nothing about who cast it.
     *
     * @param array<int, list<int>> $choices
     */
    public static function store(PDO $pdo, int $electionId, array $choices, int $weight = 1): void
    {
        $ballotId = random_bytes(16);
        $pdo->prepare('INSERT INTO ballots (id, election_id, weight) VALUES (?, ?, ?)')->execute([$ballotId, $electionId, max(1, $weight)]);
        $insert = $pdo->prepare('INSERT INTO ballot_choices (ballot_id, election_id, position_id, candidate_id) VALUES (?, ?, ?, ?)');
        $abstain = $pdo->prepare('INSERT INTO ballot_abstentions (ballot_id, election_id, position_id) VALUES (?, ?, ?)');
        foreach ($choices as $positionId => $candidateIds) {
            if ($candidateIds === []) {
                $abstain->execute([$ballotId, $electionId, $positionId]);
            }
            foreach ($candidateIds as $candidateId) {
                $insert->execute([$ballotId, $electionId, $positionId, $candidateId]);
            }
        }
    }
}
