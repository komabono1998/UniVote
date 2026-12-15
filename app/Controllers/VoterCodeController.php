<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\CodeMail;
use App\Core\MailException;
use App\Core\Mailer;
use App\Core\CodeSlips;
use App\Core\View;
use App\Core\VoterGroups;
use App\Core\VoterList;
use App\Core\VotingCode;

/** Issues voting codes: as a one-time download, one at a time, or by email. */
final class VoterCodeController extends VoterBaseController
{
    private const EMAIL_BATCH = 50; // keeps each request well within the time limit

    /** Issues codes and sends them as a CSV download. This is the only time they can be read. */
    public function codes(string $id): void
    {
        [$user, $election] = $this->openForCodes($id);
        $replace = $this->input('replace') === '1';
        $pdo = $this->pdo();

        $voters = $this->transaction(function () use ($pdo, $election, $replace): array {
            $stmt = $pdo->prepare(
                'SELECT id, identifier, name, email, group_id FROM voters WHERE election_id = ? AND has_voted = 0'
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

            return $voters;
        });

        if ($voters === []) {
            View::flash('There are no voters waiting for a code.', true);
            $this->back($election);
        }

        $count = count($voters);
        $format = in_array($this->input('format'), ['pdf', 'xlsx'], true) ? $this->input('format') : 'csv';
        $this->audit($user, $replace ? 'voters.codes_replaced' : 'voters.codes_generated', "election {$election['id']}: {$count} ({$format})");

        $voteUrl = rtrim($this->config['app_url'], '/') . '/vote';
        $groups = VoterGroups::all($pdo, (int) $election['id']);
        foreach ($voters as &$voter) {
            $voter['group'] = $groups[(int) $voter['group_id']]['path'] ?? '';
        }
        unset($voter);
        $file = 'voting-codes-' . trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($election['title'])), '-') . "-{$election['id']}";
        header('Cache-Control: no-store');

        if ($format === 'pdf') {
            $stmt = $pdo->prepare('SELECT name FROM organizations WHERE id = ?');
            $stmt->execute([$election['organization_id']]);
            header('Content-Type: application/pdf');
            header("Content-Disposition: attachment; filename=\"{$file}.pdf\"");
            echo CodeSlips::pdf($election, (string) $stmt->fetchColumn(), $voteUrl, $voters);

            return;
        }
        if ($format === 'xlsx') {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header("Content-Disposition: attachment; filename=\"{$file}.xlsx\"");
            echo CodeSlips::xlsx($election, $voteUrl, $voters);

            return;
        }

        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"voting-codes-election-{$election['id']}.csv\"");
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
            'SELECT id, identifier, name, email FROM voters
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
            $failed > 0,
            $failed > 0 ? null : $this->nextAction($election)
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

    private function openForCodes(string $id): array
    {
        [$user, $election] = $this->election($id, 'elections.manage');

        if ($election['status'] === 'closed') {
            View::abort(409, 'Election closed', 'Codes cannot be issued after an election closes.');
        }

        return [$user, $election];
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
        $body = CodeMail::body($election, $voter, $user['organization_name'], $this->config['app_url'], $code);

        try {
            $mailer->send($voter['email'], CodeMail::subject($election), $body);
        } catch (MailException $e) {
            $this->pdo()->prepare('UPDATE voters SET code_emailed = 0 WHERE id = ?')->execute([$voter['id']]);
            throw $e;
        }

        $this->pdo()->prepare('UPDATE voters SET code_hash = ? WHERE id = ? AND has_voted = 0')
            ->execute([VotingCode::hash($code), $voter['id']]);

        return true;
    }
}
