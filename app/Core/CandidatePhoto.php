<?php

declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;

/**
 * Candidate photos, kept in storage/uploads (never served directly) under random names.
 * When GD is available, photos are shrunk and re-saved, which also drops location data.
 */
final class CandidatePhoto
{
    public const MAX_BYTES = 2_000_000;
    private const MAX_SIDE = 800;
    private const TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    public const MIME = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public static function folder(): string
    {
        return BASE_PATH . '/storage/uploads';
    }

    public static function isValidName(string $name): bool
    {
        return preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name) === 1;
    }

    /** Whether the request carried a file in this field. */
    public static function wasUploaded(mixed $upload): bool
    {
        return is_array($upload) && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    }

    /**
     * Checks and saves an upload from $_FILES, returning its stored name.
     *
     * @throws InvalidArgumentException with a message for the organizer
     */
    public static function store(array $upload): string
    {
        if (($upload['error'] ?? null) !== UPLOAD_ERR_OK || $upload['size'] > self::MAX_BYTES
            || !is_uploaded_file($upload['tmp_name'])) {
            throw new InvalidArgumentException('The photo could not be uploaded. The limit is 2 MB.');
        }
        $info = @getimagesize($upload['tmp_name']);
        $extension = $info ? (self::TYPES[$info[2]] ?? null) : null;
        if ($extension === null || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 40_000_000) {
            throw new InvalidArgumentException('Use a JPEG, PNG or WebP photo.');
        }

        is_dir(self::folder()) || mkdir(self::folder(), 0775, true);
        $name = bin2hex(random_bytes(16)) . '.' . $extension;
        $target = self::folder() . '/' . $name;

        if (!self::resave($upload['tmp_name'], $target, $extension, $info[0], $info[1])
            && !move_uploaded_file($upload['tmp_name'], $target)) {
            throw new InvalidArgumentException('The photo could not be saved. Try again.');
        }

        return $name;
    }

    public static function delete(?string $name): void
    {
        if ($name !== null && self::isValidName($name)) {
            @unlink(self::folder() . '/' . $name);
        }
    }

    /** Shrinks and re-encodes with GD. Returns false when GD cannot do it, so the original is kept. */
    private static function resave(string $source, string $target, string $extension, int $width, int $height): bool
    {
        $reader = ['jpg' => 'imagecreatefromjpeg', 'png' => 'imagecreatefrompng', 'webp' => 'imagecreatefromwebp'][$extension];
        $writer = ['jpg' => 'imagejpeg', 'png' => 'imagepng', 'webp' => 'imagewebp'][$extension];
        if (!function_exists($reader) || !function_exists($writer) || !($image = @$reader($source))) {
            return false;
        }

        $scale = min(1, self::MAX_SIDE / max($width, $height));
        if ($scale < 1) {
            $resized = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
            if ($resized !== false) {
                $image = $resized;
            }
        }
        if ($extension !== 'jpg') {
            imagesavealpha($image, true);
        }

        return $extension === 'jpg' ? imagejpeg($image, $target, 85) : $writer($image, $target);
    }
}
