<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Election;
use App\Core\MailException;
use App\Core\Mailer;
use App\Core\View;
use App\Core\VoterList;
use App\Core\VotingCode;
use DateTimeImmutable;
use PDOException;

/**
 * Voter list of one election. The list can change only while the election is a draft;
 * codes can be issued until it closes, so a lost code can be replaced during voting.
 */
final class VoterController extends Controller
{
    private const PER_PAGE = 100;
    private const MAX_UPLOAD_BYTES = 1_000_000;
    private const EMAIL_BATCH = 50; // keeps each request well within the time limit

    public function index(string $id): void
    {
        [, $election] = $this->election($id, 'voters.view');
        $this->page($election);
    }

    public function import(string $id): void
    {
        [$user, $election] = $this->draftElection($id);
        $pasted = $this->input('list');
        $upload = $_FILES['file'] ?? null;

        if (is_array($upload) && ($upload['error'] ?? null) !== UPLOAD_ERR_NO_FILE) {
            if ($upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > self::MAX_UPLOAD_BYTES) {
                $this->page($election, ['The file could not be uploaded. The limit is 1 MB.'], $pasted, 422);

                return;
            }
            $text = (string) file_get_contents($upload['tmp_name']);
            if (str_contains($text, "\0")) {
                $this->page($election, ['That is not a text file. In Excel, save it as CSV first.'], $pasted, 422);

                return;
            }
        } else {
            $text = $pasted;
        }

        [$rows, $errors] = VoterList::parse($text);
        if ($errors !== []) {
            $this->page($election, $errors, $pasted, 422);

            return;
        }

        $pdo = $this->pdo();
        $insert = $pdo->prepare(
            'INSERT INTO voters (election_id, identifier, name, email) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE email = COALESCE(email, VALUES(email))'
        );
        $added = 0;
        $updated = 0;

        $pdo->beginTransaction();
        try {
            foreach ($rows as [$identifier, $name, $email]) {
                $insert->execute([$election['id'], $identifier, $name, $email]);
                // MariaDB reports 1 for a new row, 2 for a changed one and 0 for no change.
                $added += $insert->rowCount() === 1 ? 1 : 0;
                $updated += $insert->rowCount() === 2 ? 1 : 0;
            }
            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            throw $e;
        }

        $skipped = count($rows) - $added - $updated;
        $this->audit($user, 'voters.imported', "election {$election['id']}: {$added} added");
        View::flash("{$added} voter(s) added."
            . ($updated ? " {$updated} got an email address." : '')
            . ($skipped ? " {$skipped} already on the list." : ''));
        $this->back($election);
    }

    /** Issues codes and sends them as a CSV download. This is the only time they can be read. */
    public function codes(string $id): void
    {
        [$user, $election] = $this->openForCodes($id);
        $replace = $this->input('replace') === '1';
        $pdo = $this->pdo();

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'SELECT id, identifier, name FROM voters WHERE election_id = ? AND has_voted = 0'
                . ($replace ? '' : ' AND code_hash IS NULL')
                . ' ORDER BY identifier FOR UPDATE'
            );
            $stmt->execute([$election['id']]);
            $voters = $stmt->fetchAll();

