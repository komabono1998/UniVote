<?php

declare(strict_types=1);

namespace App\Core;

/** Reads a pasted or uploaded voter list: one "identifier, name, email" per line; name and email optional. */
final class VoterList
{
    public const MAX_ROWS = 5000;

    /** @return array{0: array<int, array{0: string, 1: ?string, 2: ?string}>, 1: string[]} rows and errors */
    public static function parse(string $text): array
    {
        // Excel on Windows often saves CSV in the Windows code page, with or without a BOM.
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        $text = (string) preg_replace('/^\xEF\xBB\xBF/', '', $text);

        $rows = [];
        $errors = [];

        foreach (preg_split('/\r\n|\r|\n/', $text) as $index => $line) {
            if (trim($line) === '') {
                continue;
            }

            // Cells copied straight from a spreadsheet are separated by tabs.
            $cells = str_getcsv($line, str_contains($line, "\t") ? "\t" : ',', '"', '');
            $identifier = trim((string) ($cells[0] ?? ''));
            $name = trim((string) ($cells[1] ?? ''));
            $email = trim((string) ($cells[2] ?? ''));

            if ($index === 0 && strtolower($identifier) === 'identifier') {
                continue; // header row
            }

            $number = $index + 1;
            if ($identifier === '') {
                $errors[] = "Line {$number}: the identifier is empty.";
            } elseif (mb_strlen($identifier) > 190 || mb_strlen($name) > 150) {
                $errors[] = "Line {$number}: the identifier or name is too long.";
            } elseif ($email !== '' && (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
                $errors[] = "Line {$number}: the email address is not valid.";
            } else {
                // An identifier that is itself an email address needs no third column.
                if ($email === '' && filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
                    $email = $identifier;
                }
                $rows[] = [$identifier, $name !== '' ? $name : null, $email !== '' ? $email : null];
            }
        }

        if (count($rows) > self::MAX_ROWS) {
            $errors[] = 'Import at most ' . self::MAX_ROWS . ' voters at a time.';
        } elseif ($rows === [] && $errors === []) {
            $errors[] = 'The list is empty.';
        }

        return [$rows, $errors];
    }

    /** Stops a spreadsheet from running an imported value as a formula. */
    public static function safeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }
}
