<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\CodeThrottle;
use App\Core\Election;
use App\Core\View;
use App\Core\VotingCode;
use Throwable;

/**
 * The voter's side: enter a code, fill in the ballot, review, cast.
 *
 * SECRET BALLOT: choices travel only in the form. Never put them in the session,
 * a log or the audit log, where they could be tied back to the voter.
 */
final class VoteController extends Controller
{
    /** Limits how long a ballot left open on a shared computer stays usable. */
    private const SESSION_SECONDS = 900;

    private const UNAVAILABLE = 'This election is not available at the moment.';

    private const STATE_MESSAGES = [
        'draft'     => 'This election is not open yet.',
        'scheduled' => 'Voting has not started yet.',
        'ended'     => 'Voting has ended.',
        'paused'    => 'Voting is paused for the moment. Try again later.',
        'closed'    => 'This election is closed.',
    ];

    public function showCodeForm(): void
    {
        $this->codeForm();
    }

    public function enter(): void
    {
        unset($_SESSION['voter']);
        $throttle = new CodeThrottle(
            $this->pdo(),
            $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            (int) $this->config['code_failures_per_15_minutes']
        );
        if ($throttle->isBlocked()) {
            $this->codeForm('Too many wrong codes from your network. Wait 15 minutes and try again.', 429);

            return;
        }
        // Both must match the same row of the voter register, so a leaked code alone is not enough.
        $identifier = trim($this->input('identifier'));
        $code = trim($this->input('code'));
        if ($identifier === '' || $code === '') {
            $this->codeForm('Enter your voter ID and your voting code.', 422, $identifier);

            return;
        }
        $hash = VotingCode::hash($code);

        $stmt = $this->pdo()->prepare(
            'SELECT v.id, v.has_voted, e.status, e.starts_at, e.ends_at, o.timezone, o.status AS organization_status
             FROM voters v
             JOIN elections e ON e.id = v.election_id
             JOIN organizations o ON o.id = e.organization_id
             WHERE v.code_hash = ? AND v.identifier = ?'
        );
        $stmt->execute([$hash, $identifier]);
        $voter = $stmt->fetch();
        if (!$voter) {
            $throttle->recordFailure();
        }

        $error = match (true) {
            !$voter                                    => 'That voter ID and code are not on the voter register together. Check both and try again.',
            (bool) $voter['has_voted']                 => 'You have already voted in this election. Each voter can vote only once.',
            $voter['organization_status'] !== 'approved' => self::UNAVAILABLE,
            Election::votingState($voter) !== 'running' => self::STATE_MESSAGES[Election::votingState($voter)],
            default                                    => null,
        };
        if ($error !== null) {
            $this->codeForm($error, 422, $identifier);

            return;
        }

        session_regenerate_id(true);
        $_SESSION['voter'] = ['id' => $voter['id'], 'code_hash' => $hash, 'expires' => time() + self::SESSION_SECONDS];
        View::redirect('vote/ballot');
    }

    /** Shown after entering a code, and again when going back from the review page. */
    public function ballot(): void
    {
        $voter = $this->voter();
        $positions = Election::ballot($this->pdo(), (int) $voter['election_id']);

        $this->ballotForm($voter, $positions, $this->choices($positions));
    }

    public function review(): void
    {
        $voter = $this->voter();
        $positions = Election::ballot($this->pdo(), (int) $voter['election_id']);
        $choices = $this->choices($positions);

        if (count($choices) !== count($positions)) {
            $this->ballotForm($voter, $positions, $choices, 'Make a choice for every position, or choose to abstain.', 422);

            return;
        }

        View::render('vote/review', [
            'title'     => 'Review your vote',
            'voter'     => $voter,
            'positions' => $positions,
            'choices'   => $choices,
        ]);
    }