            $update = $pdo->prepare('UPDATE voters SET code_hash = ?, code_emailed = 0 WHERE id = ?');
            foreach ($voters as &$voter) {
                $voter['code'] = VotingCode::generate();
                $update->execute([VotingCode::hash($voter['code']), $voter['id']]);
            }
            unset($voter);

            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            throw $e;
        }

        if ($voters === []) {
            View::flash('There are no voters waiting for a code.', true);
            $this->back($election);
        }

        $count = count($voters);
        $this->audit($user, $replace ? 'voters.codes_replaced' : 'voters.codes_generated', "election {$election['id']}: {$count}");

        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"voting-codes-election-{$election['id']}.csv\"");
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['identifier', 'name', 'voting_code'], ',', '"', '');
        foreach ($voters as $voter) {
            fputcsv($out, [
                VoterList::safeCell($voter['identifier']),
                VoterList::safeCell((string) $voter['name']),
                $voter['code'],
            ], ',', '"', '');
        }
    }

    /** Replaces one voter's code and shows it once. The old code stops working. */
    public function resetCode(string $id, string $voterId): void
    {
        [$user, $election] = $this->openForCodes($id);
        $voter = $this->voter($election, $voterId);
        $code = VotingCode::generate();

        $stmt = $this->pdo()->prepare('UPDATE voters SET code_hash = ?, code_emailed = 0 WHERE id = ? AND has_voted = 0');
        $stmt->execute([VotingCode::hash($code), $voter['id']]);
        if ($stmt->rowCount() === 0) {
            View::abort(409, 'Already voted', 'This voter has already voted.');
        }

        $this->audit($user, 'voter.code_reset', "election {$election['id']}, voter {$voter['id']}");
        View::render('voters/code', ['title' => 'New voting code', 'election' => $election, 'voter' => $voter, 'code' => $code]);
    }

    /**
     * Emails a new code to the next batch of voters who have not been sent one.
     * Codes go straight to the voter and are never shown to the organizer.
     */
    public function emailCodes(string $id): void
    {
        [$user, $election] = $this->openForCodes($id);
        $mailer = $this->mailer($election);
        $pdo = $this->pdo();

        if ($this->input('resend') === '1') {
            $pdo->prepare('UPDATE voters SET code_emailed = 0 WHERE election_id = ? AND has_voted = 0')
                ->execute([$election['id']]);
        }

        $stmt = $pdo->prepare(
            'SELECT id, name, email FROM voters
             WHERE election_id = ? AND email IS NOT NULL AND has_voted = 0 AND code_emailed = 0
             ORDER BY id LIMIT ' . self::EMAIL_BATCH
        );
        $stmt->execute([$election['id']]);
        $voters = $stmt->fetchAll();

        if (function_exists('set_time_limit')) { // some hosts disable it
            set_time_limit(300);
        }
        $sent = 0;
        $failed = 0;
        foreach ($voters as $voter) {
            try {
                $sent += $this->sendCode($mailer, $user, $election, $voter) ? 1 : 0;
            } catch (MailException $e) {
                error_log("Code mail to voter {$voter['id']} failed: " . $e->getMessage());
                $failed++;
                if (!$mailer->reset()) {
                    break; // the connection is gone, so the rest would fail too
                }
            }
        }
        $mailer->close();

        $this->audit($user, 'voters.codes_emailed', "election {$election['id']}: {$sent} sent, {$failed} failed");

        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM voters WHERE election_id = ? AND email IS NOT NULL AND has_voted = 0 AND code_emailed = 0'
        );
        $stmt->execute([$election['id']]);
        $left = (int) $stmt->fetchColumn();

        View::flash(
            "{$sent} code(s) emailed." . ($failed ? " {$failed} failed; see storage/logs/app.log." : '')
            . ($left ? " {$left} still to send." : ''),
            $failed > 0
        );
        $this->back($election);
    }

    /** Emails one voter a new code, for a lost or undelivered message. */
    public function emailCode(string $id, string $voterId): void
    {
        [$user, $election] = $this->openForCodes($id);
        $voter = $this->voter($election, $voterId);
        if ($voter['email'] === null) {
            View::abort(409, 'No email', 'This voter has no email address.');
        }
        $mailer = $this->mailer($election);

        $this->pdo()->prepare('UPDATE voters SET code_emailed = 0 WHERE id = ?')->execute([$voter['id']]);
        try {
            $sent = $this->sendCode($mailer, $user, $election, $voter);
            $mailer->close();
        } catch (MailException $e) {
            error_log("Code mail to voter {$voter['id']} failed: " . $e->getMessage());
            View::flash('The email could not be sent. The earlier code, if any, still works.', true);
            $this->back($election);
        }

        if (!$sent) {
            View::abort(409, 'Already voted', 'This voter has already voted.');
        }
        $this->audit($user, 'voter.code_emailed', "election {$election['id']}, voter {$voter['id']}");
        View::flash('A new code was emailed. Any earlier code no longer works.');
        $this->back($election);
    }

    /** A connected mailer, or back to the voter list with an explanation. */
    private function mailer(array $election): Mailer
    {
        if (!Mailer::isConfigured($this->config['mail'])) {
            View::flash('Email is not set up on this server.', true);
            $this->back($election);
        }

        $mailer = new Mailer($this->config['mail']);
        try {
            $mailer->connect();
        } catch (MailException $e) {
            error_log('Mail connection failed: ' . $e->getMessage());
            View::flash('Could not reach the mail server. No codes were changed.', true);
            $this->back($election);
        }

        return $mailer;
    }

    /**
     * Sends a new code and only then makes it the valid one, so a failed email leaves the old code working.
     * Returns false if the voter was already handled or has voted.
     */
    private function sendCode(Mailer $mailer, array $user, array $election, array $voter): bool
    {
        // Claiming the voter first stops a double click from emailing them twice.
        $claim = $this->pdo()->prepare('UPDATE voters SET code_emailed = 1 WHERE id = ? AND code_emailed = 0 AND has_voted = 0');
        $claim->execute([$voter['id']]);
        if ($claim->rowCount() !== 1) {
            return false;
        }

        $code = VotingCode::generate();
        $when = '';
        foreach (['starts_at' => 'Voting opens', 'ends_at' => 'Voting ends'] as $column => $label) {
            if ($election[$column] !== null) {
                $time = new DateTimeImmutable($election[$column], Election::timezone($election));
                $when .= "{$label}: " . $time->format('M j, Y g:i A (T)') . "\n";
            }
        }
        $body = 'Hello' . ($voter['name'] !== null ? " {$voter['name']}" : '') . ",\n\n"
            . "{$user['organization_name']} invites you to vote in \"{$election['title']}\".\n\n"
            . "Your voting code: {$code}\n"
            . 'Vote here: ' . rtrim($this->config['app_url'], '/') . "/vote\n"
            . ($when !== '' ? "\n{$when}" : '')
            . "\nThe code works once. Do not share or forward this message.\n";

        try {
            $mailer->send($voter['email'], "Your voting code: {$election['title']}", $body);
        } catch (MailException $e) {
            $this->pdo()->prepare('UPDATE voters SET code_emailed = 0 WHERE id = ?')->execute([$voter['id']]);
            throw $e;
        }

        $this->pdo()->prepare('UPDATE voters SET code_hash = ? WHERE id = ? AND has_voted = 0')
            ->execute([VotingCode::hash($code), $voter['id']]);

        return true;
    }

    public function delete(string $id, string $voterId): void
    {
        [$user, $election] = $this->draftElection($id);
        $voter = $this->voter($election, $voterId);

        $this->pdo()->prepare('DELETE FROM voters WHERE id = ?')->execute([$voter['id']]);

        $this->audit($user, 'voter.deleted', "election {$election['id']}, voter {$voter['id']}");
        View::flash('Voter removed.');
        $this->back($election);
    }

    public function deleteAll(string $id): void
    {
        [$user, $election] = $this->draftElection($id);

        $stmt = $this->pdo()->prepare('DELETE FROM voters WHERE election_id = ?');
        $stmt->execute([$election['id']]);

        $this->audit($user, 'voters.cleared', "election {$election['id']}: {$stmt->rowCount()}");
        View::flash('Voter list cleared.');
        $this->back($election);
    }

    private function page(array $election, array $errors = [], string $pasted = '', int $status = 200): void
    {
        $stmt = $this->pdo()->prepare(
            'SELECT COUNT(*) AS total,
                    COALESCE(SUM(has_voted), 0) AS voted,
                    COALESCE(SUM(code_hash IS NULL AND has_voted = 0), 0) AS without_code,
                    COALESCE(SUM(email IS NOT NULL AND has_voted = 0), 0) AS with_email,
                    COALESCE(SUM(email IS NOT NULL AND has_voted = 0 AND code_emailed = 0), 0) AS to_email
             FROM voters WHERE election_id = ?'
        );
        $stmt->execute([$election['id']]);
        $counts = $stmt->fetch();

        $pages = max(1, (int) ceil($counts['total'] / self::PER_PAGE));
        $page = min($pages, max(1, (int) filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT)));

        $stmt = $this->pdo()->prepare(
            'SELECT id, identifier, name, email, has_voted, code_emailed, code_hash IS NOT NULL AS has_code
             FROM voters WHERE election_id = ? ORDER BY identifier LIMIT ? OFFSET ?'
        );
        $stmt->execute([$election['id'], self::PER_PAGE, ($page - 1) * self::PER_PAGE]);

        View::render('voters/index', [
            'title'    => 'Voters',
            'election' => $election,
            'voters'   => $stmt->fetchAll(),
            'counts'   => $counts,
            'page'     => $page,
            'pages'    => $pages,
            'errors'   => $errors,
            'pasted'   => $pasted,
            'canEmail' => Mailer::isConfigured($this->config['mail']),
        ], $status);
    }

    private function openForCodes(string $id): array
    {
        [$user, $election] = $this->election($id, 'elections.manage');

        if ($election['status'] === 'closed') {
            View::abort(409, 'Election closed', 'Codes cannot be issued after an election closes.');
        }

        return [$user, $election];
    }

    private function voter(array $election, string $voterId): array
    {
        $stmt = $this->pdo()->prepare('SELECT id, identifier, name, email FROM voters WHERE id = ? AND election_id = ?');
        $stmt->execute([ctype_digit($voterId) ? $voterId : 0, $election['id']]);

        return $stmt->fetch() ?: View::abort(404, 'Not found', 'That voter does not exist.');
    }

    private function back(array $election): never
    {
        View::redirect("elections/{$election['id']}/voters");
    }
}
