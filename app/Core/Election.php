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
        $stmt = $pdo->prepare(
            'SELECT id, title, kind, description, seats, group_id, pass_rule FROM positions WHERE election_id = ? ORDER BY sort_order, id'
        );
        $stmt->execute([$electionId]);
        $positions = [];
        foreach ($stmt->fetchAll() as $position) {
            $position['seats'] = (int) $position['seats'];
            $position['group_id'] = $position['group_id'] === null ? null : (int) $position['group_id'];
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

    /**
     * Numbers the setup steps and the dashboard need, for one election.
     *
     * @return array{positions: int, empty_positions: int, voters: int, voted: int, without_code: int, ballots: int}
     */
    public static function counts(PDO $pdo, int $electionId): array
    {
        $stmt = $pdo->prepare(self::COUNTS_SQL . ' WHERE e.id = ?');
        $stmt->execute([$electionId]);

        return array_map('intval', array_intersect_key($stmt->fetch(), array_flip(self::COUNT_KEYS)));
    }

    /** Columns for each election, followed by the counts of counts(). Add a WHERE on e. */
    public const COUNTS_SQL = 'SELECT e.id, e.title, e.status, e.starts_at, e.ends_at, e.live_results, e.access, e.public_slug, o.timezone,
            (SELECT COUNT(*) FROM ballots b WHERE b.election_id = e.id) AS ballots,
            (SELECT COUNT(*) FROM positions p WHERE p.election_id = e.id) AS positions,
            (SELECT COUNT(*) FROM positions p WHERE p.election_id = e.id
                AND NOT EXISTS (SELECT 1 FROM candidates c WHERE c.position_id = p.id)) AS empty_positions,
            (SELECT COUNT(*) FROM voters v WHERE v.election_id = e.id) AS voters,
            (SELECT COUNT(*) FROM voters v WHERE v.election_id = e.id AND v.has_voted = 1) AS voted,
            (SELECT COUNT(*) FROM voters v WHERE v.election_id = e.id AND v.has_voted = 0 AND v.code_hash IS NULL) AS without_code
        FROM elections e JOIN organizations o ON o.id = e.organization_id';

    public const COUNT_KEYS = ['positions', 'empty_positions', 'voters', 'voted', 'without_code', 'ballots'];

    /**
     * The path from a new election to its results, in order. 'path' is relative to the election page.
     *
     * @return list<array{key: string, label: string, hint: string, done: bool, path: string}>
     */
    public static function steps(array $election, array $counts): array
    {
        $draft = $election['status'] === 'draft';
        $ballotDone = $counts['positions'] > 0 && $counts['empty_positions'] === 0;
        $codesDone = $counts['voters'] > 0 && $counts['without_code'] === 0;
        $plural = fn (int $n, string $word): string => $n . ' ' . $word . ($n === 1 ? '' : 's');

        $steps = [
            ['key' => 'details', 'label' => 'Details', 'done' => true, 'path' => $draft ? '/edit' : '',
             'hint' => $election['ends_at'] !== null ? 'Title and voting times set' : 'Title set; times optional'],
            ['key' => 'ballot', 'label' => 'Positions & candidates', 'done' => $ballotDone, 'path' => '#ballot',
             'hint' => $counts['positions'] === 0 ? 'Add the positions people vote for'
                 : ($counts['empty_positions'] > 0 ? $plural($counts['empty_positions'], 'position') . ' without candidates'
                     : $plural($counts['positions'], 'position') . ' ready')],
            ['key' => 'voters', 'label' => 'Voter register', 'done' => $counts['voters'] > 0, 'path' => '/voters#add-voters',
             'hint' => $counts['voters'] === 0 ? 'Import who may vote' : $plural($counts['voters'], 'voter') . ' registered'],
            ['key' => 'codes', 'label' => 'Voting codes', 'done' => $codesDone, 'path' => '/voters#codes',
             'hint' => $counts['voters'] === 0 ? 'After the register' : ($codesDone ? 'Every voter has a code' : $plural($counts['without_code'], 'voter') . ' still need a code')],
            ['key' => 'open', 'label' => 'Open voting', 'done' => !$draft, 'path' => '#voting',
             'hint' => $draft ? 'Starts accepting votes' : ($election['status'] === 'closed' ? 'Voting ran' : 'Voting is ' . $election['status'])],
            ['key' => 'results', 'label' => 'Close & results', 'done' => $election['status'] === 'closed', 'path' => $election['status'] === 'closed' ? '/results' : '#voting',
             'hint' => $election['status'] === 'closed' ? 'Results published to staff' : 'Close to count the votes'],
        ];

        // Public voting has no register and no codes: anyone with the link votes.
        if (($election['access'] ?? 'register') !== 'register') {
            $steps = array_values(array_filter($steps, fn (array $step): bool => !in_array($step['key'], ['voters', 'codes'], true)));
        }

        return $steps;
    }

    /** The first step that is not done, or null when the election is finished. */
    public static function nextStep(array $steps): ?array
    {
        foreach ($steps as $step) {
            if (!$step['done']) {
                return $step;
            }
        }

        return null;
    }

    /** "3 days left", "starts in 2 hours" and the like, or null when there is nothing to say. */
    public static function timing(array $election): ?string
    {
        $state = self::votingState($election);
        $now = new DateTimeImmutable('now', self::timezone($election));
        $until = function (string $time) use ($now, $election): string {
            $seconds = (new DateTimeImmutable($time, self::timezone($election)))->getTimestamp() - $now->getTimestamp();
            $say = fn (int $n, string $unit): string => "{$n} {$unit}" . ($n === 1 ? '' : 's');
            // Two units, so 47 hours reads "1 day, 23 hours" rather than "1 day".
            if ($seconds >= 86400) {
                $hours = intdiv($seconds % 86400, 3600);

                return $say(intdiv($seconds, 86400), 'day') . ($hours > 0 ? ', ' . $say($hours, 'hour') : '');
            }
            if ($seconds >= 3600) {
                $minutes = intdiv($seconds % 3600, 60);

                return $say(intdiv($seconds, 3600), 'hour') . ($minutes > 0 ? ', ' . $say($minutes, 'minute') : '');
            }
            if ($seconds >= 60) {
                return $say(intdiv($seconds, 60), 'minute');
            }

            return 'less than a minute';
        };

        return match (true) {
            $state === 'scheduled'                              => 'Starts in ' . $until($election['starts_at']),
            $state === 'running' && $election['ends_at'] !== null => $until($election['ends_at']) . ' left',
            $state === 'running'                                => 'Open until you close it',
            $state === 'ended'                                  => 'End time passed; close it to see results',
            default                                             => null,
        };
    }

    /** The positions on one voter's ballot: those for everyone, and those for the voter's group or a group above it. */
    public static function ballotFor(PDO $pdo, int $electionId, ?int $groupId): array
    {
        $groups = VoterGroups::all($pdo, $electionId);

        return array_filter(
            self::ballot($pdo, $electionId),
            fn (array $position): bool => VoterGroups::covers($groups, $position['group_id'], $groupId)
        );
    }

    /** Gives a new motion its two answers. Abstaining is always possible as well. */
    public static function addMotionChoices(PDO $pdo, int $positionId): void
    {
        $pdo->prepare("INSERT INTO candidates (position_id, name, sort_order) VALUES (?, 'Yes', 1), (?, 'No', 2)")
            ->execute([$positionId, $positionId]);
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
        if (($election['access'] ?? 'register') === 'register' && (int) $stmt->fetchColumn() === 0) {
            $blockers[] = 'Add voters and generate their codes.';
        }

        if ($election['ends_at'] !== null && $election['ends_at'] <= self::now($election)) {
            $blockers[] = 'The end time has already passed. Change it first.';
        }

        return $blockers;
    }
}
