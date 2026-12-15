<?php

declare(strict_types=1);

namespace App\Core;

/** The email that carries a voter's code. */
final class CodeMail
{
    public static function subject(array $election): string
    {
        return "Your voting code: {$election['title']}";
    }

    /**
     * The message: who invites them, their voter ID and code, where and when to vote, how to vote,
     * and the organisation's own instructions.
     *
     * @param array $election with title, starts_at, ends_at, timezone and voter_instructions
     * @param array $voter with name and identifier
     */
    public static function body(array $election, array $voter, string $organizationName, string $appUrl, #[\SensitiveParameter] string $code): string
    {
        $steps = '';
        foreach (CodeSlips::steps() as $n => $step) {
            $steps .= ($n + 1) . ". {$step}\n";
        }
        $times = CodeSlips::times($election);
        $instructions = trim((string) ($election['voter_instructions'] ?? ''));

        return 'Hello' . ($voter['name'] !== null ? " {$voter['name']}" : '') . ",\n\n"
            . "{$organizationName} invites you to vote in \"{$election['title']}\".\n\n"
            . (isset($voter['identifier']) ? "Your voter ID: {$voter['identifier']}\n" : '')
            . "Your voting code: {$code}\n"
            . 'Vote here: ' . rtrim($appUrl, '/') . "/vote\n"
            . ($times !== '' ? "When: {$times}\n" : '')
            . "\nHow to vote\n{$steps}"
            . ($instructions !== '' ? "\nInstructions from {$organizationName}\n{$instructions}\n" : '')
            . "\nThe code works once, and only with your voter ID. Do not share or forward this message.\n";
    }
}
