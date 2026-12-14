<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class Election
{
    /** The organisation's time zone (from a row with a 'timezone' column), or the app's default. */
    public static function timezone(array $row): DateTimeZone
    {
        return new DateTimeZone(($row['timezone'] ?? null) ?: date_default_timezone_get());
    }

    /** The current local time there, in the format election times are stored in. */
    public static function now(array $row): string
    {
        return (new DateTimeImmutable('now', self::timezone($row)))->format('Y-m-d H:i:s');
    }

    /**
     * Whether votes are accepted right now. The organizer opens and closes an election;
     * the optional start and end times narrow that window further.
     *
     * @return 'draft'|'scheduled'|'running'|'ended'|'paused'|'closed'
     */
    public static function votingState(array $election): string
    {
        if ($election['status'] !== 'open') {
            return $election['status'];
        }

        $now = self::now($election);
        if ($election['starts_at'] !== null && $now < $election['starts_at']) {
            return 'scheduled';
        }

        return $election['ends_at'] !== null && $now >= $election['ends_at'] ? 'ended' : 'running';
    }

    /** Positions in ballot order, each with its 'candidates'. */
    public static function ballot(PDO $pdo, int $electionId): array
    {
        $stmt = $pdo->prepare('SELECT id, title FROM positions WHERE election_id = ? ORDER BY sort_order, id');
        $stmt->execute([$electionId]);
        $positions = [];
        foreach ($stmt->fetchAll() as $position) {
            $positions[$position['id']] = $position + ['candidates' => []];
        }

        $stmt = $pdo->prepare(
            'SELECT c.id, c.position_id, c.name, c.description, c.manifesto, c.photo
             FROM candidates c JOIN positions p ON p.id = c.position_id
             WHERE p.election_id = ? ORDER BY c.sort_order, c.id'
        );
        $stmt->execute([$electionId]);
        foreach ($stmt->fetchAll() as $candidate) {
            $positions[$candidate['position_id']]['candidates'][$candidate['id']] = $candidate;
        }

        return $positions;
    }

    /** Stored names of all candidate photos in an election, for removing the files with it. */
    public static function photos(PDO $pdo, int $electionId, ?int $positionId = null): array
    {
        $stmt = $pdo->prepare(
            'SELECT c.photo FROM candidates c JOIN positions p ON p.id = c.position_id
             WHERE p.election_id = ? AND c.photo IS NOT NULL' . ($positionId !== null ? ' AND p.id = ?' : '')
        );
        $stmt->execute($positionId !== null ? [$electionId, $positionId] : [$electionId]);

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Reasons a draft cannot be opened yet; empty when it is ready. */
    public static function blockers(PDO $pdo, array $election): array
    {
        $blockers = [];
        $positions = self::ballot($pdo, (int) $election['id']);

        if ($positions === []) {
            $blockers[] = 'Add at least one position.';
        }
        foreach ($positions as $position) {
            if ($position['candidates'] === []) {
                $blockers[] = "Add a candidate for \"{$position['title']}\".";
            }
        }

        $stmt = $pdo->prepare('SELECT COUNT(code_hash) FROM voters WHERE election_id = ?');
        $stmt->execute([$election['id']]);
        if ((int) $stmt->fetchColumn() === 0) {
            $blockers[] = 'Add voters and generate their codes.';
        }

        if ($election['ends_at'] !== null && $election['ends_at'] <= self::now($election)) {
            $blockers[] = 'The end time has already passed. Change it first.';
        }

        return $blockers;
    }
}
