<?php

declare(strict_types=1);

namespace App\Core;

final class Csrf
{
    public static function token(): string
    {
        return $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
    }

    /** Hidden input to place inside every POST form. */
    public static function field(): string
    {
        return '<input type="hidden" name="_token" value="' . self::token() . '">';
    }

    public static function isValid(mixed $token): bool
    {
        return is_string($token) && hash_equals(self::token(), $token);
    }
}
