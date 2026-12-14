<?php

declare(strict_types=1);

namespace App\Core;

/**
 * One-time voting codes, written XXXX-XXXX-XXXX-XXXX.
 * 16 random characters are far too many to guess, so a plain SHA-256 is enough to store them.
 */
final class VotingCode
{
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ'; // no 0/O or 1/I/L
    private const LENGTH = 16;

    public static function generate(): string
    {
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return implode('-', str_split($code, 4));
    }

    /** The stored form. Case, spaces and dashes typed by the voter do not matter. */
    public static function hash(string $code): string
    {
        return hash('sha256', (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($code)));
    }
}
