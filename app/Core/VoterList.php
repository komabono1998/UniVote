<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Reads a pasted or uploaded voter list: one "identifier, name, email, group, weight" per line.
 * Only the identifier is required. The group is a path such as "College of Science / Physics";
 * the weight (shares or units) only matters in a weighted election.
 */
final class VoterList
{
    public const MAX_ROWS = 5000;

    /** @return array{0: array<int, array{0: string, 1: ?string, 2: ?string, 3: list<string>, 4: ?int}>, 1: string[]} rows and errors */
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
            if (trim($line) === '' || str_starts_with(ltrim($line, " \t\""), '#')) {
                continue; // blank, or a note such as the template's instructions
            }

            // Cells copied straight from a spreadsheet are separated by tabs.
            $cells = str_getcsv($line, str_contains($line, "\t") ? "\t" : ',', '"', '');
            // A downloaded register marks values that look like formulas with a leading ' (see safeCell).
            $cell = fn (int $i): string => (string) preg_replace("/^'(?=[=+\\-@])/", '', trim((string) ($cells[$i] ?? '')));
            [$identifier, $name, $email, $group, $weight] = [$cell(0), $cell(1), strtolower($cell(2)), $cell(3), $cell(4)];

            if (strtolower($identifier) === 'identifier') {
                continue; // the header row
            }
            if ($identifier === '' && implode('', array_map('trim', $cells)) === '') {
                continue; // a row of empty cells, as Excel leaves at the end
            }

            $number = $index + 1;
            $error = self::rowError($identifier, $name, $email) ?? self::weightError($weight);
            try {
                $path = VoterGroups::parsePath($group);
            } catch (\InvalidArgumentException $e) {
                $error ??= $e->getMessage();
            }
            if ($error !== null) {
                $errors[] = "Line {$number}: {$error}";
            } else {
                $rows[] = [...self::row($identifier, $name, $email), $path, $weight === '' ? null : (int) $weight];
            }
        }

        if (count($rows) > self::MAX_ROWS) {
            $errors[] = 'Import at most ' . self::MAX_ROWS . ' voters at a time.';
        } elseif ($rows === [] && $errors === []) {
            $errors[] = 'The list is empty.';
        }

        return [$rows, $errors];
    }

    /** Why one voter's details cannot be used, or null when they can. Values must be trimmed. */
    public static function rowError(string $identifier, string $name, string $email): ?string
    {
        return match (true) {
            $identifier === ''                                 => 'the identifier is empty.',
            mb_strlen($identifier) > 190 || mb_strlen($name) > 150 => 'the identifier or name is too long.',
            $email !== '' && (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) => 'the email address is not valid.',
            default                                            => null,
        };
    }

    /** Why a weight cannot be used, or null when it can (empty means "leave as it is"). */
    public static function weightError(string $weight): ?string
    {
        return $weight === '' || (ctype_digit($weight) && (int) $weight >= 1 && (int) $weight <= 1000000000)
            ? null : 'the weight must be a whole number from 1 upwards.';
    }

    /**
     * One valid voter as stored: empty values become null, and an identifier that is
     * itself an email address doubles as the email.
     *
     * @return array{0: string, 1: ?string, 2: ?string}
     */
    public static function row(string $identifier, string $name, string $email): array
    {
        if ($email === '' && filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $email = $identifier;
        }

        return [$identifier, $name !== '' ? $name : null, $email !== '' ? $email : null];
    }

    /** Stops a spreadsheet from running an imported value as a formula. */
    public static function safeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }
}
