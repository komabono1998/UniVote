<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/** Voting codes as documents: printable slips (PDF), a spreadsheet (Excel) or CSV. */
final class CodeSlips
{
    /** How to vote, in order. The same words go on slips, in emails and on the code page. */
    public static function steps(): array
    {
        return [
            'Go to the voting page on a phone or computer.',
            'Enter your voter ID and this voting code.',
            'Make your choices, review them and cast your vote.',
            'You can vote once. Keep your code private.',
        ];
    }

    /** "Voting opens ... · closes ..." in the election's time zone, or '' when no times are set. */
    public static function times(array $election): string
    {
        $parts = [];
        foreach (['starts_at' => 'Opens', 'ends_at' => 'Closes'] as $column => $label) {
            if ($election[$column] !== null) {
                $parts[] = $label . ' ' . (new DateTimeImmutable($election[$column], Election::timezone($election)))->format('M j, Y g:i A (T)');
            }
        }

        return implode(' · ', $parts);
    }

    /**
     * Eight slips per A4 page with cut lines, one per voter.
     *
     * @param list<array{identifier: string, name: ?string, code: string}> $voters
     */
    public static function pdf(array $election, string $organization, string $voteUrl, array $voters): string
    {
        $pdf = new Pdf();
        $margin = 28;
        [$columns, $rows] = [2, 4];
        $w = (Pdf::WIDTH - 2 * $margin) / $columns;
        $h = (Pdf::HEIGHT - 2 * $margin) / $rows;
        $times = self::times($election);
        $instructions = trim((string) ($election['voter_instructions'] ?? ''));

        foreach (array_values($voters) as $i => $voter) {
            $slot = $i % ($columns * $rows);
            if ($slot === 0) {
                $pdf->addPage();
                for ($c = 1; $c < $columns; $c++) {
                    $pdf->line($margin + $c * $w, $margin - 10, $margin + $c * $w, Pdf::HEIGHT - $margin + 10, 0.65, true);
                }
                for ($r = 0; $r <= $rows; $r++) {
                    $pdf->line($margin - 10, $margin + $r * $h, Pdf::WIDTH - $margin + 10, $margin + $r * $h, 0.65, true);
                }
            }
            $x = $margin + ($slot % $columns) * $w + 14;
            $y = $margin + intdiv($slot, $columns) * $h + 12;
            $inner = $w - 28;

            $pdf->text($x, $y, $organization, 7.5, 'regular', 0.45);
            $y += 11;
            $y += $pdf->paragraph($x, $y, $inner, $election['title'], 10.5, 'bold', 0, 2) + 3;
            if ($voter['name'] !== null && $voter['name'] !== '') {
                $pdf->text($x, $y, $voter['name'], 9);
                $y += 12;
            }
            $pdf->text($x, $y, 'Voter ID: ' . $voter['identifier'], 9, 'bold');
            $y += 14;

            $pdf->box($x, $y, $inner, 25, 0.93);
            $pdf->text($x + 6, $y + 3, 'CODE', 6, 'bold', 0.45);
            $pdf->text($x + $inner / 2, $y + 6, $voter['code'], 13.5, 'mono', 0, 'center');
            $y += 31;

            $pdf->text($x, $y, 'Vote at: ' . $voteUrl, 8, 'bold');
            $y += 11;
            if ($times !== '') {
                $y += $pdf->paragraph($x, $y, $inner, $times, 7, 'regular', 0.3, 2);
            }
            $steps = '';
            foreach (self::steps() as $n => $step) {
                $steps .= ($n + 1) . '. ' . $step . ' ';
            }
            $y += $pdf->paragraph($x, $y + 1, $inner, $steps, 6.8, 'regular', 0.25, 3) + 1;
            if ($instructions !== '') {
                $pdf->paragraph($x, $y + 1, $inner, $instructions, 6.8, 'regular', 0.25, 2);
            }
        }

        return $pdf->output();
    }

    /**
     * A spreadsheet with one row per voter.
     *
     * @param list<array{identifier: string, name: ?string, email: ?string, group: string, code: string}> $voters
     */
    public static function xlsx(array $election, string $voteUrl, array $voters): string
    {
        $rows = array_map(fn (array $v): array => [$v['identifier'], (string) $v['name'], (string) $v['email'], $v['group'], $v['code'], $voteUrl], $voters);

        return Xlsx::build('Voting codes', ['Voter ID', 'Name', 'Email', 'Group', 'Voting code', 'Vote at'], $rows, [16, 26, 28, 28, 24, 34]);
    }
}
