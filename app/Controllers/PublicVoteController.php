<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\BallotBox;
use App\Core\CodeMail;
use App\Core\Election;
use App\Core\Mailer;
use App\Core\MailException;
use App\Core\View;
use App\Core\VotingCode;
use Throwable;

/**
 * Public voting, without a voter register, at /v/{slug}:
 * - public_device: anyone with the link votes straight away; each device (a random token in a cookie)
 *   votes once, and an optional limit caps votes per network address per day;
 * - public_email: voters confirm an email address and receive a one-time code, then vote through the
 *   normal code page, so each address votes once.
 * As with registered voting, a ballot stores nothing about who or which device cast it.
 */
final class PublicVoteController extends Controller
{
    private const COOKIE = 'uv_device';
    private const EMAILS_PER_HOUR = 10;

    private const STATE_MESSAGES = [
        'draft'     => 'Voting has not opened yet. Come back when it opens.',
        'scheduled' => 'Voting has not started yet.',
        'ended'     => 'Voting has ended.',
        'paused'    => 'Voting is paused for the moment. Try again later.',
        'closed'    => 'Voting has closed. Thank you for your interest.',
    ];

    public function show(string $slug): void
    {
        $election = $this->publicElection($slug);
        $state = $this->state($election);
        if ($state !== 'running') {
            $this->page($election, self::STATE_MESSAGES[$state]);

            return;
        }

        if ($election['access'] === 'public_email') {
            View::render('vote/public_email', ['title' => $election['title'], 'election' => $election, 'error' => null, 'email' => ''], 200);

            return;
        }

        $this->deviceToken(); // set before voting, so the cast can check it
        if ($this->deviceHasVoted($election)) {
            $this->page($election, 'You have already voted from this device. Thank you!');

            return;
        }
        $this->ballot($election, []);
    }

    public function ballotAgain(string $slug): void
    {
        $election = $this->runningDeviceElection($slug);
        $this->ballot($election, BallotBox::choices($this->positions($election), $_POST['choice'] ?? null));
    }

    public function review(string $slug): void
    {
        $election = $this->runningDeviceElection($slug);
        $positions = $this->positions($election);
        $choices = BallotBox::choices($positions, $_POST['choice'] ?? null);
        if (count($choices) !== count($positions)) {
            $this->ballot($election, $choices, BallotBox::missing($positions, $choices), 422);

            return;
        }

        View::render('vote/review', [
            'title'     => 'Review your vote',
            'voter'     => $this->asVoter($election),
            'positions' => $positions,
            'choices'   => $choices,
            'base'      => "v/{$election['public_slug']}",
        ]);
    }

    public function cast(string $slug): void
    {
        $election = $this->runningDeviceElection($slug);
        $positions = $this->positions($election);
        $choices = BallotBox::choices($positions, $_POST['choice'] ?? null);
        if (count($choices) !== count($positions)) {
            $this->ballot($election, $choices, BallotBox::missing($positions, $choices), 422);

            return;
        }

        $token = $_COOKIE[self::COOKIE] ?? '';
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            $this->page($election, 'Your browser did not keep the cookie this voting page needs. Allow cookies for this site and try again.', 422);

            return;
        }

        $pdo = $this->pdo();
        $pdo->beginTransaction();
        try {
            // As for registered voting: a close waits for this ballot, other voters carry on.
            $stmt = $pdo->prepare('SELECT e.status, e.starts_at, e.ends_at, o.timezone FROM elections e
                JOIN organizations o ON o.id = e.organization_id WHERE e.id = ? LOCK IN SHARE MODE');
            $stmt->execute([$election['id']]);
            $state = Election::votingState($stmt->fetch());
            if ($state !== 'running') {
                $pdo->rollBack();
                $this->page($election, self::STATE_MESSAGES[$state]);

                return;
            }

            if ($election['public_ip_limit'] !== null && $this->attempts($election, 'vote', 24) >= (int) $election['public_ip_limit']) {
                $pdo->rollBack();
                $this->page($election, 'The limit of votes from your network for today has been reached.', 429);

                return;
            }

            // The primary key lets each device vote once, even with two requests at the same moment.
            $stmt = $pdo->prepare('INSERT IGNORE INTO public_devices (election_id, token_hash) VALUES (?, ?)');
            $stmt->execute([$election['id'], $this->deviceHash($election, $token)]);
            if ($stmt->rowCount() !== 1) {
                $pdo->rollBack();
                $this->page($election, 'You have already voted from this device. Thank you!');

                return;
            }

            BallotBox::store($pdo, (int) $election['id'], $choices);
            $pdo->prepare("INSERT INTO public_attempts (election_id, ip, kind) VALUES (?, ?, 'vote')")
                ->execute([$election['id'], $_SERVER['REMOTE_ADDR'] ?? '']);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $this->page($election, null, 200, true);
    }

    /** public_email: sends a one-time code to the address, adding it to the voters of the election. */
    public function email(string $slug): void
    {
        $election = $this->publicElection($slug);
        if ($election['access'] !== 'public_email') {
            View::abort(404, 'Not found', 'That page does not exist.');
        }
        $state = $this->state($election);
        if ($state !== 'running') {
            $this->page($election, self::STATE_MESSAGES[$state]);

            return;
        }

        $email = strtolower(trim($this->input('email')));
        $form = fn (string $error, int $status = 422) => View::render('vote/public_email',
            ['title' => $election['title'], 'election' => $election, 'error' => $error, 'email' => $email], $status);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $form('Enter a valid email address.');

            return;
        }
        if ($this->attempts($election, 'email', 1) >= self::EMAILS_PER_HOUR) {
            $form('Too many codes have been requested from your network. Try again in an hour.', 429);

            return;
        }
        if (!Mailer::isConfigured($this->config['mail'])) {
            $form('Email is not available at the moment, so codes cannot be sent.', 503);

            return;
        }

        $pdo = $this->pdo();
        $pdo->prepare("INSERT INTO public_attempts (election_id, ip, kind) VALUES (?, ?, 'email')")
            ->execute([$election['id'], $_SERVER['REMOTE_ADDR'] ?? '']);
        $stmt = $pdo->prepare('SELECT id, has_voted, name FROM voters WHERE election_id = ? AND identifier = ?');
        $stmt->execute([$election['id'], $email]);
        $voter = $stmt->fetch();
        if ($voter && $voter['has_voted']) {
            $form('This email address has already been used to vote. Each address can vote once.', 409);

            return;
        }

        // The email goes first, so a failed send never leaves a code nobody received.
        $code = VotingCode::generate();
        try {
            $mailer = new Mailer($this->config['mail']);
            $mailer->connect();
            $mailer->send($email, CodeMail::subject($election),
                CodeMail::body($election, ['name' => null, 'identifier' => $email], $election['organization_name'], $this->config['app_url'], $code));
            $mailer->close();
        } catch (MailException $e) {
            error_log('Public code email failed: ' . $e->getMessage());
            $form('The email could not be sent. Check the address and try again.', 502);

            return;
        }

        // The address becomes a voter of this election; asking again replaces the code, unless it has voted.
        $pdo->prepare(
            'INSERT INTO voters (election_id, identifier, email, code_hash, code_emailed) VALUES (?, ?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE code_hash = IF(has_voted = 0, VALUES(code_hash), code_hash), code_emailed = 1'
        )->execute([$election['id'], $email, $email, VotingCode::hash($code)]);

        View::flash("We emailed a voting code to {$email}. Enter it below with your email address as the voter ID.");
        View::redirect('vote?identifier=' . rawurlencode($email));
    }

