<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/** The email that carries a voter's code. */
final class CodeMail
{
    public static function subject(array $election): string
    {
        return "Your voting code: {$election['title']}";
    }

    /**
     * @param array $election with title, starts_at, ends_at and timezone
     * @param array $voter with name and identifier
     */
    public static function body(array $election, array $voter, string $organizationName, string $appUrl, #[\SensitiveParameter] string $code): string
    {
        $when = '';
        foreach (['starts_at' => 'Voting opens', 'ends_at' => 'Voting ends'] as $column => $label) {
            if ($election[$column] !== null) {
                $time = new DateTimeImmutable($election[$column], Election::timezone($election));
                $when .= "{$label}: " . $time->format('M j, Y g:i A (T)') . "\n";
            }
        }

        return 'Hello' . ($voter['name'] !== null ? " {$voter['name']}" : '') . ",\n\n"
            . "{$organizationName} invites you to vote in \"{$election['title']}\".\n\n"
            . (isset($voter['identifier']) ? "Your voter ID: {$voter['identifier']}\n" : '')
            . "Your voting code: {$code}\n"
            . 'Vote here: ' . rtrim($appUrl, '/') . "/vote\n"
            . ($when !== '' ? "\n{$when}" : '')
            . "\nThe code works once. Do not share or forward this message.\n";
    }
}