    public function cast(): void
    {
        $voter = $this->voter();
        $pdo = $this->pdo();
        $positions = Election::ballot($pdo, (int) $voter['election_id']);
        $choices = $this->choices($positions);

        if (count($choices) !== count($positions)) {
            $this->ballotForm($voter, $positions, $choices, 'Make a choice for every position, or choose to abstain.', 422);

            return;
        }

        $pdo->beginTransaction();
        try {
            // The shared lock makes a close wait for this ballot, and lets other voters carry on.
            $stmt = $pdo->prepare('SELECT e.status, e.starts_at, e.ends_at, o.timezone
                 FROM elections e JOIN organizations o ON o.id = e.organization_id
                 WHERE e.id = ? LOCK IN SHARE MODE');
            $stmt->execute([$voter['election_id']]);
            $state = Election::votingState($stmt->fetch());
            if ($state !== 'running') {
                $pdo->rollBack();
                $this->turnAway(self::STATE_MESSAGES[$state]);
            }

            // Only one request can flip this from 0 to 1, so a code cannot vote twice.
            $stmt = $pdo->prepare('UPDATE voters SET has_voted = 1 WHERE id = ? AND code_hash = ? AND has_voted = 0');
            $stmt->execute([$voter['id'], $_SESSION['voter']['code_hash']]);
            if ($stmt->rowCount() !== 1) {
                $pdo->rollBack();
                $this->turnAway('This code has already been used or replaced.');
            }

            $ballotId = random_bytes(16);
            $pdo->prepare('INSERT INTO ballots (id, election_id) VALUES (?, ?)')
                ->execute([$ballotId, $voter['election_id']]);
            $insert = $pdo->prepare(
                'INSERT INTO ballot_choices (ballot_id, election_id, position_id, candidate_id) VALUES (?, ?, ?, ?)'
            );
            foreach ($choices as $positionId => $candidateId) {
                if ($candidateId !== 0) { // 0 is an abstention: nothing is stored for that position
                    $insert->execute([$ballotId, $voter['election_id'], $positionId, $candidateId]);
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        unset($_SESSION['voter']);
        $_SESSION['vote_cast'] = true;
        View::redirect('vote/done');
    }

    public function done(): void
    {
        if (empty($_SESSION['vote_cast'])) {
            View::redirect('vote');
        }
        unset($_SESSION['vote_cast']);

        View::render('vote/done', ['title' => 'Vote recorded']);
    }

    public function leave(): void
    {
        unset($_SESSION['voter']);
        View::redirect('vote');
    }

    /** The voter holding this session, provided they may still vote. */
    private function voter(): array
    {
        $session = $_SESSION['voter'] ?? null;
        if ($session === null || $session['expires'] < time()) {
            $this->turnAway('Enter your voting code to continue.');
        }

        $stmt = $this->pdo()->prepare(
            'SELECT v.id, v.name, v.has_voted, v.election_id, e.title, e.status, e.starts_at, e.ends_at,
                    o.name AS organization_name, o.timezone, o.status AS organization_status
             FROM voters v
             JOIN elections e ON e.id = v.election_id
             JOIN organizations o ON o.id = e.organization_id
             WHERE v.id = ? AND v.code_hash = ?'
        );
        $stmt->execute([$session['id'], $session['code_hash']]);
        $voter = $stmt->fetch();

        if (!$voter || $voter['has_voted']) {
            $this->turnAway('This code has already been used or replaced.');
        }
        if ($voter['organization_status'] !== 'approved') {
            $this->turnAway(self::UNAVAILABLE);
        }
        if (Election::votingState($voter) !== 'running') {
            $this->turnAway(self::STATE_MESSAGES[Election::votingState($voter)]);
        }

        return $voter;
    }

    /**
     * The submitted choices that are valid for this ballot, as position id => candidate id (0 = abstain).
     *
     * @return array<int, int>
     */
    private function choices(array $positions): array
    {
        $submitted = is_array($_POST['choice'] ?? null) ? $_POST['choice'] : [];
        $choices = [];

        foreach ($positions as $positionId => $position) {
            $value = $submitted[$positionId] ?? null;
            if (is_string($value) && ctype_digit($value) && ($value === '0' || isset($position['candidates'][(int) $value]))) {
                $choices[$positionId] = (int) $value;
            }
        }

        return $choices;
    }

    private function turnAway(string $message): never
    {
        unset($_SESSION['voter']);
        View::flash($message, true);
        View::redirect('vote');
    }

    private function codeForm(?string $error = null, int $status = 200, string $identifier = ''): void
    {
        View::render('vote/code', ['title' => 'Vote', 'error' => $error, 'identifier' => $identifier], $status);
    }

    private function ballotForm(array $voter, array $positions, array $choices, ?string $error = null, int $status = 200): void
    {
        View::render('vote/ballot', [
            'title'     => $voter['title'],
            'voter'     => $voter,
            'positions' => $positions,
            'choices'   => $choices,
            'error'     => $error,
        ], $status);
    }
}