    private function publicElection(string $slug): array
    {
        $stmt = $this->pdo()->prepare(
            "SELECT e.*, o.timezone, o.name AS organization_name, o.status AS organization_status
             FROM elections e JOIN organizations o ON o.id = e.organization_id
             WHERE e.public_slug = ? AND e.access <> 'register'"
        );
        $stmt->execute([preg_match('/^[a-f0-9]{16}$/', $slug) ? $slug : '']);
        $election = $stmt->fetch();
        if (!$election || $election['organization_status'] !== 'approved') {
            View::abort(404, 'Not found', 'There is no public vote at this address.');
        }

        return $election;
    }

    /** An open public_device election, or a page saying why not. */
    private function runningDeviceElection(string $slug): array
    {
        $election = $this->publicElection($slug);
        if ($election['access'] !== 'public_device') {
            View::abort(404, 'Not found', 'That page does not exist.');
        }
        $state = $this->state($election);
        if ($state !== 'running') {
            $this->page($election, self::STATE_MESSAGES[$state]);
            exit;
        }

        return $election;
    }

    private function state(array $election): string
    {
        return $election['status'] === 'draft' ? 'draft' : Election::votingState($election);
    }

    /** Public voters belong to no group, so they see the positions for everyone. */
    private function positions(array $election): array
    {
        return Election::ballotFor($this->pdo(), (int) $election['id'], null);
    }

    private function ballot(array $election, array $choices, ?string $error = null, int $status = 200): void
    {
        View::render('vote/ballot', [
            'title'     => $election['title'],
            'voter'     => $this->asVoter($election),
            'positions' => $this->positions($election),
            'choices'   => $choices,
            'error'     => $error,
            'base'      => "v/{$election['public_slug']}",
        ], $status);
    }

    /** What the ballot pages show about the voter, here only the election. */
    private function asVoter(array $election): array
    {
        return ['name' => null, 'title' => $election['title'], 'organization_name' => $election['organization_name'],
            'voter_instructions' => $election['voter_instructions']];
    }

    private function page(array $election, ?string $message, int $status = 200, bool $voted = false): void
    {
        View::render('vote/public_message', ['title' => $election['title'], 'election' => $election, 'message' => $message, 'voted' => $voted], $status);
    }

    /** The device's random token, set in a cookie that lasts a year. */
    private function deviceToken(): string
    {
        $token = $_COOKIE[self::COOKIE] ?? '';
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            $token = bin2hex(random_bytes(32));
            setcookie(self::COOKIE, $token, [
                'expires'  => time() + 365 * 86400,
                'path'     => parse_url($this->config['app_url'], PHP_URL_PATH) ?: '/',
                'secure'   => str_starts_with($this->config['app_url'], 'https://'),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            $_COOKIE[self::COOKIE] = $token;
        }

        return $token;
    }

    /** Per election, so the same device cannot be followed from one election to another. */
    private function deviceHash(array $election, string $token): string
    {
        return hash('sha256', "{$election['id']}:{$token}");
    }

    private function deviceHasVoted(array $election): bool
    {
        $stmt = $this->pdo()->prepare('SELECT 1 FROM public_devices WHERE election_id = ? AND token_hash = ?');
        $stmt->execute([$election['id'], $this->deviceHash($election, $this->deviceToken())]);

        return (bool) $stmt->fetchColumn();
    }

    /** Public votes or code emails from this network address for this election in the last $hours. */
    private function attempts(array $election, string $kind, int $hours): int
    {
        $stmt = $this->pdo()->prepare(
            'SELECT COUNT(*) FROM public_attempts WHERE election_id = ? AND ip = ? AND kind = ? AND attempted_at > NOW() - INTERVAL ? HOUR'
        );
        $stmt->execute([$election['id'], $_SERVER['REMOTE_ADDR'] ?? '', $kind, $hours]);

        return (int) $stmt->fetchColumn();
    }
}
